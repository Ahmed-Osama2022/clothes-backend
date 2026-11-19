<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ShippingZoneResource;
use App\Models\ShippingZone;

/**
 * Delivery options for the checkout screen.
 *
 * Public: the storefront must know the fee and the free-shipping threshold
 * before the customer signs in. Inactive zones are omitted, and the client
 * sends only the chosen id — never an amount.
 */
class ShippingZoneController extends Controller
{
  /**
   * List the active delivery zones in display order.
   */
  public function index()
  {
    $zones = ShippingZone::query()
      ->active()
      ->orderBy('sort_order')
      ->orderBy('id')
      ->get();

    return ShippingZoneResource::collection($zones);
  }
}
