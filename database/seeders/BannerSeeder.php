<?php

namespace Database\Seeders;

use App\Models\Banner;
use Illuminate\Database\Seeder;

/**
 * The storefront banners the home page renders today.
 *
 * Copies match what the Vue app used to hardcode (English + Arabic):
 * - announcement: the slim top strip (placeholder until replaced in the panel);
 * - promo: the promo panel with a countdown;
 * - hero: the three-slide home carousel, in display order.
 *
 * Each placement is seeded only when it has no rows yet, so an admin who
 * replaces a banner in the panel never gets the demo copy back on the next
 * db:seed.
 */
class BannerSeeder extends Seeder
{
  /**
   * Run the database seeds.
   */
  public function run(): void
  {
    $banners = [
      [
        'placement' => 'announcement',
        'title_en' => 'Free shipping on orders over 50 L.E',
        'title_ar' => 'توصيل مجاني للطلبات فوق 50 جنية',
        'cta_label_en' => 'Shop now',
        'cta_label_ar' => 'تسوق الآن',
        'cta_url' => '/shop',
        'sort_order' => 1,
      ],
      [
        'placement' => 'promo',
        'eyebrow_en' => 'Limited offer',
        'eyebrow_ar' => 'عرض محدود',
        'title_en' => 'Season sale up to 40% off',
        'title_ar' => 'تخفيضات الموسم حتى 40%',
        'subtitle_en' => 'Refresh your wardrobe with our newest arrivals — the offer ends soon.',
        'subtitle_ar' => 'جددي خزانتك بأحدث الوصولات — العرض ينتهي قريبًا.',
        'cta_label_en' => 'Shop the sale',
        'cta_label_ar' => 'تسوق العرض',
        'cta_url' => '/shop',
        // Same stock photo the storefront used before the API existed.
        'image_url' => 'https://images.unsplash.com/photo-1441986300917-64674bd600d8?auto=format&fit=crop&q=80&w=1600',
        // Fixed end date keeps the seeded countdown tangible; admins can move
        // it or drop it entirely from the panel.
        'ends_at' => now()->addDays(7),
        'sort_order' => 2,
      ],
    ];

    foreach ($banners as $banner) {
      $exists = Banner::query()
        ->where('placement', $banner['placement'])
        ->exists();

      if (! $exists) {
        Banner::query()->create($banner + ['is_active' => true]);
      }
    }

    // Hero slides: one row per slide, ordered by sort_order. Seeded as a set so
    // the carousel never starts with only the first slide.
    if (! Banner::query()->where('placement', 'hero')->exists()) {
      $heroSlides = [
        [
          'eyebrow_en' => 'New Season 2026',
          'eyebrow_ar' => 'موسم جديد 2026',
          'title_en' => 'Fresh Styles,',
          'title_ar' => 'إطلالات جديدة،',
          'accent_en' => 'Bold Looks',
          'accent_ar' => 'جريئة',
          'subtitle_en' => 'Discover the latest drops curated for your everyday — effortless pieces made to move with you.',
          'subtitle_ar' => 'اكتشف أحدث الإطلالات المختارة ليومك — قطع بسيطة صُنعت لتتحرك معك.',
          'tag_en' => 'Signature Collection',
          'tag_ar' => 'المجموعة المميزة',
          'price_label_en' => 'From 49.90 L.E',
          'price_label_ar' => 'ابتداءً من 49.90 جنيه مصري',
          'discount_label_en' => '20%',
          'discount_label_ar' => '20%',
          'pill_en' => 'Just in',
          'pill_ar' => 'وصل حديثًا',
          'cta_label_en' => 'Shop Now',
          'cta_label_ar' => 'تسوق الآن',
          'cta_url' => '/category/signature-collection',
          'secondary_cta_label_en' => 'Explore Collection',
          'secondary_cta_label_ar' => 'استكشف المجموعة',
          'secondary_cta_url' => '/shop',
          'image_url' => 'https://images.unsplash.com/photo-1445205170230-053b83016050?auto=format&fit=crop&q=80&w=900',
          'sort_order' => 1,
        ],
        [
          'eyebrow_en' => 'Weekly Sale',
          'eyebrow_ar' => 'عرض الأسبوع',
          'title_en' => 'Up to 50% Off',
          'title_ar' => 'خصم يصل إلى 50%',
          'accent_en' => 'This Week',
          'accent_ar' => 'هذا الأسبوع',
          'subtitle_en' => 'Seasonal favorites at unbeatable prices. Stock up before the sale ends this Sunday.',
          'subtitle_ar' => 'مفضلات موسمية بأسعار لا تُقاوم. خزّن قبل انتهاء العرض يوم الأحد.',
          'tag_en' => 'Mid-Season Sale',
          'tag_ar' => 'تخفيضات منتصف الموسم',
          'price_label_en' => 'From 19.99 L.E',
          'price_label_ar' => 'ابتداءً من 19.99 جنيه مصري',
          'discount_label_en' => '50%',
          'discount_label_ar' => '50%',
          'pill_en' => 'Limited',
          'pill_ar' => 'محدود',
          'cta_label_en' => 'Shop Now',
          'cta_label_ar' => 'تسوق الآن',
          'cta_url' => '/category/mid-season-sale',
          'secondary_cta_label_en' => 'Explore Collection',
          'secondary_cta_label_ar' => 'استكشف المجموعة',
          'secondary_cta_url' => '/shop',
          'image_url' => 'https://images.unsplash.com/photo-1441986300917-64674bd600d8?auto=format&fit=crop&q=80&w=900',
          'sort_order' => 2,
        ],
        [
          'eyebrow_en' => 'New Arrivals',
          'eyebrow_ar' => 'وصل حديثًا',
          'title_en' => 'Your Wardrobe,',
          'title_ar' => 'خزانتك،',
          'accent_en' => 'Upgraded',
          'accent_ar' => 'بمستوى جديد',
          'subtitle_en' => 'Everyday essentials and statement pieces — sustainably made, seriously comfortable.',
          'subtitle_ar' => 'أساسيات يومية وقطع مميزة — صُنّعت بطرق مستدامة وراحة حقيقية.',
          'tag_en' => 'Best Sellers',
          'tag_ar' => 'الأكثر مبيعًا',
          'price_label_en' => 'From 29.00 L.E',
          'price_label_ar' => 'ابتداءً من 29.00 جنيه مصري',
          'discount_label_en' => '15%',
          'discount_label_ar' => '15%',
          'pill_en' => 'Trending',
          'pill_ar' => 'رائج',
          'cta_label_en' => 'Shop Now',
          'cta_label_ar' => 'تسوق الآن',
          'cta_url' => '/category/best-sellers',
          'secondary_cta_label_en' => 'Explore Collection',
          'secondary_cta_label_ar' => 'استكشف المجموعة',
          'secondary_cta_url' => '/shop',
          'image_url' => 'https://images.unsplash.com/photo-1434389677669-e08b4cac3105?auto=format&fit=crop&q=80&w=900',
          'sort_order' => 3,
        ],
      ];

      foreach ($heroSlides as $slide) {
        Banner::query()->create(['placement' => 'hero', 'is_active' => true] + $slide);
      }
    }
  }
}
