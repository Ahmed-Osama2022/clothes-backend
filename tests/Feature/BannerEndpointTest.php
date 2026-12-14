<?php

namespace Tests\Feature;

use App\Models\Banner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Public storefront banners (GET /api/v1/banners).
 *
 * The endpoint is what the Vue home page renders, so these tests pin the three
 * contracts the frontend relies on:
 * - only live rows (active AND inside the schedule window) are returned;
 * - copy is translated for ?lang= with the project-wide `_en` fallback;
 * - rows keep the admin-defined order and can be filtered by placement.
 */
class BannerEndpointTest extends TestCase
{
  use RefreshDatabase;

  /**
   * Seed one banner per slot so every response can be asserted deterministically.
   */
  private function seedBanners(): void
  {
    Banner::factory()->announcement()->create([
      'title_en' => 'Free shipping over 50',
      'title_ar' => 'توصيل مجاني فوق 50',
      'cta_label_en' => 'Shop now',
      'cta_label_ar' => 'تسوق الآن',
      'cta_url' => '/shop',
      'sort_order' => 1,
    ]);

    Banner::factory()->create([
      'eyebrow_en' => 'Limited offer',
      'eyebrow_ar' => 'عرض محدود',
      'title_en' => 'Season sale',
      'title_ar' => 'تخفيضات الموسم',
      'subtitle_en' => 'Up to 40% off.',
      'subtitle_ar' => 'حتى 40% خصم.',
      'cta_label_en' => 'Shop the sale',
      'cta_label_ar' => 'تسوق العرض',
      'cta_url' => '/shop',
      'sort_order' => 2,
    ]);
  }

  /**
   * The English payload exposes the documented shape, in sort order.
   */
  public function test_banners_returns_active_rows_in_sort_order(): void
  {
    $this->seedBanners();

    $response = $this->getJson('/api/v1/banners?lang=en');

    $response->assertOk()
      ->assertJsonCount(2, 'data')
      ->assertJsonPath('data.0.placement', 'announcement')
      ->assertJsonPath('data.0.title', 'Free shipping over 50')
      ->assertJsonPath('data.0.ctaLabel', 'Shop now')
      ->assertJsonPath('data.0.ctaUrl', '/shop')
      ->assertJsonPath('data.1.placement', 'promo')
      ->assertJsonPath('data.1.eyebrow', 'Limited offer')
      ->assertJsonPath('data.1.subtitle', 'Up to 40% off.')
      ->assertJsonStructure([
        'data' => [[
          'id',
          'placement',
          'eyebrow',
          'title',
          'accent',
          'subtitle',
          'tag',
          'priceLabel',
          'discountLabel',
          'pill',
          'ctaLabel',
          'ctaUrl',
          'secondaryCtaLabel',
          'secondaryCtaUrl',
          'image',
          'startsAt',
          'endsAt',
        ]],
      ]);
  }

  /**
   * ?lang=ar switches every localized column.
   */
  public function test_banners_returns_the_arabic_copy(): void
  {
    $this->seedBanners();

    $this->getJson('/api/v1/banners?lang=ar')
      ->assertOk()
      ->assertJsonPath('data.0.title', 'توصيل مجاني فوق 50')
      ->assertJsonPath('data.0.ctaLabel', 'تسوق الآن')
      ->assertJsonPath('data.1.eyebrow', 'عرض محدود')
      ->assertJsonPath('data.1.subtitle', 'حتى 40% خصم.');
  }

  /**
   * Per-locale columns fall back to English when the translation is empty.
   */
  public function test_banners_fall_back_to_english_when_a_translation_is_missing(): void
  {
    // `title` is required in both languages (DB constraint), but the optional
    // copy fields may be translated on one side only.
    Banner::factory()->create([
      'title_en' => 'Season sale',
      'title_ar' => 'تخفيضات الموسم',
      'subtitle_en' => 'Up to 40% off.',
      'subtitle_ar' => null,
      'cta_label_en' => 'Shop the sale',
      'cta_label_ar' => null,
    ]);

    $this->getJson('/api/v1/banners?lang=ar')
      ->assertOk()
      ->assertJsonPath('data.0.title', 'تخفيضات الموسم')
      ->assertJsonPath('data.0.subtitle', 'Up to 40% off.')
      ->assertJsonPath('data.0.ctaLabel', 'Shop the sale');
  }

  /**
   * `?placement=` narrows the payload to one slot.
   */
  public function test_banners_can_be_filtered_by_placement(): void
  {
    $this->seedBanners();

    $this->getJson('/api/v1/banners?placement=promo')
      ->assertOk()
      ->assertJsonCount(1, 'data')
      ->assertJsonPath('data.0.placement', 'promo');
  }

  /**
   * The hero placement returns every live slide in sort order with its
   * hero-only fields; the announcement strip leaves those fields null.
   */
  public function test_hero_placement_returns_all_slides_in_sort_order(): void
  {
    Banner::factory()->hero()->create([
      'title_en' => 'Second slide',
      'title_ar' => 'الشريحة الثانية',
      'sort_order' => 2,
    ]);
    Banner::factory()->hero()->create([
      'title_en' => 'First slide',
      'title_ar' => 'الشريحة الأولى',
      'sort_order' => 1,
    ]);
    Banner::factory()->announcement()->create();

    $response = $this->getJson('/api/v1/banners?lang=en&placement=hero');

    $response->assertOk()
      ->assertJsonCount(2, 'data')
      ->assertJsonPath('data.0.title', 'First slide')
      ->assertJsonPath('data.0.accent', 'Bold Looks')
      ->assertJsonPath('data.0.tag', 'Signature Collection')
      ->assertJsonPath('data.0.priceLabel', 'From 49.90 L.E')
      ->assertJsonPath('data.0.discountLabel', '20%')
      ->assertJsonPath('data.0.pill', 'Just in')
      ->assertJsonPath('data.0.ctaUrl', '/category/signature-collection')
      ->assertJsonPath('data.0.secondaryCtaLabel', 'Explore Collection')
      ->assertJsonPath('data.0.secondaryCtaUrl', '/shop')
      ->assertJsonPath('data.1.title', 'Second slide');

    // Arabic copy resolves for the same hero fields.
    $this->getJson('/api/v1/banners?lang=ar&placement=hero')
      ->assertOk()
      ->assertJsonPath('data.0.title', 'الشريحة الأولى')
      ->assertJsonPath('data.0.accent', 'جريئة')
      ->assertJsonPath('data.0.pill', 'وصل حديثًا');
  }

  /**
   * Non-hero slots keep the hero-only fields null, so clients can ignore them.
   */
  public function test_non_hero_banners_have_null_hero_fields(): void
  {
    $this->seedBanners();

    $this->getJson('/api/v1/banners?placement=announcement')
      ->assertOk()
      ->assertJsonPath('data.0.accent', null)
      ->assertJsonPath('data.0.tag', null)
      ->assertJsonPath('data.0.pill', null)
      ->assertJsonPath('data.0.secondaryCtaLabel', null)
      ->assertJsonPath('data.0.secondaryCtaUrl', null);
  }

  /**
   * Unknown placements are rejected with the project-wide 422 shape.
   */
  public function test_an_unknown_placement_is_rejected(): void
  {
    $this->getJson('/api/v1/banners?placement=bogus')
      ->assertStatus(422)
      ->assertJsonValidationErrors('placement');
  }

  /**
   * Deactivated rows never reach the storefront.
   */
  public function test_inactive_banners_are_not_returned(): void
  {
    Banner::factory()->inactive()->create();

    $this->getJson('/api/v1/banners')
      ->assertOk()
      ->assertJsonCount(0, 'data');
  }

  /**
   * Campaigns outside their schedule window are hidden by the model scope, even
   * with `is_active` left on.
   */
  public function test_expired_and_upcoming_banners_are_not_returned(): void
  {
    Banner::factory()->expired()->create();
    Banner::factory()->upcoming()->create();

    $this->getJson('/api/v1/banners')
      ->assertOk()
      ->assertJsonCount(0, 'data');
  }

  /**
   * A live campaign between both dates is returned.
   */
  public function test_a_banner_inside_its_schedule_window_is_returned(): void
  {
    Banner::factory()->create([
      'starts_at' => now()->subHour(),
      'ends_at' => now()->addHour(),
    ]);

    $this->getJson('/api/v1/banners')
      ->assertOk()
      ->assertJsonCount(1, 'data');
  }

  /**
   * A banner with no dates is always live while active.
   */
  public function test_a_banner_without_dates_is_always_live(): void
  {
    Banner::factory()->create(['starts_at' => null, 'ends_at' => null]);

    $this->getJson('/api/v1/banners')
      ->assertOk()
      ->assertJsonCount(1, 'data');
  }

  /**
   * An empty list is a valid 200 with `data: []`, not a 404.
   */
  public function test_an_empty_list_is_a_successful_response(): void
  {
    $this->getJson('/api/v1/banners')
      ->assertOk()
      ->assertExactJson(['data' => []]);
  }
}
