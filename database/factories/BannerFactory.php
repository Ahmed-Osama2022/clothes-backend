<?php

namespace Database\Factories;

use App\Models\Banner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Banner>
 */
class BannerFactory extends Factory
{
  /**
   * Define the model's default state.
   *
   * @return array<string, mixed>
   */
  public function definition(): array
  {
    return [
      'placement' => 'promo',
      'eyebrow_en' => fake()->words(2, true),
      'eyebrow_ar' => 'عرض خاص',
      'title_en' => fake()->sentence(3),
      'title_ar' => 'عنوان البانر',
      'subtitle_en' => fake()->sentence(8),
      'subtitle_ar' => 'نص فرعي للبانر',
      'cta_label_en' => 'Shop now',
      'cta_label_ar' => 'تسوق الآن',
      'cta_url' => '/shop',
      'image_url' => null,
      'starts_at' => null,
      'ends_at' => null,
      'is_active' => true,
      'sort_order' => 0,
    ];
  }

  /**
   * The slim announcement strip slot.
   */
  public function announcement(): static
  {
    return $this->state(fn () => [
      'placement' => 'announcement',
      'eyebrow_en' => null,
      'eyebrow_ar' => null,
      'subtitle_en' => null,
      'subtitle_ar' => null,
    ]);
  }

  /**
   * One slide of the home hero carousel.
   */
  public function hero(): static
  {
    return $this->state(fn () => [
      'placement' => 'hero',
      'eyebrow_en' => 'New Season 2026',
      'eyebrow_ar' => 'موسم جديد 2026',
      'accent_en' => 'Bold Looks',
      'accent_ar' => 'جريئة',
      'tag_en' => 'Signature Collection',
      'tag_ar' => 'المجموعة المميزة',
      'price_label_en' => 'From 49.90 L.E',
      'price_label_ar' => 'ابتداءً من 49.90 جنيه مصري',
      'discount_label_en' => '20%',
      'discount_label_ar' => '20%',
      'pill_en' => 'Just in',
      'pill_ar' => 'وصل حديثًا',
      'cta_url' => '/category/signature-collection',
      'secondary_cta_label_en' => 'Explore Collection',
      'secondary_cta_label_ar' => 'استكشف المجموعة',
      'secondary_cta_url' => '/shop',
    ]);
  }

  /**
   * A banner the storefront must not receive.
   */
  public function inactive(): static
  {
    return $this->state(fn () => ['is_active' => false]);
  }

  /**
   * A campaign that has already ended.
   */
  public function expired(): static
  {
    return $this->state(fn () => [
      'starts_at' => now()->subDays(10),
      'ends_at' => now()->subDay(),
    ]);
  }

  /**
   * A campaign that starts in the future.
   */
  public function upcoming(): static
  {
    return $this->state(fn () => [
      'starts_at' => now()->addDay(),
      'ends_at' => now()->addDays(10),
    ]);
  }
}
