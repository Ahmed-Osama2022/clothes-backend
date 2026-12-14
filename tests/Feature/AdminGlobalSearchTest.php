<?php

namespace Tests\Feature;

use App\Filament\Support\Money;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Order;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\ShippingZone;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Livewire\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The top-bar search is the panel's quickest way into a record, and the panel
 * defaults to Arabic — so it must match both translations, SKUs and customers,
 * not just the English title column.
 */
class AdminGlobalSearchTest extends TestCase
{
  use RefreshDatabase;

  private User $admin;

  private Category $category;

  private Product $product;

  private ProductVariant $variant;

  private Order $order;

  private Page $page;

  private User $customer;

  protected function setUp(): void
  {
    parent::setUp();

    $this->admin = User::factory()->create(['name' => 'Shop Admin', 'email' => 'admin@example.com']);
    $this->admin->roles()->attach(Role::create(['name' => 'admin']));

    $this->customer = User::factory()->create(['name' => 'Nora Customer', 'email' => 'nora@example.com']);

    $this->actingAs($this->admin);

    $this->category = Category::factory()->create([
      'name' => 'Shirts',
      'title_en' => 'Shirts',
      'title_ar' => 'قمصان',
    ]);

    $this->product = Product::factory()->create([
      'category_id' => $this->category->id,
      'name' => 'Classic White Tee',
      'title_en' => 'Classic Tee',
      'title_ar' => 'تيشيرت أبيض',
      'price' => '24.99',
    ]);

    $this->variant = ProductVariant::factory()->for($this->product)->create([
      'sku' => 'CWT-M-WHITE',
      'color_en' => 'White',
      'color_ar' => 'أبيض',
      'size' => 'M',
      'quantity' => 4,
    ]);

    $this->order = Order::factory()->create([
      'user_id' => $this->customer->id,
      'status' => 'pending',
      'total_amount' => '49.98',
    ]);

    $this->page = Page::factory()->create([
      'slug' => 'about',
      'title_en' => 'About us',
      'title_ar' => 'من نحن',
    ]);
  }

  /**
   * Every result the top-bar dropdown would show for the term, as title => URL.
   *
   * @return array<string, string>
   */
  private function search(string $term, string $locale = 'en'): array
  {
    app()->setLocale($locale);

    $results = Filament::getGlobalSearchProvider()->getResults($term);

    if (! $results) {
      return [];
    }

    return $results->getCategories()
      ->flatMap(fn ($grouped): array => collect($grouped)
        ->mapWithKeys(fn ($result): array => [(string) $result->title => $result->url])
        ->all())
      ->all();
  }

  public function test_products_are_found_by_both_titles(): void
  {
    $results = $this->search('Classic');

    $this->assertArrayHasKey('Classic Tee', $results);
    $this->assertStringContainsString('/admin/products/', $results['Classic Tee']);

    // The Arabic column is searchable too, and the heading follows the locale.
    $results = $this->search('تيشيرت', 'ar');

    $this->assertArrayHasKey('تيشيرت أبيض', $results);
    $this->assertStringContainsString('/admin/products/', $results['تيشيرت أبيض']);
  }

  public function test_products_are_found_by_variant_sku(): void
  {
    $results = $this->search('CWT-M');

    $this->assertArrayHasKey('Classic Tee', $results);
    $this->assertStringContainsString('/admin/products/', $results['Classic Tee']);
  }

  public function test_variants_are_found_by_sku_colour_and_size(): void
  {
    $results = $this->search('CWT-M');
    $this->assertArrayHasKey('CWT-M-WHITE', $results);
    $this->assertStringContainsString('/admin/product-variants/', $results['CWT-M-WHITE']);

    // Arabic colour name.
    $this->assertArrayHasKey('CWT-M-WHITE', $this->search('أبيض', 'ar'));

    // A bare size is still an OR match on the variant's own column.
    $this->assertArrayHasKey('CWT-M-WHITE', $this->search('M'));
  }

  public function test_categories_are_found_by_their_arabic_title(): void
  {
    $results = $this->search('قمصان', 'ar');

    $this->assertArrayHasKey('قمصان', $results);
    $this->assertStringContainsString('/admin/categories/', $results['قمصان']);

    $this->assertArrayHasKey('Shirts', $this->search('Shirts'));
  }

  public function test_users_are_found_by_email(): void
  {
    $results = $this->search('nora@example.com');

    $this->assertArrayHasKey('Nora Customer', $results);
    $this->assertStringContainsString('/admin/users/', $results['Nora Customer']);
  }

  public function test_orders_are_found_by_customer_and_titled_by_their_number(): void
  {
    // The email matches the customer account as well, so the dropdown
    // legitimately offers both records.
    $results = $this->search('nora@example.com');

    $this->assertArrayHasKey($this->order->number, $results);
    $this->assertStringContainsString('/admin/orders/', $results[$this->order->number]);

    $this->assertArrayHasKey($this->order->number, $this->search('Nora Customer'));
  }

  public function test_pages_are_found_by_their_arabic_title_and_titled_in_the_panel_language(): void
  {
    $results = $this->search('About');

    $this->assertArrayHasKey('About us', $results);
    $this->assertStringContainsString('/admin/pages/about', $results['About us']);

    // `$recordTitleAttribute` is title_en; the heading must still be Arabic.
    $this->assertArrayHasKey('من نحن', $this->search('من نحن', 'ar'));
  }

  public function test_shipping_zones_are_found_by_either_translation(): void
  {
    ShippingZone::factory()->create([
      'name_en' => 'Cairo & Giza',
      'name_ar' => 'القاهرة والجيزة',
      'fee' => '50.00',
    ]);

    $this->assertArrayHasKey('Cairo & Giza', $this->search('Cairo'));

    $results = $this->search('القاهرة', 'ar');

    $this->assertArrayHasKey('القاهرة والجيزة', $results);
    $this->assertStringContainsString('/admin/shipping-zones/', $results['القاهرة والجيزة']);
  }

  public function test_banners_are_found_by_either_translation(): void
  {
    Banner::factory()->create([
      'title_en' => 'Season sale',
      'title_ar' => 'تخفيضات الموسم',
    ]);

    $this->assertArrayHasKey('Season sale', $this->search('Season'));

    $results = $this->search('تخفيضات', 'ar');

    $this->assertArrayHasKey('تخفيضات الموسم', $results);
    $this->assertStringContainsString('/admin/banners/', $results['تخفيضات الموسم']);
  }

  public function test_results_carry_detail_rows_for_disambiguation(): void
  {
    app()->setLocale('en');

    $results = Filament::getGlobalSearchProvider()->getResults('Classic');

    $productResult = $results->getCategories()
      ->flatMap(fn ($grouped) => collect($grouped))
      ->first(fn ($result): bool => (string) $result->title === 'Classic Tee');

    $this->assertNotNull($productResult);
    $this->assertSame('Shirts', $productResult->details['Category']);
    $this->assertSame(Money::format('24.99'), $productResult->details['Price']);
  }

  public function test_the_top_bar_component_renders_the_matching_record(): void
  {
    $this->actingAs($this->admin);

    Livewire::test(GlobalSearch::class)
      ->set('search', 'Nora')
      ->assertSee('Nora Customer');
  }
}
