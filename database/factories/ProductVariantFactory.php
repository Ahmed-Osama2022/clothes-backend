<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ProductVariant>
 */
class ProductVariantFactory extends Factory
{
  /**
   * Color options with their localized names and swatch hex.
   *
   * Shared with ProductSeeder, so a real catalog and factory-made test data draw
   * from the same palette (which is what keeps colored galleries realistic).
   *
   * @var array<int, array{en: string, ar: string, hex: string}>
   */
  public const COLORS = [
    ['en' => 'White', 'ar' => 'أبيض', 'hex' => '#FFFFFF'],
    ['en' => 'Black', 'ar' => 'أسود', 'hex' => '#111111'],
    ['en' => 'Beige', 'ar' => 'بيج', 'hex' => '#F5F5DC'],
    ['en' => 'Navy', 'ar' => 'كحلي', 'hex' => '#001F3F'],
    ['en' => 'Grey', 'ar' => 'رمادي', 'hex' => '#808080'],
    ['en' => 'Olive', 'ar' => 'زيتي', 'hex' => '#556B2F'],
    ['en' => 'Burgundy', 'ar' => 'عنابي', 'hex' => '#800020'],
    ['en' => 'Sand', 'ar' => 'رملي', 'hex' => '#C2B280'],
  ];

  /**
   * Define the model's default state.
   *
   * `sku` is omitted on purpose — the model generates one from the product
   * slug + size + color on create.
   *
   * @return array<string, mixed>
   */
  public function definition(): array
  {
    $color = fake()->randomElement(self::COLORS);

    return [
      'product_id' => Product::factory(),
      'size' => fake()->randomElement(['XS', 'S', 'M', 'L', 'XL']),
      'color_en' => $color['en'],
      'color_ar' => $color['ar'],
      'color_hex' => $color['hex'],
      'price' => null,
      'quantity' => fake()->numberBetween(0, 20),
      'is_active' => true,
      'sort_order' => 0,
    ];
  }

  /**
   * Put a known English color on the variant (name, Arabic name and hex all
   * follow), so tests and demos can build a specific swatch instead of a random
   * one. Unknown names fall back to the first palette entry instead of failing.
   */
  public function color(string $englishName): static
  {
    $color = collect(self::COLORS)->firstWhere('en', $englishName) ?? self::COLORS[0];

    return $this->state(fn() => [
      'color_en' => $color['en'],
      'color_ar' => $color['ar'],
      'color_hex' => $color['hex'],
    ]);
  }

  /**
   * Leave a variant on the site but unsellable (the size selector renders it
   * disabled) — the state the checkout stock check rejects.
   */
  public function outOfStock(): static
  {
    return $this->state(fn() => ['quantity' => 0]);
  }

  /**
   * Set an exact stock level, e.g. `->withStock(3)` for a low-stock badge.
   */
  public function withStock(int $quantity): static
  {
    return $this->state(fn() => ['quantity' => $quantity]);
  }
}
