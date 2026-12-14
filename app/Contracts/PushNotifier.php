<?php

namespace App\Contracts;

use App\Models\User;
use App\Support\AdminAlert;

/**
 * Web-push seam (not wired to a provider yet).
 *
 * The shop only ships database notifications + the browser Notification API so
 * far. When real push lands (service worker + VAPID, or FCM), implement this
 * contract and swap the binding in AppServiceProvider; listeners keep sending
 * the same AdminAlert, so no domain code changes.
 */
interface PushNotifier
{
  /**
   * Deliver one alert to one admin's push subscription.
   */
  public function send(User $user, AdminAlert $alert): void;
}
