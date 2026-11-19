<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shapes an order for the API.
 *
 * `totalAmount` is the server-computed sum of the line snapshots — it is never
 * read from the request. Every order belongs to a customer, so `customer` is
 * present whenever the relation is loaded. `customer` and `items` are only
 * emitted when the controller has eager-loaded them (list endpoints stay light).
 */
class OrderResource extends JsonResource
{
  /**
   * Transform the resource into an array.
   *
   * @return array<string, mixed>
   */
  public function toArray(Request $request): array
  {
    $locale = $this->resolveLocale($request);

    return [
      'id' => $this->id,
      'number' => $this->number,
      'status' => $this->status,
      // Money is emitted as decimal strings, never floats.
      'subtotal' => $this->subtotal,
      'shippingAmount' => $this->shipping_amount,
      // Localized label copied from the zone at checkout, so it survives the
      // zone being renamed or deleted.
      'shippingLabel' => $locale === 'ar'
        ? ($this->shipping_label_ar ?: $this->shipping_label_en)
        : ($this->shipping_label_en ?: $this->shipping_label_ar),
      'discountAmount' => $this->discount_amount,
      'totalAmount' => $this->total_amount,
      'itemsCount' => $this->whenCounted('items'),
      'customer' => $this->whenLoaded('user', fn ($user) => $user ? [
        'id' => $user->id,
        'name' => $user->name,
        'email' => $user->email,
      ] : null),
      'items' => OrderItemResource::collection($this->whenLoaded('items')),
      'createdAt' => $this->created_at?->toIso8601String(),
      'updatedAt' => $this->updated_at?->toIso8601String(),
    ];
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
