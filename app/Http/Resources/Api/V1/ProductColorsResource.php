<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Colors of one product, each with the photos stored on the variants that carry
 * that color.
 *
 * Returned only by GET /products/{slug}/colors: the product endpoints answer
 * with the product's own gallery plus its variants, and a client asks for this
 * payload only when it needs the photos grouped per color.
 *
 * Photos live on the variant row, so a color's photos are repeated across its
 * sizes; they are de-duplicated by URL here, giving one gallery per color.
 */
class ProductColorsResource extends JsonResource
{
  /**
   * Transform the resource into an array (a list, so `data` is an array).
   *
   * @return array<int, array<string, mixed>>
   */
  public function toArray(Request $request): array
  {
    $locale = $this->resolveLocale($request);

    return $this->variants
      ->groupBy(fn(ProductVariant $variant) => $variant->color_en)
      ->map(function ($variants, string $colorEn) use ($locale) {
        /** @var ProductVariant $first */
        $first = $variants->first();

        // Only what the controller eager-loaded: never lazy load per variant.
        $images = $variants
          ->flatMap(fn(ProductVariant $variant) => $variant->relationLoaded('images') ? $variant->images : collect())
          ->unique('image_url')
          ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
          ->values();

        $sizes = $variants->map(fn(ProductVariant $variant) => [
          'variantId' => $variant->id,
          'size' => $variant->size,
          'sku' => $variant->sku,
          'price' => $variant->price,
          'quantity' => $variant->quantity,
          'isActive' => (bool) $variant->is_active,
        ])->values();

        return [
          // Stable identifier for the swatch; "default" covers size-only variants.
          'key' => Str::slug($colorEn) ?: 'default',
          'name' => ($first->{'color_' . $locale} ?: $first->color_en) ?: null,
          'colorHex' => $first->color_hex,
          // True when at least one size of this color can be bought.
          'inStock' => $variants->contains(
            fn(ProductVariant $variant) => $variant->is_active && $variant->quantity > 0
          ),
          'images' => ImageResource::collection($images),
          'sizes' => $sizes,
        ];
      })
      ->values()
      ->all();
  }

  /**
   * Pick the requested locale when supported, otherwise the app default.
   */
  private function resolveLocale(Request $request): string
  {
    $locale = $request->query('lang', app()->getLocale());

    return in_array($locale, ['en', 'ar'], true) ? $locale : config('app.locale', 'en');
  }
}
