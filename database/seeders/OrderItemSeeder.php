<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Seeder;

class OrderItemSeeder extends Seeder
{
  /**
   * Give every order 1-2 line items, each pointing at a random variant of the
   * product and snapshotting its effective price, name, size/color label and
   * SKU. Afterwards the order's `subtotal` and `total_amount` are recomputed
   * from the stored lines plus the shipping/discount already on the order, so
   * the seeded receipt is internally consistent.
   *
   * Idempotent: orders that already have lines are left untouched, so
   * re-running `db:seed` never adds duplicate lines (or double-charges a total).
   */
  public function run(): void
  {
    Order::all()->each(function (Order $order) {
      if ($order->items()->exists()) {
        return;
      }

      Product::inRandomOrder()
        ->take(fake()->numberBetween(1, 2))
        ->get()
        ->each(function (Product $product) use ($order) {
          $variant = $product->variants()->inRandomOrder()->first();

          if (! $variant) {
            return;
          }

          $quantity = fake()->numberBetween(1, 3);
          // Variant price falls back to the product's price when null.
          $unitPrice = $variant->price ?? $product->price;

          $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'variant_label' => trim(implode(' / ', array_filter([
              $variant->color_en,
              $variant->size,
            ]))) ?: null,
            'sku' => $variant->sku,
            'product_variant_id' => $variant->id,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'line_total' => number_format((float) $unitPrice * $quantity, 2, '.', ''),
          ]);
        });

      $subtotal = $order->items()->get()
        ->sum(fn ($item) => (float) $item->line_total);

      $total = $subtotal
        + (float) $order->shipping_amount
        - (float) $order->discount_amount;

      // Keep the seeded "placed at" timestamp intact: the totals are corrected
      // to match the lines, but that is not a real update to the order.
      $order->timestamps = false;
      $order->update([
        'subtotal' => number_format($subtotal, 2, '.', ''),
        'total_amount' => number_format($total, 2, '.', ''),
      ]);
      $order->timestamps = true;
    });
  }
}
