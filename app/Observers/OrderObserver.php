<?php

namespace App\Observers;

use App\Events\OrderStatusChanged;
use App\Models\Order;

/**
 * Announces status changes to the customer who owns the order.
 *
 * Every write path goes through a model save — the admin row actions, the bulk
 * action (after being switched from a mass UPDATE), the Filament edit page and
 * the API's admin `PUT /orders/{order}` — so an observer is the one place that
 * cannot be forgotten. Checkout only *creates* orders, so a new order never
 * fires this.
 */
class OrderObserver
{
  /**
   * Runs after the row is persisted: `wasChanged()` tells us whether the status
   * column took part in this save, and `getOriginal()` still holds the value
   * from before it (Laravel syncs the original after the `updated` event).
   */
  public function updated(Order $order): void
  {
    if (! $order->wasChanged('status')) {
      return;
    }

    // Orders keep their history when a customer account is deleted (`user_id`
    // becomes null); there is nobody to push to in that case.
    if ($order->user_id === null) {
      return;
    }

    OrderStatusChanged::dispatch(
      $order->loadMissing('user'),
      (string) $order->getOriginal('status'),
    );
  }
}
