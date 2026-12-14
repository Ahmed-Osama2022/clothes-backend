<?php

namespace App\Listeners;

use App\Events\OrderPlaced;
use App\Support\AdminAlert;
use App\Support\AdminNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells every admin that a customer placed an order.
 *
 * Queued (jobs table by default) so checkout responds without waiting for the
 * notification inserts. In tests the sync driver runs it inline.
 */
class NotifyAdminsOfNewOrder implements ShouldQueue
{
  use InteractsWithQueue;

  public function __construct(
    private readonly AdminNotifier $notifier,
  ) {}

  public function handle(OrderPlaced $event): void
  {
    // Items are needed for the "N items" line; the customer for the name.
    $order = $event->order->loadMissing(['items', 'user']);

    $this->notifier->sendToAdmins(fn (): AdminAlert => AdminAlert::forOrder($order));
  }
}
