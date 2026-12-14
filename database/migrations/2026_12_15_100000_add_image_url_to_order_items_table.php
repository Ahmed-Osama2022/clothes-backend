<?php

use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the primary photo snapshot to an order line.
 *
 * An order line is a receipt: `product_name`, `variant_label`, `sku` and
 * `line_total` are already frozen at checkout (see 2026_11_19_100200). The
 * photo was the last missing piece — the API had no image on order items at
 * all, and reading it through `items.product.images` would lose the picture the
 * moment the product is deleted, renamed or its gallery is reordered.
 *
 * The column stores whatever shape the gallery rows hold (an absolute URL for
 * seeded photos, a path on the `public` disk for admin uploads); OrderItem's
 * accessor resolves it on read, exactly like Image does.
 */
return new class extends Migration
{
  /**
   * Run the migrations.
   */
  public function up(): void
  {
    Schema::table('order_items', function (Blueprint $table) {
      // Nullable: older rows may belong to a product with no photos, and the
      // API then renders a placeholder instead of failing.
      $table->string('image_url')->nullable()->after('sku');
    });

    // Backfill existing receipts from each product's first gallery photo, so
    // orders placed before this migration also get their picture.
    DB::table('order_items')
      ->select(['id', 'product_id'])
      ->whereNotNull('product_id')
      ->orderBy('id')
      ->chunkById(200, function ($items): void {
        $productIds = collect($items)->pluck('product_id')->unique()->values()->all();

        // One query per chunk: the first photo (lowest sort_order, then id) of
        // every product on the page. Read the raw rows (not the Image model) so
        // the stored shape is preserved — the accessor resolves it on read.
        $firstImages = DB::table('images')
          ->where('imageable_type', Product::class)
          ->whereIn('imageable_id', $productIds)
          ->orderBy('sort_order')
          ->orderBy('id')
          ->get(['imageable_id', 'image_url'])
          ->unique('imageable_id')
          ->pluck('image_url', 'imageable_id');

        foreach ($items as $item) {
          $image = $firstImages->get($item->product_id);

          if ($image === null) {
            continue;
          }

          DB::table('order_items')
            ->where('id', $item->id)
            ->update(['image_url' => $image]);
        }
      });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::table('order_items', function (Blueprint $table) {
      $table->dropColumn('image_url');
    });
  }
};
