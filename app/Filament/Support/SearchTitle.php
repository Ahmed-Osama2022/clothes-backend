<?php

namespace App\Filament\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Resolves the heading shown for a record in the top-bar search results.
 *
 * The panel is bilingual but a result row holds a single string, so pick the
 * column for the active locale and fall back the same way the storefront does
 * ({field}_{locale} → {field}_en → the neutral column, e.g. `name`). Without
 * this, an Arabic panel would show English-only page/category titles.
 */
class SearchTitle
{
  /**
   * Return the localized value of `{field}_{locale}` for the given record.
   *
   * @param  string  $field  Base column name without the locale suffix (`title`, `color`).
   * @param  string|null  $fallback  Optional neutral column used when both translations are empty.
   */
  public static function localized(Model $record, string $field, ?string $fallback = null): string
  {
    $locale = app()->getLocale();

    // Ordered by preference; the current locale may already be English, in
    // which case the second candidate is simply checked twice.
    $candidates = array_filter([
      "{$field}_{$locale}",
      "{$field}_en",
      $fallback,
    ]);

    foreach (array_unique($candidates) as $attribute) {
      $value = $record->getAttribute($attribute);

      if (filled($value)) {
        return (string) $value;
      }
    }

    return '';
  }
}
