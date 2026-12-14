<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Storefront banners (announcement strip, promo + countdown, future placements).
 *
 * Marketing copy is bilingual like the catalog: `{field}_en` / `{field}_ar`
 * with an `_en` fallback, so one row drives both storefront languages.
 *
 * `placement` is a plain string instead of an enum so a new slot (hero, sale,
 * app banner, …) is a data change, not another migration. `starts_at` /
 * `ends_at` schedule a campaign without an admin having to remember to toggle
 * `is_active` at midnight.
 */
return new class extends Migration
{
  /**
   * Run the migrations.
   */
  public function up(): void
  {
    Schema::create('banners', function (Blueprint $table) {
      $table->id();

      // announcement | promo (see App\Models\Banner::PLACEMENTS).
      $table->string('placement', 32)->default('promo');

      // Small pill/badge above the heading (promo uses it for the campaign name).
      $table->string('eyebrow_en')->nullable();
      $table->string('eyebrow_ar')->nullable();

      // Main line. Required: a banner without text is never intentional.
      $table->string('title_en');
      $table->string('title_ar');

      $table->text('subtitle_en')->nullable();
      $table->text('subtitle_ar')->nullable();

      // Call to action. `cta_url` is shared by both languages (a path or URL).
      $table->string('cta_label_en')->nullable();
      $table->string('cta_label_ar')->nullable();
      $table->string('cta_url')->nullable();

      // Optional background image for the promo layout. Seeded rows may hold an
      // absolute URL; panel uploads store a path on the public disk.
      $table->string('image_url')->nullable();

      // Campaign window. Null on either side means "no limit".
      $table->timestamp('starts_at')->nullable();
      $table->timestamp('ends_at')->nullable();

      $table->boolean('is_active')->default(true);
      $table->unsignedInteger('sort_order')->default(0);

      $table->timestamps();

      // The public endpoint runs exactly this filter, ordered by sort_order.
      $table->index(['placement', 'is_active', 'sort_order']);
    });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::dropIfExists('banners');
  }
};
