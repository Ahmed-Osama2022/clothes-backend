<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A delivery rate group, editable by admins from the panel.
 *
 * The fee is a policy: orders copy the amount (and the localized label) they
 * were charged at checkout, so editing or deleting a zone never changes an
 * existing order.
 */
class ShippingZone extends Model
{
  /** @use HasFactory<\Database\Factories\ShippingZoneFactory> */
  use HasFactory;

  /**
   * The attributes that are mass assignable.
   *
   * @var array<int, string>
   */
  protected $fillable = [
    'name_en',
    'name_ar',
    'fee',
    'free_over',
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
      'fee' => 'decimal:2',
      'free_over' => 'decimal:2',
      'is_active' => 'boolean',
      'sort_order' => 'integer',
    ];
  }

  /**
   * Zones the storefront may pick at checkout.
   */
  public function scopeActive(Builder $query): Builder
  {
    return $query->where('is_active', true);
  }

  /**
   * Name in the active panel/API language, falling back to English.
   */
  public function displayName(): string
  {
    return app()->getLocale() === 'ar' && filled($this->name_ar)
      ? (string) $this->name_ar
      : (string) $this->name_en;
  }

  /**
   * What this zone charges for a goods-only subtotal.
   *
   * Returns a decimal string (the API never emits floats for money). The
   * threshold is inclusive: subtotal >= free_over ships free.
   */
  public function feeFor(float $subtotal): string
  {
    if ($this->free_over !== null && $subtotal >= (float) $this->free_over) {
      return '0.00';
    }

    return (string) $this->fee;
  }

  /**
   * Orders that chose this zone (informational; orders keep a label snapshot).
   */
  public function orders(): HasMany
  {
    return $this->hasMany(Order::class);
  }
}
