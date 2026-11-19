<?php

namespace Database\Seeders;

use App\Models\ShippingZone;
use Illuminate\Database\Seeder;

/**
 * Delivery groups used by the storefront checkout.
 *
 * Grouped by region rather than one row per governorate: splitting a zone later
 * is a data change, not a schema change. Fees are in EGP and `free_over` makes
 * delivery free from that goods subtotal.
 */
class ShippingZoneSeeder extends Seeder
{
  /**
   * Run the database seeds.
   */
  public function run(): void
  {
    $zones = [
      [
        'name_en' => 'Cairo & Giza',
        'name_ar' => 'القاهرة والجيزة',
        'fee' => '50.00',
        'free_over' => '1500.00',
        'sort_order' => 1,
      ],
      [
        'name_en' => 'Alexandria',
        'name_ar' => 'الإسكندرية',
        'fee' => '60.00',
        'free_over' => '1500.00',
        'sort_order' => 2,
      ],
      [
        'name_en' => 'Delta & Canal',
        'name_ar' => 'الدلتا والقناة',
        'fee' => '70.00',
        'free_over' => '2000.00',
        'sort_order' => 3,
      ],
      [
        'name_en' => 'Upper Egypt',
        'name_ar' => 'الصعيد',
        'fee' => '85.00',
        'free_over' => '2500.00',
        'sort_order' => 4,
      ],
      [
        'name_en' => 'Red Sea & Sinai',
        'name_ar' => 'البحر الأحمر وسيناء',
        'fee' => '100.00',
        'free_over' => null,
        'sort_order' => 5,
      ],
    ];

    foreach ($zones as $zone) {
      // updateOrCreate keeps the seeder idempotent and lets an admin adjust a
      // fee in the panel without the next `db:seed` overwriting it.
      ShippingZone::query()->firstOrCreate(
        ['name_en' => $zone['name_en']],
        $zone + ['is_active' => true]
      );
    }
  }
}
