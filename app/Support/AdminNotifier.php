<?php

namespace App\Support;

use App\Events\AdminAlertBroadcast;
use App\Models\User;
use App\Notifications\AdminAlertNotification;
use Closure;
use Filament\Notifications\Events\DatabaseNotificationsSent;
use Illuminate\Support\Facades\Notification;

/**
 * Sends one alert to every shop admin, each in their own language.
 *
 * The factory is a closure (instead of a ready AdminAlert) because the title and
 * body are translated: they must be built *after* switching to the recipient's
 * locale, which is why the same event can produce different text per admin.
 *
 * Delivery is two broadcasts and one insert per admin, never a periodic poll:
 * - `DatabaseNotificationsSent` tells Filament's bell to re-render its badge.
 * - `AdminAlertBroadcast` carries the translated payload for the desktop toast.
 */
final class AdminNotifier
{
  /**
   * @param  Closure(): AdminAlert  $buildAlert
   * @return int  Number of admins notified.
   */
  public function sendToAdmins(Closure $buildAlert): int
  {
    $admins = User::query()->admins()->get();
    $original = app()->getLocale();

    try {
      foreach ($admins as $admin) {
        app()->setLocale($admin->panelLocale());

        // Built inside the loop: the text follows the recipient's language, so
        // the same event can produce English for one admin and Arabic for another.
        $alert = $buildAlert();

        // sendNow: the listeners are queued already, so handing the message to
        // the notification sender directly keeps one queue job per event.
        Notification::sendNow($admin, new AdminAlertNotification($alert));

        // Filament's own signal — the bell's JS listens to
        // `.database-notifications.sent` on the user's private channel and
        // calls $refresh() instead of polling every N seconds.
        DatabaseNotificationsSent::dispatch($admin);

        // Our payload event — the topbar toast script listens to `.admin-alert`
        // and needs the title/body, which Filament's signal does not carry.
        AdminAlertBroadcast::dispatch($admin, $alert->toArray());
      }
    } finally {
      // Queue workers are long-lived: never leak a recipient's locale.
      app()->setLocale($original);
    }

    return $admins->count();
  }
}
