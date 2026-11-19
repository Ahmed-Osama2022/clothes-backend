<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\OrderItem>
 */
class OrderItemFactory extends Factory
{
  /**
   * Define the model's default state.
   *
   * Only the variant is generated: the product, its name and the size/color
   * label are copied from that variant in `configure()`, so a factory-made line
   * looks exactly like one produced by checkout (and never points at a product
   * unrelated to its variant).
   *
   * @return array<string, mixed>
   */
  public function definition(): array
  {
    return [
      'order_id' => Order::factory(),
      'product_variant_id' => ProductVariant::factory(),
      'quantity' => fake()->numberBetween(1, 3),
      'unit_price' => fake()->randomFloat(2, 9, 199),
    ];
  }

  /**
   * Fill the historical snapshots before the row is inserted.
   *
   * `line_total` is stored, not recomputed on read, so it is written here from
   * the same quantity/price the row holds.
   */
  public function configure(): static
  {
    return $this->afterMaking(function (OrderItem $item): void {
      $item->line_total = number_format((float) $item->unit_price * (int) $item->quantity, 2, '.', '');

      $variant = $item->variant;

      if (! $variant) {
        return;
      }

      $item->product_id = $variant->product_id;
      $item->product_name = $variant->product?->name;
      $item->variant_label = trim(implode(' / ', array_filter([
        $variant->color_en,
        $variant->size,
      ]))) ?: null;
      $item->sku = $variant->sku;
    });
  }
}
