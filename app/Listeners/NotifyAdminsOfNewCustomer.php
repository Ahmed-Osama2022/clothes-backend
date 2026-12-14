<?php

namespace App\Listeners;

use App\Events\CustomerRegistered;
use App\Support\AdminAlert;
use App\Support\AdminNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells every admin that someone signed up on the storefront.
 */
class NotifyAdminsOfNewCustomer implements ShouldQueue
{
  use InteractsWithQueue;

  public function __construct(
    private readonly AdminNotifier $notifier,
  ) {}

  public function handle(CustomerRegistered $event): void
  {
    $user = $event->user;

    $this->notifier->sendToAdmins(fn (): AdminAlert => AdminAlert::forCustomer($user));
  }
}
