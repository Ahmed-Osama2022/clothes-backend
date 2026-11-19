<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turns `orders` into a financial record instead of a running total:
 *
 *  - a stable human reference (`number`) instead of exposing the id;
 *  - a decomposed total (`subtotal` + `shipping_amount` - `discount_amount`);
 *  - the shipping charge and zone label as they were when the order was placed;
 *  - soft deletes, so an admin can no longer erase an order irreversibly;
 *  - `user_id` nullable with `ON DELETE SET NULL`, so deleting an account keeps
 *    the order history (previously the CASCADE wiped the customer's orders).
 *
 * Existing rows are backfilled: `subtotal = total_amount`, shipping/discount 0,
 * and a number derived from the id (`ORD-<year>-000123`).
 */
return new class extends Migration
{
  /**
   * Run the migrations.
   */
  public function up(): void
  {
    Schema::table('orders', function (Blueprint $table) {
      // Human reference for support, invoices and couriers. Unique, but
      // nullable so a row can exist between INSERT and the model's number
      // assignment; every row created by the app gets one.
      $table->string('number', 24)->nullable()->unique()->after('id');

      // Goods-only amount. `total_amount` = subtotal + shipping - discount.
      $table->decimal('subtotal', 10, 2)->default(0)->after('status');
      $table->decimal('shipping_amount', 10, 2)->default(0)->after('subtotal');
      $table->decimal('discount_amount', 10, 2)->default(0)->after('shipping_amount');

      // Snapshot of the rate the customer chose, so renaming/deleting a zone
      // does not change what the order says.
      $table->string('shipping_label_en')->nullable()->after('shipping_amount');
      $table->string('shipping_label_ar')->nullable()->after('shipping_label_en');
      $table->foreignId('shipping_zone_id')
        ->nullable()
        ->after('shipping_label_ar')
        ->constrained('shipping_zones')
        ->nullOnDelete();

      $table->softDeletes();

      // The panel filters by status and the storefront lists a customer's
      // history newest first; both were full scans.
      $table->index(['status', 'created_at']);
      $table->index(['user_id', 'created_at']);
    });

    // Deleting a customer must not delete their orders. `user_id` becomes
    // nullable so `ON DELETE SET NULL` can preserve the row.
    Schema::table('orders', function (Blueprint $table) {
      $table->dropForeign(['user_id']);
    });

    Schema::table('orders', function (Blueprint $table) {
      $table->unsignedBigInteger('user_id')->nullable()->change();
      $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
    });

    // Existing orders had no shipping concept: the whole total was goods.
    DB::table('orders')->update(['subtotal' => DB::raw('total_amount')]);

    // `number` is assigned by the Order model on create; backfill the rows that
    // predate the column.
    DB::table('orders')
      ->whereNull('number')
      ->select(['id', 'created_at'])
      ->orderBy('id')
      ->chunkById(200, function ($orders): void {
        foreach ($orders as $order) {
          $year = $order->created_at
            ? Carbon::parse($order->created_at)->format('Y')
            : now()->format('Y');

          DB::table('orders')
            ->where('id', $order->id)
            ->update([
              'number' => 'ORD-' . $year . '-' . str_pad((string) $order->id, 6, '0', STR_PAD_LEFT),
            ]);
        }
      });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::table('orders', function (Blueprint $table) {
      $table->dropForeign(['user_id']);
    });

    Schema::table('orders', function (Blueprint $table) {
      $table->unsignedBigInteger('user_id')->nullable(false)->change();
      $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
    });

    Schema::table('orders', function (Blueprint $table) {
      $table->dropForeign(['shipping_zone_id']);
      $table->dropIndex(['status', 'created_at']);
      $table->dropIndex(['user_id', 'created_at']);
      $table->dropUnique(['number']);
      $table->dropSoftDeletes();
      $table->dropColumn([
        'number',
        'subtotal',
        'shipping_amount',
        'discount_amount',
        'shipping_label_en',
        'shipping_label_ar',
        'shipping_zone_id',
      ]);
    });
  }
};
