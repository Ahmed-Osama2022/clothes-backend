<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * JSON feed behind the topbar's browser (desktop) notifications.
 *
 * Filament's bell already polls its own endpoint, but that markup is not easy to
 * inspect from a script, so this endpoint exposes the same rows in a stable
 * shape: the browser script only needs ids, text and a target URL.
 *
 * Registered inside the panel's authenticated routes, so the caller is always a
 * signed-in admin and the query is scoped to their own notifications.
 */
class AdminNotificationsFeedController extends Controller
{
  /**
   * Cap the payload: the script only needs what just arrived.
   */
  private const LIMIT = 15;

  /**
   * Newest unread notifications of the current admin.
   */
  public function __invoke(Request $request): JsonResponse
  {
    $user = $request->user();

    // Only unread rows: the bell is where an admin reviews history, while a
    // desktop toast that repeats read items would be noise.
    $notifications = $user->unreadNotifications()
      ->latest()
      ->limit(self::LIMIT)
      ->get()
      ->map(fn (DatabaseNotification $notification): array => [
        'id' => $notification->getKey(),
        // Written by AdminAlertNotification::toDatabase().
        'type' => $notification->data['type'] ?? 'alert',
        'title' => $notification->data['title'] ?? '',
        'body' => $notification->data['body'] ?? '',
        'status' => $notification->data['status'] ?? null,
        'url' => $notification->data['url'] ?? null,
        'icon' => $notification->data['icon'] ?? null,
        'meta' => $notification->data['meta'] ?? [],
        'createdAt' => $notification->created_at?->toIso8601String(),
      ]);

    return response()->json([
      'data' => $notifications,
      'unreadCount' => $user->unreadNotifications()->count(),
    ]);
  }
}
