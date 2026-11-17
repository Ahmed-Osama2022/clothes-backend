<?php

namespace Tests\Feature;

use App\Filament\Support\Money;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prices are in Egyptian pounds and labelled per panel language: "L.E" for
 * English, "جنية مصري" for Arabic. Everything (forms, tables, infolists,
 * dashboard, search) renders through Money, so these tests pin that helper and
 * one real page per locale.
 */
class AdminCurrencyTest extends TestCase
{
  use RefreshDatabase;

  public function test_the_currency_label_follows_the_panel_language(): void
  {
    app()->setLocale('en');
    $this->assertSame('L.E', Money::symbol());
    $this->assertSame('L.E 1,234.50', Money::format('1234.5'));
    $this->assertSame('L.E 0.00', Money::format(0));

    app()->setLocale('ar');
    $this->assertSame('جنية مصري', Money::symbol());
    $this->assertSame('جنية مصري 1,234.50', Money::format('1234.5'));
  }

  public function test_a_missing_amount_formats_to_null_so_placeholders_apply(): void
  {
    $this->assertNull(Money::format(null));
    $this->assertNull(Money::format(''));
  }

  public function test_the_products_table_shows_the_currency_in_both_languages(): void
  {
    $admin = User::factory()->create();
    $admin->roles()->attach(Role::create(['name' => 'admin']));

    Product::factory()->create(['price' => '24.99']);

    // APP_LOCALE=en in phpunit.xml, so the panel starts in English.
    $this->actingAs($admin)
      ->get('/admin/products')
      ->assertOk()
      ->assertSee('L.E 24.99');

    $this->withSession(['panel_locale' => 'ar'])
      ->get('/admin/products')
      ->assertOk()
      ->assertSee('جنية مصري 24.99');
  }
}
