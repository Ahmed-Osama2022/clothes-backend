<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A customer completed checkout.
 *
 * Dispatched by the API controller *after* the checkout transaction commits, so
 * a rolled-back order never notifies anyone. Listeners (see app/Listeners) turn
 * it into admin notifications; nothing in the checkout path knows about the
 * panel, the bell or the websocket channel.
 */
class OrderPlaced
{
  use Dispatchable;

  public function __construct(
    public readonly Order $order,
  ) {}
}
