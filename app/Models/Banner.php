<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A marketing banner rendered by the storefront.
 *
 * One table covers every slot (`placement`): the slim announcement strip and the
 * promo panel with a countdown. Content is bilingual; the API returns the row in
 * the requested `?lang=`, so the SPA never has to merge translations.
 *
 * The model is the source of truth for scheduling: `scopeActive()` also checks
 * `starts_at` / `ends_at`, so an expired campaign disappears from the API even
 * if an admin forgot to untick `is_active`.
 */
class Banner extends Model
{
  /** @use HasFactory<\Database\Factories\BannerFactory> */
  use HasFactory;

  /**
   * Slots the storefront knows how to render. New placements only need a
   * frontend component and an admin option — no migration.
   *
   * `hero` is the home-page slider: it expects the hero-only columns (accent,
   * tag, price_label, discount_label, pill, secondary CTA), while the other
   * slots leave them null. A hero placement may have several rows — one per
   * slide — returned in `sort_order`.
   */
  public const PLACEMENTS = ['announcement', 'promo', 'hero'];

  /**
   * The attributes that are mass assignable.
   *
   * @var array<int, string>
   */
  protected $fillable = [
    'placement',
    'eyebrow_en',
    'eyebrow_ar',
    'title_en',
    'title_ar',
    'accent_en',
    'accent_ar',
    'subtitle_en',
    'subtitle_ar',
    'tag_en',
    'tag_ar',
    'price_label_en',
    'price_label_ar',
    'discount_label_en',
    'discount_label_ar',
    'pill_en',
    'pill_ar',
    'cta_label_en',
    'cta_label_ar',
    'cta_url',
    'secondary_cta_label_en',
    'secondary_cta_label_ar',
    'secondary_cta_url',
    'image_url',
    'starts_at',
    'ends_at',
    'is_active',
    'sort_order',
  ];

  /**
   * Get the attributes that should be cast.
   *
   * @return array<string, string>
   */
  protected function casts(): array
  {
    return [
      'starts_at' => 'datetime',
      'ends_at' => 'datetime',
      'is_active' => 'boolean',
      'sort_order' => 'integer',
    ];
  }

  /**
   * Banners the storefront may show right now.
   *
   * Both schedule edges are inclusive: a campaign is live from `starts_at`
   * through `ends_at`, and a null on either side means "no limit".
   */
  public function scopeActive(Builder $query): Builder
  {
    $now = now();

    return $query
      ->where('is_active', true)
      ->where(fn (Builder $query) => $query
        ->whereNull('starts_at')
        ->orWhere('starts_at', '<=', $now))
      ->where(fn (Builder $query) => $query
        ->whereNull('ends_at')
        ->orWhere('ends_at', '>=', $now));
  }

  /**
   * Restrict the query to one slot (announcement, promo, …).
   */
  public function scopePlacement(Builder $query, string $placement): Builder
  {
    return $query->where('placement', $placement);
  }

  /**
   * Read a localized column with the same `_en` fallback used by the catalog.
   *
   * `$field` is the base name (`title`, `cta_label`), not the suffixed column.
   */
  public function localized(string $field): ?string
  {
    $locale = app()->getLocale();
    $value = $this->getAttribute("{$field}_{$locale}");

    if (filled($value)) {
      return (string) $value;
    }

    $fallback = $this->getAttribute("{$field}_en");

    return filled($fallback) ? (string) $fallback : null;
  }

  /**
   * Heading in the active locale (used by the panel tables/search).
   */
  public function displayTitle(): string
  {
    return (string) $this->localized('title');
  }

  /**
   * Normalize `image_url` on read, exactly like App\Models\Image.
   *
   * Seeded banners may store an absolute URL; admin uploads store a path on the
   * public disk. Both come out as a browsable URL for the API.
   */
  protected function imageUrl(): Attribute
  {
    return Attribute::make(
      get: function (?string $value): ?string {
        if (blank($value)) {
          return $value;
        }

        return Str::startsWith($value, ['http://', 'https://', '//'])
          ? $value
          : Storage::disk('public')->url($value);
      },
    );
  }
}
