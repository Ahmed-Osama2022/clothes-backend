<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Image extends Model
{
  /** @use HasFactory<\Database\Factories\ImageFactory> */
  use HasFactory;

  /**
   * The attributes that are mass assignable.
   *
   * @var array<int, string>
   */
  protected $fillable = [
    'image_url',
    'sort_order',
  ];

  /**
   * The owning record this image is attached to (Category, Product, …).
   * Resolved polymorphically through the `imageable_type`/`imageable_id` pair.
   */
  public function imageable(): MorphTo
  {
    return $this->morphTo();
  }

  /**
   * Normalize `image_url` on read.
   *
   * Seeded photos are absolute URLs; photos uploaded in the admin panel are
   * stored as paths on the public disk. Both come out as a browsable URL, so
   * the API and the panel never have to care which shape the row holds.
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
