<?php

namespace App\Support\Push;

use App\Contracts\PushNotifier;
use App\Models\User;
use App\Support\AdminAlert;
use Illuminate\Support\Facades\Log;

/**
 * Placeholder push driver: keeps the seam testable until web push is enabled.
 *
 * It intentionally does not touch the network — it only records that an alert
 * would have been pushed, which makes "push is not configured" obvious in the
 * logs instead of silently dropping messages.
 */
class NullPushNotifier implements PushNotifier
{
  public function send(User $user, AdminAlert $alert): void
  {
    Log::debug('push.skipped', [
      'user_id' => $user->getKey(),
      'type' => $alert->type,
    ]);
  }
}
