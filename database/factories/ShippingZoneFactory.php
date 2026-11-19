<?php

namespace Database\Factories;

use App\Models\ShippingZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ShippingZone>
 */
class ShippingZoneFactory extends Factory
{
  /**
   * Define the model's default state.
   *
   * @return array<string, mixed>
   */
  public function definition(): array
  {
    return [
      'name_en' => fake()->unique()->city() . ' delivery',
      'name_ar' => 'توصيل ' . fake()->city(),
      'fee' => fake()->randomElement(['30.00', '45.00', '60.00', '75.00']),
      'free_over' => fake()->boolean(40) ? '1500.00' : null,
      'is_active' => true,
      'sort_order' => fake()->numberBetween(0, 10),
    ];
  }

  /**
   * A zone the storefront must not offer.
   */
  public function inactive(): static
  {
    return $this->state(fn () => ['is_active' => false]);
  }
}
