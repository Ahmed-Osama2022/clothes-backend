<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A delivery rate offered at checkout.
 *
 * `fee` and `freeOver` are decimal strings (money is never a float in this
 * API). `name` follows ?lang and falls back to English, like the catalog.
 */
class ShippingZoneResource extends JsonResource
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
      'name' => $this->displayName(),
      'fee' => $this->fee,
      'freeOver' => $this->free_over,
    ];
  }
}
