<?php

namespace App\Filament\Support;

/**
 * Currency formatting for the admin panel.
 *
 * The shop prices in Egyptian pounds, but the label is localized like the rest
 * of the panel: "L.E" for English admins and "جنية مصري" for Arabic ones. All
 * money output goes through here so forms, tables, infolists, the dashboard and
 * search results never drift apart again.
 */
class Money
{
  /**
   * Currency label for the active panel language.
   *
   * Comes from lang/{en,ar}/admin.php so it follows the session locale selected
   * in the user menu (default: APP_LOCALE from .env).
   */
  public static function symbol(): string
  {
    return (string) __('admin.currency');
  }

  /**
   * Format an amount as "<symbol> 1,234.50".
   *
   * Returns null for a missing amount so table/infolist placeholders can show
   * their own dash instead of a bare currency label.
   */
  public static function format(float|int|string|null $amount): ?string
  {
    if (blank($amount)) {
      return null;
    }

    // Fixed two decimals with thousands separators: money columns are compared
    // at a glance, so consistent width matters more than locale digit shaping.
    return self::symbol() . ' ' . number_format((float) $amount, 2, '.', ',');
  }
}
