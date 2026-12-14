<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OrderItem extends Model
{
  /** @use HasFactory<\Database\Factories\OrderItemFactory> */
  use HasFactory;

  /**
   * The attributes that are mass assignable.
   *
   * @var array<int, string>
   */
  protected $fillable = [
    'order_id',
    'product_id',
    'product_name',
    'variant_label',
    'sku',
    'image_url',
    'product_variant_id',
    'quantity',
    'unit_price',
    'line_total',
  ];

  /**
   * Snapshot of the product's primary photo at checkout.
   *
   * Stored in the same two shapes the gallery holds — an absolute URL for
   * seeded photos, a path on the `public` disk for admin uploads — and
   * normalized to a browsable URL on read (same rule as Image::imageUrl), so
   * the receipt keeps its picture after the product is deleted, renamed or its
   * gallery is reordered.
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

  /**
   * Get the attributes that should be cast.
   *
   * @return array<string, string>
   */
  protected function casts(): array
  {
    return [
      'quantity' => 'integer',
      'unit_price' => 'decimal:2',
      'line_total' => 'decimal:2',
    ];
  }

  /**
   * The order this line belongs to.
   */
  public function order(): BelongsTo
  {
    return $this->belongsTo(Order::class);
  }

  /**
   * The product purchased on this line (kept for quick filtering/history).
   */
  public function product(): BelongsTo
  {
    return $this->belongsTo(Product::class);
  }

  /**
   * The exact size/color variant that was bought.
   */
  public function variant(): BelongsTo
  {
    return $this->belongsTo(ProductVariant::class, 'product_variant_id');
  }
}
