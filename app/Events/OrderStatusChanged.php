<?php

namespace App\Events;

use App\Models\Order;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A customer's order moved to a new status (the only back-office change a
 * shopper actually cares about).
 *
 * Pushed over the customer's own private channel, the same one they use for
 * account alerts, so the storefront needs a single websocket subscription. The
 * payload is deliberately small: the status *code* plus enough context to show
 * "Order ORD-2026-000012 is now shipped" and to update the cached list without
 * refetching. The label is translated in the client (vue-i18n), because the
 * customer's browser knows their current language while this job only knows
 * `users.locale`.
 *
 * Implemented as `ShouldBroadcast` (queued): if Reverb is down the *broadcast*
 * job retries on its own and the status update itself is never re-applied.
 */
class OrderStatusChanged implements ShouldBroadcast
{
  use Dispatchable;
  use InteractsWithSockets;
  use SerializesModels;

  public function __construct(
    public readonly Order $order,
    public readonly string $previousStatus,
  ) {}

  /**
   * The customer's private channel. Orders without a customer (deleted
   * account) never reach this event — the observer skips them — but returning
   * a channel for a null owner would still be a bug, so the type is non-null.
   *
   * @return array<int, PrivateChannel>
   */
  public function broadcastOn(): array
  {
    /** @var User $customer */
    $customer = $this->order->user;

    return [new PrivateChannel($customer->notificationChannelName())];
  }

  /**
   * Event name the storefront listens for (dot in Echo = custom name).
   */
  public function broadcastAs(): string
  {
    return 'order-status-changed';
  }

  /**
   * @return array<string, mixed>
   */
  public function broadcastWith(): array
  {
    return [
      'orderId' => $this->order->getKey(),
      'number' => $this->order->number,
      'status' => $this->order->status,
      'previousStatus' => $this->previousStatus,
      // ISO-8601 so the client can show "updated 2 min ago" without guessing
      // the server timezone.
      'updatedAt' => $this->order->updated_at?->toIso8601String(),
    ];
  }
}
