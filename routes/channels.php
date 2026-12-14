<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Private channels the admin panel subscribes to. Authorization runs through
| `/broadcasting/auth` (web middleware, session-based), so the callback below
| receives the currently signed-in panel user.
|
*/

// One private channel per user, matching Filament's default naming
// (`App.Models.User.{id}`, see DatabaseNotifications::getBroadcastChannel()).
// The bell listens to `.database-notifications.sent` here, and the desktop
// toast script listens to `.admin-alert`.
Broadcast::channel('App.Models.User.{id}', function (User $user, string|int $id): bool {
  // Channel parameters arrive as strings; compare as integers.
  return $user->getKey() === (int) $id;
});
