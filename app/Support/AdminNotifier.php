<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\AdminAlertNotification;
use Closure;
use Illuminate\Support\Facades\Notification;

/**
 * Sends one alert to every shop admin, each in their own language.
 *
 * The factory is a closure (instead of a ready AdminAlert) because the title and
 * body are translated: they must be built *after* switching to the recipient's
 * locale, which is why the same event can produce different text per admin.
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

        // sendNow: the listeners are queued already, so handing the message to
        // the notification sender directly keeps one queue job per event.
        Notification::sendNow($admin, new AdminAlertNotification($buildAlert()));
      }
    } finally {
      // Queue workers are long-lived: never leak a recipient's locale.
      app()->setLocale($original);
    }

    return $admins->count();
  }
}
