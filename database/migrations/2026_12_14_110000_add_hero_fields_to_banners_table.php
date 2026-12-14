<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hero-slider fields for the `hero` banner placement.
 *
 * The shared banner columns already cover the badge (`eyebrow`), headline
 * (`title`), body (`subtitle`), image and primary CTA. A hero slide also shows
 * the colored second headline line, the floating card labels and a secondary
 * button, so those get their own nullable bilingual columns. Null rows keep
 * meaning "this placement does not use the field".
 */
return new class extends Migration
{
  /**
   * Run the migrations.
   */
  public function up(): void
  {
    Schema::table('banners', function (Blueprint $table) {
      // Second, colored line of the hero headline: "Fresh Styles, [Bold Looks]".
      $table->string('accent_en')->nullable()->after('title_ar');
      $table->string('accent_ar')->nullable()->after('accent_en');

      // Floating card on the hero image: category name, "From …" price, the
      // discount bubble and the little pill ("Just in").
      $table->string('tag_en')->nullable()->after('subtitle_ar');
      $table->string('tag_ar')->nullable()->after('tag_en');
      $table->string('price_label_en')->nullable()->after('tag_ar');
      $table->string('price_label_ar')->nullable()->after('price_label_en');
      $table->string('discount_label_en')->nullable()->after('price_label_ar');
      $table->string('discount_label_ar')->nullable()->after('discount_label_en');
      $table->string('pill_en')->nullable()->after('discount_label_ar');
      $table->string('pill_ar')->nullable()->after('pill_en');

      // Optional second hero button ("Explore Collection").
      $table->string('secondary_cta_label_en')->nullable()->after('cta_url');
      $table->string('secondary_cta_label_ar')->nullable()->after('secondary_cta_label_en');
      $table->string('secondary_cta_url')->nullable()->after('secondary_cta_label_ar');
    });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::table('banners', function (Blueprint $table) {
      $table->dropColumn([
        'accent_en',
        'accent_ar',
        'tag_en',
        'tag_ar',
        'price_label_en',
        'price_label_ar',
        'discount_label_en',
        'discount_label_ar',
        'pill_en',
        'pill_ar',
        'secondary_cta_label_en',
        'secondary_cta_label_ar',
        'secondary_cta_url',
      ]);
    });
  }
};
