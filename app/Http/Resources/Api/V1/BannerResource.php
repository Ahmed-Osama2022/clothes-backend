<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One storefront banner, already translated for the request locale.
 *
 * All copy fields are nullable except `title`. The announcement strip only uses
 * `title` + `cta`; the promo panel also fills `eyebrow`, `subtitle`, `image`
 * and `endsAt` (the countdown target); a `hero` row fills the carousel extras
 * (`accent`, `tag`, `priceLabel`, `discountLabel`, `pill`, `secondaryCta*`).
 * `placement` tells the SPA which component renders the row.
 */
class BannerResource extends JsonResource
{
  /**
   * Transform the resource into an array.
   *
   * @return array<string, mixed>
   */
  public function toArray(Request $request): array
  {
    return [
      'id' => $this->id,
      'placement' => $this->placement,
      'eyebrow' => $this->localized('eyebrow'),
      'title' => $this->localized('title'),
      // Hero-only fields: null for the announcement strip and the promo panel.
      'accent' => $this->localized('accent'),
      'subtitle' => $this->localized('subtitle'),
      'tag' => $this->localized('tag'),
      'priceLabel' => $this->localized('price_label'),
      'discountLabel' => $this->localized('discount_label'),
      'pill' => $this->localized('pill'),
      'ctaLabel' => $this->localized('cta_label'),
      'ctaUrl' => $this->cta_url,
      'secondaryCtaLabel' => $this->localized('secondary_cta_label'),
      'secondaryCtaUrl' => $this->secondary_cta_url,
      // Absolute URL: seeded rows keep their URL, uploads resolve the disk path.
      'image' => $this->image_url,
      'startsAt' => $this->starts_at?->toIso8601String(),
      'endsAt' => $this->ends_at?->toIso8601String(),
    ];
  }
}
