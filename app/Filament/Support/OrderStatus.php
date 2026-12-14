<?php

namespace App\Filament\Support;

use App\Models\Order;
use Filament\Support\Icons\Heroicon;

/**
 * How a fulfilment status LOOKS in the panel.
 *
 * The list badge, the view-page badge, the quick-change menus (list rows and the
 * order page header) and the edit form's "current status" badge all read this
 * class, so the same status can never be amber in one place and blue in another.
 * The values themselves still come from `Order::STATUSES` — this class only
 * decides label, colour and icon.
 */
final class OrderStatus
{
  /**
   * Translated label of a status code.
   */
  public static function label(string $status): string
  {
    return __('admin.statuses.' . $status);
  }

  /**
   * Badge colour: delivered = green, cancelled = red, everything in flight moves
   * from amber (pending) through blue (processing) to the shop purple (shipped).
   */
  public static function color(string $status): string
  {
    return match ($status) {
      'pending' => 'warning',
      'processing' => 'info',
      'shipped' => 'primary',
      'delivered' => 'success',
      'cancelled' => 'danger',
      default => 'gray',
    };
  }

  /**
   * Icon used by the quick-change menus.
   */
  public static function icon(string $status): Heroicon
  {
    return match ($status) {
      'pending' => Heroicon::OutlinedClock,
      'processing' => Heroicon::OutlinedArrowPath,
      'shipped' => Heroicon::OutlinedTruck,
      'delivered' => Heroicon::OutlinedCheckCircle,
      'cancelled' => Heroicon::OutlinedXCircle,
      default => Heroicon::OutlinedArrowPath,
    };
  }

  /**
   * Status choices for selects/filters, keyed by the value stored in the enum
   * column and labelled in the active panel language.
   *
   * @return array<string, string>
   */
  public static function options(): array
  {
    $options = [];

    foreach (Order::STATUSES as $status) {
      $options[$status] = self::label($status);
    }

    return $options;
  }
}
