<?php

namespace App\Notifications;

use App\Support\AdminAlert;
use Illuminate\Notifications\Notification;

/**
 * Delivers an AdminAlert to one admin.
 *
 * `via()` is the single place that grows when a channel is added: today the
 * database (Filament bell + browser feed); later `PushChannel` alongside it,
 * served by `toWebPush()`. The class deliberately does not implement
 * `ShouldQueue`: the listeners are already queued, so sending now inside the
 * worker keeps this to one job per event instead of one per recipient.
 */
class AdminAlertNotification extends Notification
{
  public function __construct(
    public readonly AdminAlert $alert,
  ) {}

  /**
   * Delivery channels for this notification.
   *
   * @return array<int, string>
   */
  public function via(object $notifiable): array
  {
    return ['database'];
  }

  /**
   * Stored payload: Filament's own message array plus the feed-only keys the
   * bell ignores (type/url/meta) so the browser script can deep-link.
   *
   * @return array<string, mixed>
   */
  public function toDatabase(object $notifiable): array
  {
    return [
      ...$this->alert->toFilament()->getDatabaseMessage(),
      'type' => $this->alert->type,
      'url' => $this->alert->url,
      'meta' => $this->alert->meta,
    ];
  }

  /**
   * Generic array form (used by tests and by any future non-Filament client).
   *
   * @return array<string, mixed>
   */
  public function toArray(object $notifiable): array
  {
    return $this->alert->toArray();
  }
}
