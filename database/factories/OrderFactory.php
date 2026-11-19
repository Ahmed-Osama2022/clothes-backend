<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\ShippingZone;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Order>
 */
class OrderFactory extends Factory
{
  /**
   * Define the model's default state.
   *
   * The order starts without delivery: `subtotal` is the whole amount and
   * `total_amount` mirrors it, so `subtotal + shipping - discount` always
   * holds. Use `withZone()` to attach a delivery rate and let the factory keep
   * the totals consistent.
   *
   * `user_id` is always a real user. Use `->for($user)` to attach a specific
   * customer.
   *
   * @return array<string, mixed>
   */
  public function definition(): array
  {
    $subtotal = fake()->randomFloat(2, 50, 800);

    return [
      'user_id' => User::factory(),
      'status' => fake()->randomElement(Order::STATUSES),
      'subtotal' => number_format($subtotal, 2, '.', ''),
      'shipping_amount' => '0.00',
      'discount_amount' => '0.00',
      'shipping_label_en' => null,
      'shipping_label_ar' => null,
      'shipping_zone_id' => null,
      'total_amount' => number_format($subtotal, 2, '.', ''),
    ];
  }

  /**
   * Attach a delivery rate and snapshot its labels.
   *
   * The fee comes from the zone for the generated subtotal (so a `free_over`
   * threshold is honoured), and the total is recomputed from the three parts.
   */
  public function withZone(ShippingZone $zone): static
  {
    return $this->state(function (array $attributes) use ($zone): array {
      $subtotal = (float) $attributes['subtotal'];
      $shipping = (float) $zone->feeFor($subtotal);
      $discount = (float) ($attributes['discount_amount'] ?? 0);

      return [
        'shipping_zone_id' => $zone->id,
        'shipping_label_en' => $zone->name_en,
        'shipping_label_ar' => $zone->name_ar,
        'shipping_amount' => number_format($shipping, 2, '.', ''),
        'total_amount' => number_format($subtotal + $shipping - $discount, 2, '.', ''),
      ];
    });
  }

  /**
   * Force a lifecycle status (handy in seeders and tests).
   */
  public function status(string $status): static
  {
    return $this->state(fn () => ['status' => $status]);
  }
}
