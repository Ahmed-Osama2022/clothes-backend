<?php

namespace Tests\Feature;

use App\Filament\Resources\Banners\Pages\CreateBanner;
use App\Filament\Resources\Banners\Pages\EditBanner;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\RelationManagers\VariantsRelationManager;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Order;
use App\Filament\Widgets\StatsOverview;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\ShippingZone;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The Filament back office is admin-only and bilingual. These tests pin the
 * access rules, that every resource page renders, and that the panel language
 * follows the session with APP_LOCALE as the default.
 */
class AdminPanelTest extends TestCase
{
  use RefreshDatabase;

  /**
   * A user with the `admin` role, i.e. allowed into the panel.
   */
  private function admin(): User
  {
    $user = User::factory()->create();
    $user->roles()->attach(Role::create(['name' => 'admin']));

    return $user;
  }

  public function test_guests_are_redirected_to_the_panel_login(): void
  {
    $this->get('/admin')->assertRedirect('/admin/login');
  }

  public function test_admin_can_open_every_resource_list(): void
  {
    $this->actingAs($this->admin());

    foreach ([
      '/admin',
      '/admin/categories',
      '/admin/products',
      '/admin/product-variants',
      '/admin/orders',
      '/admin/shipping-zones',
      '/admin/users',
      '/admin/pages',
      '/admin/banners',
    ] as $url) {
      $this->get($url)->assertOk();
    }

    // The dashboard renders this widget (lazily, so it is checked by
    // registration rather than by searching the initial HTML).
    $this->assertContains(StatsOverview::class, Filament::getWidgets());
  }

  public function test_admin_can_open_create_and_edit_pages(): void
  {
    $this->actingAs($this->admin());

    // Create pages exercise every form schema (including the image gallery).
    foreach ([
      '/admin/categories/create',
      '/admin/products/create',
      '/admin/product-variants/create',
      '/admin/shipping-zones/create',
      '/admin/users/create',
      '/admin/pages/create',
      '/admin/banners/create',
    ] as $url) {
      $this->get($url)->assertOk();
    }

    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->for($product)->create();
    $order = Order::factory()->create();
    $zone = ShippingZone::factory()->create();
    $page = Page::factory()->create();
    $banner = Banner::factory()->create();

    // Product/Category/Page bind by slug (HasSlug); the rest by id.
    foreach ([
      "/admin/products/{$product->slug}/edit",
      "/admin/products/{$product->slug}",
      "/admin/product-variants/{$variant->id}/edit",
      "/admin/orders/{$order->id}/edit",
      "/admin/orders/{$order->id}",
      "/admin/shipping-zones/{$zone->id}/edit",
      "/admin/pages/{$page->slug}/edit",
      "/admin/banners/{$banner->id}/edit",
    ] as $url) {
      $response = $this->get($url);

      $this->assertSame(200, $response->status(), "GET {$url} returned {$response->status()}.");
    }
  }

  public function test_variant_relation_manager_opens_its_create_form_with_the_photo_gallery(): void
  {
    $this->actingAs($this->admin());

    $product = Product::factory()->create();

    Livewire::test(VariantsRelationManager::class, [
      'ownerRecord' => $product,
      'pageClass' => EditProduct::class,
    ])
      ->mountAction('create')
      ->assertSuccessful();
  }

  public function test_admin_can_create_a_category_with_an_uploaded_photo(): void
  {
    Storage::fake('public');
    $this->actingAs($this->admin());

    Livewire::test(CreateCategory::class)
      ->fillForm([
        'name' => 'Summer Edit',
        'sort_order' => 0,
        'images' => [
          // A single FileUpload keeps its files in an array internally.
          ['image_url' => [UploadedFile::fake()->image('summer.jpg')], 'sort_order' => 1],
        ],
      ])
      ->call('create')
      ->assertHasNoFormErrors();

    $category = Category::query()->where('name', 'Summer Edit')->firstOrFail();

    // One repeater item = one polymorphic image row, stored on the public disk.
    $this->assertCount(1, $category->images);
    Storage::disk('public')->assertExists($category->images->first()->getRawOriginal('image_url'));

    // The API-facing accessor turns the stored path into a browsable URL.
    $this->assertStringContainsString('/storage/', $category->images->first()->image_url);
  }

  public function test_admin_can_create_a_hero_slide_with_its_extra_fields(): void
  {
    $this->actingAs($this->admin());

    Livewire::test(CreateBanner::class)
      ->fillForm([
        'placement' => 'hero',
        'sort_order' => 1,
        'title_en' => 'Fresh Styles,',
        'title_ar' => 'إطلالات جديدة،',
        'accent_en' => 'Bold Looks',
        'accent_ar' => 'جريئة',
        'tag_en' => 'Signature Collection',
        'pill_en' => 'Just in',
        'cta_url' => '/category/signature-collection',
        'secondary_cta_url' => '/shop',
      ])
      // The hero section is live-visible only for the hero placement.
      ->assertFormFieldVisible('accent_en')
      ->call('create')
      ->assertHasNoFormErrors();

    $banner = Banner::query()->where('title_en', 'Fresh Styles,')->firstOrFail();

    $this->assertSame('hero', $banner->placement);
    $this->assertSame('Bold Looks', $banner->accent_en);
    $this->assertSame('Just in', $banner->pill_en);
  }

  public function test_admin_can_quick_fill_a_one_week_schedule_and_save(): void
  {
    $this->actingAs($this->admin());

    $banner = Banner::factory()->hero()->create([
      'starts_at' => null,
      'ends_at' => null,
    ]);

    Livewire::test(EditBanner::class, ['record' => $banner->getRouteKey()])
      // Actions inside a schema need the schema context, not a bare name.
      ->callAction(TestAction::make('schedule_one_week')->schemaComponent())
      ->call('save')
      ->assertHasNoFormErrors();

    $banner->refresh();

    $this->assertNotNull($banner->starts_at);
    // The picker has `seconds(false)`, so allow the whole minute.
    $this->assertEqualsWithDelta(now()->addWeek()->timestamp, $banner->ends_at->timestamp, 60);
  }

  public function test_the_edit_form_prefills_the_one_week_end_date_for_hero_slides(): void
  {
    $this->actingAs($this->admin());

    $banner = Banner::factory()->hero()->create([
      'starts_at' => null,
      'ends_at' => null,
    ]);

    Livewire::test(EditBanner::class, ['record' => $banner->getRouteKey()])
      // The schedule section and its quick-fill buttons render in the header.
      ->assertSee(__('admin.sections.schedule'))
      ->assertSee(__('admin.buttons.one_week'))
      ->assertSee(__('admin.buttons.two_weeks'))
      ->assertSee(__('admin.buttons.one_month'))
      ->assertSee(__('admin.buttons.clear_dates'))
      ->assertSchemaStateSet(function (array $state): array {
        // The admin sees the default before pressing Save...
        $this->assertNotNull($state['ends_at'] ?? null);
        $this->assertEqualsWithDelta(
          now()->addWeek()->timestamp,
          Carbon::parse($state['ends_at'])->timestamp,
          60
        );

        return [];
      });

    // ...but opening the page never writes to the database.
    $this->assertNull($banner->refresh()->ends_at);
  }

  public function test_hero_slides_get_a_one_week_default_when_the_end_date_is_empty(): void
  {
    $this->actingAs($this->admin());

    Livewire::test(CreateBanner::class)
      ->fillForm([
        'placement' => 'hero',
        'sort_order' => 1,
        'title_en' => 'Default window',
        'title_ar' => 'نافذة افتراضية',
      ])
      ->call('create')
      ->assertHasNoFormErrors();

    $hero = Banner::query()->where('title_en', 'Default window')->firstOrFail();

    $this->assertNull($hero->starts_at);
    $this->assertNotNull($hero->ends_at);
    $this->assertEqualsWithDelta(now()->addWeek()->timestamp, $hero->ends_at->timestamp, 5);
  }

  public function test_the_hero_default_window_is_counted_from_the_start_date(): void
  {
    $this->actingAs($this->admin());

    $starts = now()->addDays(2)->startOfMinute();

    Livewire::test(CreateBanner::class)
      ->fillForm([
        'placement' => 'hero',
        'sort_order' => 1,
        'title_en' => 'Scheduled hero',
        'title_ar' => 'هيرو مجدول',
        'starts_at' => $starts->toDateTimeString(),
      ])
      ->call('create')
      ->assertHasNoFormErrors();

    $hero = Banner::query()->where('title_en', 'Scheduled hero')->firstOrFail();

    $this->assertNotNull($hero->ends_at);
    $this->assertEqualsWithDelta(
      $starts->copy()->addWeek()->timestamp,
      $hero->ends_at->timestamp,
      5
    );
  }

  public function test_non_hero_banners_stay_open_ended_without_an_end_date(): void
  {
    $this->actingAs($this->admin());

    Livewire::test(CreateBanner::class)
      ->fillForm([
        'placement' => 'announcement',
        'sort_order' => 1,
        'title_en' => 'Permanent strip',
        'title_ar' => 'شريط دائم',
      ])
      ->call('create')
      ->assertHasNoFormErrors();

    $banner = Banner::query()->where('title_en', 'Permanent strip')->firstOrFail();

    $this->assertNull($banner->starts_at);
    $this->assertNull($banner->ends_at);
  }

  public function test_panel_registers_the_language_switcher(): void
  {
    $this->actingAs($this->admin());

    $items = Filament::getPanel('admin')->getUserMenuItems();

    // The switcher lives in the user menu, labelled in the active language.
    $this->assertArrayHasKey('locale', $items);
    $this->assertSame('Language', $items['locale']->getLabel());
  }

  public function test_customers_cannot_open_the_panel(): void
  {
    $user = User::factory()->create();
    $user->roles()->attach(Role::create(['name' => 'customer']));

    $this->actingAs($user)->get('/admin')->assertForbidden();
  }

  public function test_panel_language_defaults_to_the_env_locale_and_follows_the_session(): void
  {
    // APP_LOCALE=en in tests, so the panel starts LTR in English...
    $this->get('/admin/login')
      ->assertOk()
      ->assertSee('dir="ltr"', false);

    // ...and a session choice of Arabic flips Filament's UI to RTL.
    $this->withSession(['panel_locale' => 'ar'])
      ->get('/admin/login')
      ->assertOk()
      ->assertSee('dir="rtl"', false);
  }
}
