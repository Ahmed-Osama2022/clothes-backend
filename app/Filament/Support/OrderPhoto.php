<?php

namespace App\Filament\Support;

use App\Models\OrderItem;
use Filament\Infolists\Components\ImageEntry;
use Filament\Tables\Columns\ImageColumn;

/**
 * The photo snapshotted on an order line, as a small 4:5 thumbnail.
 *
 * Both the order page (view infolist) and the items table behind the edit page
 * render the same picture at the same size, so an order looks identical wherever
 * staff open it. Size and ratio follow the storefront receipt (4:5 portrait,
 * 40×50 here) instead of pulling the full-size photo.
 *
 * Fallbacks are deliberate: a line can have no photo (the product had none at
 * checkout) or point at a file that was deleted from `/storage`. Both render the
 * same neutral tile — never a broken image.
 */
final class OrderPhoto
{
  /** Rendered width in px (intrinsic, so the cell never jumps). */
  public const WIDTH = 40;

  /** Rendered height in px. */
  public const HEIGHT = 50;

  /**
   * Table column for the items relation manager (shared by the view and edit
   * pages, since that table is what lists the lines on both).
   */
  public static function column(): ImageColumn
  {
    return ImageColumn::make('image_url')
      ->label(__('admin.fields.photo'))
      ->getStateUsing(fn (OrderItem $record): ?string => $record->image_url)
      ->imageWidth(self::WIDTH)
      ->imageHeight(self::HEIGHT)
      ->defaultImageUrl(self::placeholder())
      ->extraImgAttributes([
        'class' => 'rounded-md object-cover ring-1 ring-gray-950/10 dark:ring-white/20',
        'loading' => 'lazy',
        'decoding' => 'async',
      ]);
  }

  /**
   * Infolist entry for the read-only order page.
   */
  public static function entry(): ImageEntry
  {
    return ImageEntry::make('image_url')
      ->label(__('admin.fields.photo'))
      ->getStateUsing(fn (OrderItem $record): ?string => $record->image_url)
      ->imageWidth(self::WIDTH)
      ->imageHeight(self::HEIGHT)
      ->defaultImageUrl(self::placeholder())
      ->extraImgAttributes([
        'class' => 'rounded-md object-cover ring-1 ring-gray-950/10 dark:ring-white/20',
        'loading' => 'lazy',
        'decoding' => 'async',
      ]);
  }

  /**
   * Neutral tile for "no photo / photo gone", mirroring the storefront's
   * placeholder so a missing line photo reads the same in both apps.
   */
  private static function placeholder(): string
  {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="200">'
      . '<rect width="160" height="200" fill="#f3e8ff"/>'
      . '<circle cx="80" cy="100" r="18" fill="#e9d5ff"/>'
      . '</svg>';

    return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
  }
}
