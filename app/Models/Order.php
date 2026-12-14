<?php

namespace App\Models;

use App\Observers\OrderObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Status changes are announced to the customer from the observer (see
 * OrderObserver), so every write path — panel actions, bulk action, API —
 * shares one trigger.
 */
#[ObservedBy([OrderObserver::class])]
class Order extends Model
{
  /** @use HasFactory<\Database\Factories\OrderFactory> */
  use HasFactory;
  use SoftDeletes;

  /**
   * The full lifecycle, mirroring the `status` enum in the migration so the
   * form request, resource and docs share one source of truth.
   */
  public const STATUSES = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

  /**
   * The attributes that are mass assignable.
   *
   * @var array<int, string>
   */
  protected $fillable = [
    'number',
    'user_id',
    'status',
    'subtotal',
    'shipping_amount',
    'discount_amount',
    'shipping_label_en',
    'shipping_label_ar',
    'shipping_zone_id',
    'total_amount',
  ];

  /**
   * Get the attributes that should be cast.
   *
   * @return array<string, string>
   */
  protected function casts(): array
  {
    return [
      'subtotal' => 'decimal:2',
      'shipping_amount' => 'decimal:2',
      'discount_amount' => 'decimal:2',
      'total_amount' => 'decimal:2',
    ];
  }

  /**
   * Give every order a stable human reference once it has an id.
   *
   * `id` is unique, so `ORD-<year>-000123` cannot collide. Timestamps are
   * switched off so backdated seed rows keep their `updated_at`, and the write
   * is quiet so no observers fire for a derived value.
   */
  protected static function booted(): void
  {
    static::created(function (self $order): void {
      if (filled($order->number)) {
        return;
      }

      $year = $order->created_at?->format('Y') ?? now()->format('Y');

      $order->timestamps = false;
      $order->forceFill([
        'number' => 'ORD-' . $year . '-' . str_pad((string) $order->id, 6, '0', STR_PAD_LEFT),
      ])->saveQuietly();
      $order->timestamps = true;
    });
  }

  /**
   * The customer who placed the order.
   *
   * Nullable: deleting an account keeps the order history and clears the
   * reference (`ON DELETE SET NULL`).
   */
  public function user(): BelongsTo
  {
    return $this->belongsTo(User::class);
  }

  /**
   * The delivery rate chosen at checkout. Kept for reporting only — the amount
   * and label on the order are the historical record.
   */
  public function shippingZone(): BelongsTo
  {
    return $this->belongsTo(ShippingZone::class);
  }

  /**
   * The line items that make up this order, in the order they were added.
   */
  public function items(): HasMany
  {
    return $this->hasMany(OrderItem::class)->orderBy('id');
  }
}
