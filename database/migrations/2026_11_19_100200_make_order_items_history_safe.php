<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Makes an order line a historical record.
 *
 * Previously `order_items.product_id` was `ON DELETE CASCADE`: deleting a
 * product from the panel silently deleted its sold lines, leaving the parent
 * order with a total that no longer matched its items. The FK becomes
 * `nullable + SET NULL` (like `product_variant_id`) and the line keeps its own
 * snapshot of what was bought.
 *
 * `line_total` is stored rather than recomputed so a receipt cannot change when
 * prices or catalog rows do.
 */
return new class extends Migration
{
  /**
   * Run the migrations.
   */
  public function up(): void
  {
    Schema::table('order_items', function (Blueprint $table) {
      $table->dropForeign(['product_id']);
    });

    Schema::table('order_items', function (Blueprint $table) {
      $table->unsignedBigInteger('product_id')->nullable()->change();

      // Snapshots: "Black / M", the SKU and the product name at sale time.
      $table->string('product_name')->nullable()->after('product_id');
      $table->string('variant_label', 120)->nullable()->after('product_name');
      $table->string('sku', 64)->nullable()->after('variant_label');
      $table->decimal('line_total', 10, 2)->default(0)->after('unit_price');

      $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
    });

    DB::table('order_items')
      ->select(['id', 'product_id', 'product_variant_id', 'quantity', 'unit_price'])
      ->orderBy('id')
      ->chunkById(200, function ($items): void {
        $productIds = collect($items)->pluck('product_id')->filter()->unique()->all();
        $variantIds = collect($items)->pluck('product_variant_id')->filter()->unique()->all();

        $products = DB::table('products')
          ->whereIn('id', $productIds)
          ->get(['id', 'name'])
          ->keyBy('id');

        $variants = DB::table('product_variants')
          ->whereIn('id', $variantIds)
          ->get(['id', 'size', 'color_en', 'color_ar', 'sku'])
          ->keyBy('id');

        foreach ($items as $item) {
          $product = $products->get($item->product_id);
          $variant = $variants->get($item->product_variant_id);

          $label = $variant
            ? trim(implode(' / ', array_filter([$variant->color_en, $variant->size])))
            : null;

          DB::table('order_items')
            ->where('id', $item->id)
            ->update([
              'product_name' => $product?->name,
              'variant_label' => $label ?: null,
              'sku' => $variant?->sku,
              'line_total' => (float) $item->unit_price * (int) $item->quantity,
            ]);
        }
      });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::table('order_items', function (Blueprint $table) {
      $table->dropForeign(['product_id']);
    });

    // Rows whose product was deleted can no longer satisfy the NOT NULL FK.
    // Deleting them is the only way back, and it matches the old CASCADE.
    DB::table('order_items')->whereNull('product_id')->delete();

    Schema::table('order_items', function (Blueprint $table) {
      $table->unsignedBigInteger('product_id')->nullable(false)->change();
      $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
      $table->dropColumn(['product_name', 'variant_label', 'sku', 'line_total']);
    });
  }
};
