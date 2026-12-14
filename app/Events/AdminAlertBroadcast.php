<?php

namespace App\Events;

use App\Models\User;
use App\Support\AdminAlert;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Pushes one admin alert over the websocket so the panel can raise a desktop
 * toast without asking the server again.
 *
 * Filament has its own `DatabaseNotificationsSent` event, but it is only a
 * signal ("something arrived, re-render the bell") with no payload. The toast
 * needs the already-translated title/body, so this event carries the exact
 * array a channel-agnostic client expects (`AdminAlert::toArray()`).
 *
 * Implements `ShouldBroadcast` (i.e. queued) instead of `ShouldBroadcastNow`:
 * the notification row is already written when this is dispatched, and if the
 * websocket server is down the *broadcast* job fails and retries — the listener
 * job is untouched, so admins never get duplicate bell entries.
 */
class AdminAlertBroadcast implements ShouldBroadcast
{
  use Dispatchable;
  use InteractsWithSockets;
  use SerializesModels;

  /**
   * @param  array<string, mixed>  $payload  AdminAlert::toArray() result.
   */
  public function __construct(
    public readonly User $user,
    public readonly array $payload,
  ) {}

  /**
   * The admin's own private channel (same naming Filament uses for the bell).
   *
   * @return array<int, PrivateChannel>
   */
  public function broadcastOn(): array
  {
    $channel = method_exists($this->user, 'receivesBroadcastNotificationsOn')
      ? $this->user->receivesBroadcastNotificationsOn()
      : str_replace('\\', '.', $this->user::class) . '.' . $this->user->getKey();

    return [new PrivateChannel($channel)];
  }

  /**
   * Event name the browser listens for (leading dot in Echo = custom name).
   */
  public function broadcastAs(): string
  {
    return 'admin-alert';
  }

  /**
   * The toast content, straight from the AdminAlert DTO.
   *
   * @return array<string, mixed>
   */
  public function broadcastWith(): array
  {
    return $this->payload;
  }
}
