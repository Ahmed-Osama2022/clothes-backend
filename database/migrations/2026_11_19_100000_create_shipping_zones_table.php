<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery rates edited by admins from the panel.
 *
 * The fee is policy, not an order fact: orders snapshot the amount they were
 * charged (`orders.shipping_amount` + the label), so renaming or deleting a
 * zone here never rewrites history.
 */
return new class extends Migration
{
  /**
   * Run the migrations.
   */
  public function up(): void
  {
    Schema::create('shipping_zones', function (Blueprint $table) {
      $table->id();

      // Bilingual like the rest of the shop: name_en / name_ar with an _en
      // fallback everywhere the name is displayed.
      $table->string('name_en');
      $table->string('name_ar');

      // EGP, two decimals. 0 is a valid "free zone".
      $table->decimal('fee', 10, 2)->default(0);

      // Order subtotal from which delivery is free; null = never free.
      $table->decimal('free_over', 10, 2)->nullable();

      $table->boolean('is_active')->default(true);
      $table->unsignedInteger('sort_order')->default(0);

      $table->timestamps();
    });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::dropIfExists('shipping_zones');
  }
};
