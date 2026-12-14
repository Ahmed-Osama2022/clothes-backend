# Admin Notifications — event-driven bell + desktop alerts

This document explains the admin notification system that was added on
2026-12-14: what it does, how the pieces fit together, and the actual code of
every file that was created (plus the exact changes to existing files).

Scope of this feature: **admin users only**. Customers do not receive anything
yet. Two events produce an alert:

1. a customer places an order (`POST /api/v1/orders`),
2. someone registers a storefront account (`POST /api/v1/auth/register`).

The alert reaches the admin in two ways:

- **Filament database notifications** — the bell in the topbar, with an unread
  badge and a modal listing the alerts.
- **Browser (desktop) notifications** — a native OS notification raised by the
  panel while it is open, using the browser `Notification` API.

A third channel, **web push**, is deliberately not implemented; the code
contains a seam for it (§8.2) so it can be added without touching events,
listeners or controllers.

---

## 1. Architecture at a glance

```
                        ┌──────────────────────────────┐
 POST /api/v1/orders ──►│ OrderPlaced(order)           │
                        └──────────────┬───────────────┘
                                       │ queued listener
                        ┌──────────────▼───────────────┐
 POST /api/v1/auth/register ──────────►│ NotifyAdminsOfNewOrder
                        └──────────────┬───────────────┘
                                       │ AdminNotifier::sendToAdmins(fn)
                        ┌──────────────▼───────────────┐
                        │ AdminAlert (DTO)             │  one payload, all channels
                        └──────────────┬───────────────┘
                                       │
                        ┌──────────────▼───────────────┐
                        │ AdminAlertNotification       │  via(): ['database']
                        └──────┬────────────────┬──────┘
                               │                │
              ┌────────────────▼───┐      ┌─────▼──────────────────────────────┐
              │ notifications table│      │ future: PushChannel / toWebPush()  │
              └────────┬───────────┘      └────────────────────────────────────┘
                       │
        ┌──────────────┴───────────────┐
        │                              │
┌───────▼─────────────┐      ┌─────────▼──────────────────────────┐
│ Filament bell       │      │ GET /admin/notifications/feed      │
│ (polls every 15 s)  │      │ (JSON, unread, scoped to caller)   │
└─────────────────────┘      └─────────┬──────────────────────────┘
                                       │ fetch every 15 s
                             ┌─────────▼──────────────────────────┐
                             │ browser-alerts-script.blade.php    │
                             │ new Notification(title, { body })  │
                             └────────────────────────────────────┘
```

### Responsibilities

| Layer | Class / file | Job |
| --- | --- | --- |
| Domain event | `App\Events\OrderPlaced` | "a customer checked out" |
| Domain event | `App\Events\CustomerRegistered` | "a customer signed up" |
| Listener | `App\Listeners\NotifyAdminsOfNewOrder` | turn the event into alerts |
| Listener | `App\Listeners\NotifyAdminsOfNewCustomer` | turn the event into alerts |
| Fan-out | `App\Support\AdminNotifier` | one alert per admin, in their language |
| Payload | `App\Support\AdminAlert` | channel-agnostic content of one alert |
| Delivery | `App\Notifications\AdminAlertNotification` | writes the `notifications` row |
| Panel | `AdminPanelProvider` | bell, polling, feed route, render hooks |
| Feed | `AdminNotificationsFeedController` | JSON for the browser script |
| Browser | Blade partials | permission button + polling script |
| Push seam | `App\Contracts\PushNotifier` + `NullPushNotifier` | placeholder for web push |

### Why events

The checkout/registration controllers only announce *what happened*. They know
nothing about the panel, the bell, the feed or any future channel. Adding a
channel (push, Slack, mail) is a listener change, never a controller change —
and other features (analytics, customer e-mails) can subscribe to the same two
events without duplicating logic.

---

## 2. Runtime flows

### 2.1 A customer places an order

1. `OrderController::store()` validates, opens `DB::transaction(...)`, decrements
   stock with a guarded `UPDATE`, writes the order and its line snapshots.
2. If anything inside the transaction fails (sold out, inactive zone), it throws
   and the transaction rolls back — **no event is dispatched**.
3. After the transaction returns and the relations are loaded, the controller
   calls `OrderPlaced::dispatch($order)`.
4. The queued listener `NotifyAdminsOfNewOrder` runs in the queue worker,
   loads `items` + `user`, and calls `AdminNotifier::sendToAdmins()`.
5. `AdminNotifier` iterates every admin (`User::admins()`), switches the app
   locale to that admin's `panelLocale()`, builds `AdminAlert::forOrder($order)`
   and sends `AdminAlertNotification` via `Notification::sendNow()`.
6. Each admin gets **one row** in `notifications`, containing the Filament
   message plus `type`, `url` and `meta`.
7. The bell picks it up on its next poll (15 s) and the browser script raises a
   native notification on its next poll (15 s).

### 2.2 Someone registers

Identical, minus the transaction: `AuthController::register()` creates the user,
attaches the `customer` role, then dispatches `CustomerRegistered`.

Because the event is dispatched from the API controller (not from a model
observer), staff accounts created inside the panel never notify admins.

### 2.3 The browser toast

1. The admin clicks the desktop icon in the topbar (visible only while the
   browser has not been asked yet) → `Notification.requestPermission()`.
2. The script polls `/admin/notifications/feed` every 15 s.
3. The **first** poll after a page load only records the ids it sees
   (`sessionStorage: …:primed`) so opening the panel does not replay history.
4. On later polls, every unseen id produces `new Notification(title, { body, tag })`.
   `tag` is the notification id, so the OS replaces rather than stacks duplicates.
5. Clicking the toast focuses the panel and navigates to the alert's `url`.

---

## 3. Data model

### 3.1 `notifications` (Laravel standard)

| Column | Type | Notes |
| --- | --- | --- |
| `id` | uuid, primary | one row per admin per alert |
| `type` | string | `App\Notifications\AdminAlertNotification` |
| `notifiable_type` / `notifiable_id` | morph | always `App\Models\User` here |
| `data` | text (JSON) | the Filament message + our extra keys |
| `read_at` | timestamp, nullable | read state is **per admin** |
| `created_at`, `updated_at` | timestamps | ordering for the feed |

### 3.2 `users.locale`

Nullable `string(5)`. Written by the topbar language circle, read by
`SetPanelLocale` and by `User::panelLocale()`. This is what makes it possible to
render a queued notification in the *recipient's* language — a queue worker has
no session.

### 3.3 What a stored row looks like

```json
{
  "actions": [
    {
      "name": "view",
      "label": "View",
      "url": "http://api.clothes.test/admin/orders/12",
      "shouldMarkAsRead": true,
      "color": "primary",
      "size": "sm"
    }
  ],
  "body": "George Schinner placed an order for L.E 573.46 (2 items).",
  "color": null,
  "duration": "persistent",
  "format": "filament",
  "icon": "heroicon-o-shopping-bag",
  "iconColor": null,
  "status": "success",
  "title": "New order ORD-2026-000012",
  "type": "order",
  "url": "http://api.clothes.test/admin/orders/12",
  "meta": { "orderId": 12, "orderNumber": "ORD-2026-000012", "items": 2, "total": "573.46" }
}
```

Filament ignores `type`, `url` and `meta`; they exist for the browser feed and
for future channels. `duration: persistent` is what makes a database
notification stay in the bell instead of fading like a toast.

---

## 4. Files created

### 4.1 `app/Events/OrderPlaced.php`

A minimal value object around the committed order.

```php
<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A customer completed checkout.
 *
 * Dispatched by the API controller *after* the checkout transaction commits, so
 * a rolled-back order never notifies anyone. Listeners (see app/Listeners) turn
 * it into admin notifications; nothing in the checkout path knows about the
 * panel, the bell or the browser feed.
 */
class OrderPlaced
{
  use Dispatchable;

  public function __construct(
    public readonly Order $order,
  ) {}
}
```

Notes:

- `Dispatchable` provides `OrderPlaced::dispatch($order)`.
- The event is **not** marked `ShouldDispatchAfterCommit` on purpose. That
  interface defers the dispatch to the next commit, and `RefreshDatabase` wraps
  every test in an outer transaction that is never committed — the listeners
  would silently never run in tests. Dispatching from the controller after
  `DB::transaction()` returns gives the same guarantee (nothing is notified
  about a rolled-back order) and keeps tests honest.

### 4.2 `app/Events/CustomerRegistered.php`

Same shape, wrapping the new user.

```php
<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Someone registered a storefront account.
 *
 * Only the public API registration dispatches this; users created inside the
 * panel (staff accounts) do not, which is why admins are not notified about
 * accounts they created themselves.
 */
class CustomerRegistered
{
  use Dispatchable;

  public function __construct(
    public readonly User $user,
  ) {}
}
```

### 4.3 `app/Support/AdminAlert.php`

The heart of the design: **one payload, many channels**. Every channel renders
from this object.

```php
<?php

namespace App\Support;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\Money;
use App\Models\Order;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * One admin-facing alert, independent of the channel that delivers it.
 *
 * Every listener builds one of these, and each channel renders from it:
 * the database bell (`toFilament()`), the browser feed (`toArray()`) and, when
 * web push ships, `toWebPush()`. Keeping the payload in one object means a new
 * channel never touches the events, the listeners or the controllers.
 */
final class AdminAlert
{
  /**
   * Machine name of the alert, so clients can group/filter it.
   */
  public const TYPE_ORDER = 'order';
  public const TYPE_CUSTOMER = 'customer';

  /**
   * Filament notification status, which also drives the icon colour.
   */
  public const STATUS_SUCCESS = 'success';
  public const STATUS_INFO = 'info';

  /**
   * @param  array<string, mixed>  $meta  Raw values for clients that want to
   *                                      deep-link or filter without parsing
   *                                      the human-readable body.
   */
  public function __construct(
    public readonly string $type,
    public readonly string $title,
    public readonly string $body,
    public readonly string $status = self::STATUS_INFO,
    public readonly ?string $url = null,
    public readonly ?string $icon = null,
    public readonly array $meta = [],
  ) {}

  /**
   * "New order ORD-…" alert for the admins' bell.
   *
   * Prices are formatted through Money so the amount follows the recipient's
   * language (the listener sets the locale before building the alert).
   */
  public static function forOrder(Order $order): self
  {
    $items = (int) $order->items->sum('quantity');
    $customer = $order->user;

    return new self(
      type: self::TYPE_ORDER,
      title: __('admin.notifications.new_order_title', ['number' => $order->number]),
      body: __('admin.notifications.new_order_body', [
        'customer' => $customer?->name ?? __('admin.notifications.deleted_customer'),
        'total' => Money::format($order->total_amount) ?? '-',
        'items' => $items,
      ]),
      status: self::STATUS_SUCCESS,
      url: OrderResource::getUrl('view', ['record' => $order]),
      icon: 'heroicon-o-shopping-bag',
      meta: [
        'orderId' => $order->getKey(),
        'orderNumber' => $order->number,
        'customerId' => $customer?->getKey(),
        'total' => (string) $order->total_amount,
        'items' => $items,
      ],
    );
  }

  /**
   * "New customer" alert, sent when someone signs up through the storefront.
   */
  public static function forCustomer(User $user): self
  {
    return new self(
      type: self::TYPE_CUSTOMER,
      title: __('admin.notifications.new_customer_title'),
      body: __('admin.notifications.new_customer_body', [
        'name' => $user->name,
        'email' => $user->email,
      ]),
      status: self::STATUS_INFO,
      url: UserResource::getUrl('view', ['record' => $user]),
      icon: 'heroicon-o-user-plus',
      meta: [
        'userId' => $user->getKey(),
        'email' => $user->email,
      ],
    );
  }

  /**
   * The Filament (bell) representation of this alert.
   *
   * The action both links to the record and marks the row as read, which is
   * the documented way to give a database notification a click target.
   */
  public function toFilament(): FilamentNotification
  {
    $notification = FilamentNotification::make()
      ->title($this->title)
      ->body($this->body)
      ->status($this->status)
      ->icon($this->icon)
      ->persistent();

    if ($this->url) {
      $notification->actions([
        Action::make('view')
          ->label(__('admin.notifications.view'))
          ->url($this->url)
          ->markAsRead(),
      ]);
    }

    return $notification;
  }

  /**
   * The shape the browser-notification feed and future channels read.
   *
   * @return array<string, mixed>
   */
  public function toArray(): array
  {
    return [
      'type' => $this->type,
      'title' => $this->title,
      'body' => $this->body,
      'status' => $this->status,
      'url' => $this->url,
      'icon' => $this->icon,
      'meta' => $this->meta,
    ];
  }
}
```

Why this shape:

- **Immutability** (`readonly`) — an alert is a fact, not a mutable message.
- **Type** — lets the browser script and future clients group/filter without
  regexing the title.
- **Status** — Filament maps it to the icon colour (`success`, `info`, …).
- **URL** — a single deep link used by the bell action *and* the toast click.
- **Meta** — machine-readable extras (order id, total) for later features
  (badge counters, push payloads, analytics) that should not parse `body`.
- `forOrder()`/`forCustomer()` keep translation and URL building in one place;
  listeners stay two lines long.

### 4.4 `app/Support/AdminNotifier.php`

Fan-out with the locale dance.

```php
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
```

Key details:

- The closure factory (not a pre-built `AdminAlert`) is the whole point: the
  text is translated per recipient, so it must be built **inside** the loop after
  `setLocale()`.
- `finally` restores the worker's locale; queue workers reuse the same PHP
  process across jobs, so a leaked locale would silently translate the next job.
- `Notification::sendNow()` is intentional: the listener is already queued, so
  sending now keeps one queue job per event instead of one per admin. (Filament's
  own `DatabaseNotification` implements `ShouldQueue`, which would double-queue.)

### 4.5 `app/Notifications/AdminAlertNotification.php`

The one place that knows about channels.

```php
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
```

Why `toDatabase()` returns Filament's message rather than a plain array:
Filament's bell calls `Notification::fromArray()` on the stored JSON, so the row
must contain `format: "filament"`, `actions`, `icon`, `status`, etc. Using
`getDatabaseMessage()` guarantees that shape instead of hand-rolling it.

### 4.6 `app/Listeners/NotifyAdminsOfNewOrder.php`

```php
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
```

Registered automatically: `bootstrap/app.php` calls `->withEvents()`, so Laravel
discovers listeners in `app/Listeners` by type-hinting the event in `handle()`.
No `Event::listen()` anywhere.

### 4.7 `app/Listeners/NotifyAdminsOfNewCustomer.php`

```php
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
```

### 4.8 `app/Contracts/PushNotifier.php`

The web-push seam. Nothing calls it yet; it exists so the delivery layer already
has a stable shape.

```php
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
```

### 4.9 `app/Support/Push/NullPushNotifier.php`

```php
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
```

### 4.10 `app/Http/Controllers/Admin/AdminNotificationsFeedController.php`

The JSON the browser script polls.

```php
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
```

Response example:

```json
{
  "data": [
    {
      "id": "9c5f1a76-...",
      "type": "order",
      "title": "New order ORD-2026-000012",
      "body": "George Schinner placed an order for L.E 573.46 (2 items).",
      "status": "success",
      "url": "http://api.clothes.test/admin/orders/12",
      "icon": "heroicon-o-shopping-bag",
      "meta": { "orderId": 12, "orderNumber": "ORD-2026-000012", "items": 2 },
      "createdAt": "2026-12-14T22:41:37+00:00"
    }
  ],
  "unreadCount": 1
}
```

### 4.11 `resources/views/filament/notifications/browser-alerts-script.blade.php`

The polling + native toast script, rendered once per panel page at
`PanelsRenderHook::BODY_END`.

```blade
{{--
  Browser (desktop) notifications for admins.

  Rendered at PanelsRenderHook::BODY_END. It polls the panel's own feed endpoint
  and raises a native Notification for rows that arrived after the page loaded,
  so a new order or sign-up reaches the admin even when the panel tab is in the
  background. Filament's bell remains the place to read history.

  The polling half is booted once (window flag) because the panel is an SPA and
  scripts re-run on navigation; the button half is re-bound every time because
  navigation replaces the topbar DOM.
--}}
@auth
  <script>
    (() => {
      const feedUrl = @json(route('filament.admin.notifications.feed'));
      const seenKey = @json('clothes-admin-alert-seen:' . auth()->id());
      const primedKey = seenKey + ':primed';
      const pollMs = 15000;

      const supportsNotifications = 'Notification' in window && window.isSecureContext;

      // --- Permission button -------------------------------------------------
      // Re-bound on every navigation; it disappears once a choice is stored.
      const button = document.querySelector('[data-clothes-alert-permission]');

      if (button && supportsNotifications) {
        button.hidden = Notification.permission !== 'default';

        button.addEventListener('click', async () => {
          const permission = await Notification.requestPermission();

          if (permission === 'granted') {
            new Notification(@json(__('admin.notifications.desktop_enabled_title')), {
              body: @json(__('admin.notifications.desktop_enabled_body')),
            });
          }

          button.hidden = true;
        });
      }

      // --- Feed polling ------------------------------------------------------
      if (window.__clothesAdminAlertsBooted) {
        return;
      }

      window.__clothesAdminAlertsBooted = true;

      // Ids already shown (or present before this page load), capped so
      // localStorage never grows without bound.
      const seen = new Set(JSON.parse(localStorage.getItem(seenKey) || '[]'));

      const remember = (ids) => {
        ids.forEach((id) => seen.add(id));

        const trimmed = [...seen].slice(-100);
        seen.clear();
        trimmed.forEach((id) => seen.add(id));
        localStorage.setItem(seenKey, JSON.stringify(trimmed));
      };

      const toast = (item) => {
        if (!supportsNotifications || Notification.permission !== 'granted') {
          return;
        }

        // The OS replaces a notification carrying the same tag, so repeated
        // polls never stack duplicates.
        const native = new Notification(item.title, {
          body: item.body,
          tag: item.id,
        });

        native.onclick = () => {
          window.focus();

          if (item.url) {
            window.location.assign(item.url);
          }

          native.close();
        };
      };

      const poll = async () => {
        try {
          const response = await fetch(feedUrl, {
            headers: {
              Accept: 'application/json',
              'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
          });

          if (!response.ok) {
            return;
          }

          const payload = await response.json();
          const items = payload.data || [];

          // The first poll only seeds the seen list, so loading the panel does
          // not replay every unread alert as a popup.
          if (sessionStorage.getItem(primedKey) === '1') {
            // Newest first from the API; toast oldest first so they stack in
            // the order events happened.
            items
              .filter((item) => !seen.has(item.id))
              .reverse()
              .forEach(toast);
          }

          remember(items.map((item) => item.id));
          sessionStorage.setItem(primedKey, '1');
        } catch (error) {
          // Offline or a slow request: the next tick retries.
        }
      };

      poll();
      setInterval(poll, pollMs);

      // Coming back to the tab should not wait for the next tick.
      document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
          poll();
        }
      });
    })();
  </script>
@endauth
```

Design notes:

- **Secure context required.** `window.isSecureContext` gates everything: Chrome
  refuses the Notification API on plain `http://` origins other than `localhost`.
- **SPA-safe.** The panel uses `->spa()`; scripts re-run after navigation, hence
  the `window.__clothesAdminAlertsBooted` guard for the interval and the
  rebinding of the button on every run (the topbar DOM is replaced).
- **No history replay.** `sessionStorage` remembers that the current tab has
  primed once, so a reload seeds instead of popping every unread row.
- **Per-user storage.** The localStorage key includes the admin id, so switching
  accounts does not inherit another admin's seen list.
- **Bounded memory.** The seen list is trimmed to the last 100 ids.

### 4.12 `resources/views/filament/topbar/browser-alerts-button.blade.php`

The permission trigger, rendered at `PanelsRenderHook::USER_MENU_BEFORE` (right
beside the language circle and the avatar).

```blade
{{--
  "Enable desktop alerts" button for the topbar.

  Rendered at PanelsRenderHook::USER_MENU_BEFORE, right beside the notification
  bell and the language circle. Browsers only show the permission prompt after a
  user gesture, so this is a button rather than an automatic prompt; the script
  in browser-alerts-script.blade.php hides it as soon as a choice is made (and
  keeps it hidden when the browser cannot do notifications at all).
--}}
<button
  type="button"
  data-clothes-alert-permission
  class="clothes-alert-permission"
  title="{{ __('admin.notifications.enable_desktop') }}"
  aria-label="{{ __('admin.notifications.enable_desktop') }}"
  hidden
>
  {{-- Inline SVG: the panel disables Blade icon components (DisableBladeIconComponents).
       A desktop icon, deliberately not a second bell: the bell beside it is the inbox. --}}
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 0 1-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0 1 15 18.257V17.25m6-12V15a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 15V5.25m18 0A2.25 2.25 0 0 0 18.75 3H5.25A2.25 2.25 0 0 0 3 5.25m18 0V12a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 12V5.25" />
  </svg>
</button>

<style>
  .clothes-alert-permission {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: 9999px;
    border: 1px solid rgb(203 213 225);
    background: transparent;
    color: rgb(51 65 85);
    cursor: pointer;
    transition: background-color 150ms ease, border-color 150ms ease;
  }

  .clothes-alert-permission[hidden] {
    display: none;
  }

  .clothes-alert-permission:hover {
    background-color: rgb(241 245 249);
    border-color: rgb(148 163 184);
  }

  .clothes-alert-permission:focus-visible {
    outline: 2px solid rgb(147 51 234);
    outline-offset: 2px;
  }

  .clothes-alert-permission svg {
    width: 1rem;
    height: 1rem;
  }

  .dark .clothes-alert-permission {
    border-color: rgba(255, 255, 255, 0.25);
    color: rgb(226 232 240);
  }
</style>
```

Notes:

- The `hidden` attribute is the initial state; the script reveals the button only
  when `Notification.permission === 'default'` and the context is secure.
- Inline CSS instead of Tailwind utilities: the panel ships Filament's compiled
  CSS, and the project has no custom theme build, so utility classes written here
  would not exist.
- Visual language matches the language circle (2rem round, same border/hover/focus).

### 4.13 `database/migrations/2026_12_14_120000_create_notifications_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  /**
   * Laravel's notifications table (same schema as `php artisan
   * make:notifications-table`), which is what Filament's bell reads.
   *
   * `notifiable` is a morph pair because notifications can target any model;
   * in this shop it is always a User. The payload is stored as JSON in `data`
   * and the id is a UUID so one admin's rows never collide with another's.
   */
  public function up(): void
  {
    Schema::create('notifications', function (Blueprint $table) {
      $table->uuid('id')->primary();
      $table->string('type');
      $table->morphs('notifiable');
      $table->text('data');
      $table->timestamp('read_at')->nullable();
      $table->timestamps();
    });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::dropIfExists('notifications');
  }
};
```

### 4.14 `database/migrations/2026_12_14_120100_add_locale_to_users_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  /**
   * The admin's own panel language.
   *
   * The panel used to keep the choice only in the session, which meant a queue
   * worker (writing admin notifications) had no way to know which language an
   * admin reads. Persisting it per user lets notifications be rendered in the
   * recipient's language and keeps the choice across devices.
   */
  public function up(): void
  {
    Schema::table('users', function (Blueprint $table) {
      $table->string('locale', 5)->nullable()->after('email');
    });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::table('users', function (Blueprint $table) {
      $table->dropColumn('locale');
    });
  }
};
```

### 4.15 `tests/Feature/AdminNotificationsTest.php`

Ten tests pin the whole chain. They run with `QUEUE_CONNECTION=sync`, so the
queued listeners execute inline and the assertions look at real `notifications`
rows.

```php
<?php

namespace Tests\Feature;

use App\Contracts\PushNotifier;
use App\Events\CustomerRegistered;
use App\Events\OrderPlaced;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\ShippingZone;
use App\Models\User;
use App\Notifications\AdminAlertNotification;
use App\Support\AdminAlert;
use App\Support\Push\NullPushNotifier;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Admin notifications travel event → listener → notification → bell/feed.
 *
 * The suite runs with QUEUE_CONNECTION=sync, so the queued listeners execute
 * inline and the assertions can look at the real `notifications` rows instead
 * of a faked bus.
 */
class AdminNotificationsTest extends TestCase
{
  use RefreshDatabase;

  private function admin(array $attributes = []): User { /* factory + admin role */ }

  private function customer(): User { /* factory + customer role */ }

  private function registerPayload(array $attributes = []): array { /* name/email/password + confirmation */ }

  public function test_registering_a_customer_notifies_every_admin_but_not_the_customer(): void
  {
    // one row per admin, none for the customer, payload contains name/email/url
  }

  public function test_placing_an_order_notifies_every_admin(): void
  {
    // payload contains the order number, total (89.98), "(2 items)" and the URL
  }

  public function test_a_failed_checkout_does_not_notify_admins(): void
  {
    // sold-out variant → 409 → zero notifications
  }

  public function test_the_domain_events_are_dispatched_decoupled_from_the_notification_code(): void
  {
    // Event::fake() → assertDispatched(OrderPlaced::class, CustomerRegistered::class)
  }

  public function test_admin_notifications_are_written_in_the_admins_own_language(): void
  {
    // admin locale=ar + English registration → Arabic title
  }

  public function test_the_feed_returns_only_the_signed_in_admins_unread_notifications(): void
  {
    // read rows and other admins' rows are excluded; unreadCount is exact
  }

  public function test_the_feed_is_only_reachable_by_admins(): void
  {
    // guest → 401 (JSON), customer → 403
  }

  public function test_the_panel_renders_the_bell_and_the_browser_notification_assets(): void
  {
    // hasDatabaseNotifications() + button marker + feed URL + storage key in HTML
  }

  public function test_switching_the_panel_language_is_saved_on_the_admin(): void
  {
    // POST /admin/language/ar → users.locale = ar
  }

  public function test_the_push_seam_resolves_to_the_placeholder_driver(): void
  {
    // app(PushNotifier::class) instanceof NullPushNotifier
  }
}
```

(The helper bodies are abbreviated here; the file itself contains the full
assertions. Run it with `php artisan test --filter=AdminNotificationsTest`.)

---

## 5. Changes to existing files

### 5.1 `app/Http/Controllers/Api/V1/AuthController.php`

Announces the sign-up after the role is attached:

```php
    // firstOrCreate: reuse the seeded role row instead of duplicating it when
    // the shop database is already set up.
    $role = Role::firstOrCreate(['name' => 'customer']);
    $user->roles()->syncWithoutDetaching([$role->id]);

    // Announce the sign-up; the panel's listener turns it into an admin
    // notification. Dispatched here (not on the model) so staff accounts
    // created inside the panel never trigger it.
    CustomerRegistered::dispatch($user);
```

### 5.2 `app/Http/Controllers/Api/V1/OrderController.php`

Announces the order **after** the transaction, never inside it:

```php
    $order->load(self::RELATIONS)->loadCount('items');

    // Only after the transaction returned: a 409 (stock/zone) rolls back and
    // must never notify admins about an order that does not exist.
    OrderPlaced::dispatch($order);

    return (new OrderResource($order))->response()->setStatusCode(201);
```

### 5.3 `app/Providers/Filament/AdminPanelProvider.php`

```php
      // Desktop notifications: the button asks for the browser permission (a
      // gesture is required), the script at BODY_END polls the feed and raises
      // native notifications for new alerts. The bell itself is Filament's.
      ->renderHook(
        PanelsRenderHook::USER_MENU_BEFORE,
        fn () => view('filament.topbar.browser-alerts-button'),
      )
      ->renderHook(
        PanelsRenderHook::BODY_END,
        fn () => view('filament.notifications.browser-alerts-script'),
      )
      // Database notifications power the topbar bell; polling keeps the badge
      // current without websockets.
      ->databaseNotifications()
      ->databaseNotificationsPollingInterval('15s')
      ->authenticatedRoutes(function (): void {
        Route::post('/language/{locale}', SwitchPanelLocaleController::class)
          ->name('language');

        // The browser-notification script reads this; scoped to the signed-in
        // admin and unpublished outside the panel.
        Route::get('/notifications/feed', AdminNotificationsFeedController::class)
          ->name('notifications.feed');
      })
```

Resulting topbar order: global search → bell (Filament) → language circle →
desktop icon → avatar.

### 5.4 `app/Providers/AppServiceProvider.php`

```php
    public function register(): void
    {
        // Web push is not configured yet: the no-op driver keeps the contract
        // resolvable (and testable) until a real provider is swapped in here.
        $this->app->bind(PushNotifier::class, NullPushNotifier::class);
    }
```

### 5.5 `app/Models/User.php`

Three additions: `locale` in `$fillable`, the `admins()` scope and
`panelLocale()`.

```php
  /**
   * Scope every shop admin (the recipients of panel notifications).
   *
   * @param  \Illuminate\Database\Eloquent\Builder<User>  $query
   * @return \Illuminate\Database\Eloquent\Builder<User>
   */
  public function scopeAdmins(Builder $query): Builder
  {
    return $query->whereHas('roles', fn (Builder $roles): Builder => $roles->where('name', 'admin'));
  }

  /**
   * The language this user reads in the panel.
   *
   * Stored in `users.locale` (written when the topbar language circle is used)
   * so queued admin notifications can be rendered in the recipient's language,
   * where no session is available. Unknown/stale values fall back to APP_LOCALE.
   */
  public function panelLocale(): string
  {
    return is_string($this->locale) && in_array($this->locale, SetLocale::SUPPORTED, true)
      ? $this->locale
      : (string) config('app.locale');
  }
```

`panelLocale()` reuses `SetLocale::SUPPORTED` instead of hard-coding `['en','ar']`,
so a third language only needs adding in one place.

### 5.6 `app/Http/Middleware/SetPanelLocale.php`

The fallback chain became session → saved preference → app default:

```php
    // Session first (the current visit), then the admin's saved preference so a
    // new session/device keeps their language, then the app default.
    $locale = $request->session()->get(self::SESSION_KEY);

    if (blank($locale) && ($user = $request->user())) {
      $locale = $user->locale;
    }

    $locale ??= config('app.locale');
```

### 5.7 `app/Http/Controllers/Admin/SwitchPanelLocaleController.php`

The language circle now also persists the choice for queued work:

```php
    $request->session()->put(SetPanelLocale::SESSION_KEY, $locale);

    // Persist the choice on the user too: queued admin notifications are written
    // in the recipient's language, where the session is not available.
    $request->user()?->forceFill(['locale' => $locale])->save();
```

### 5.8 `bootstrap/app.php`

Event discovery is opt-in in Laravel 11:

```php
  ->withRouting(
    web: __DIR__ . '/../routes/web.php',
    api: __DIR__ . '/../routes/api.php',
    commands: __DIR__ . '/../routes/console.php',
    health: '/up',
  )
  // Discover listeners in app/Listeners (order placed, customer registered):
  // Laravel 11 only scans that directory when event discovery is enabled.
  ->withEvents()
```

### 5.9 `lang/en/admin.php` and `lang/ar/admin.php`

```php
  'notifications' => [
    'new_order_title' => 'New order :number',
    'new_order_body' => ':customer placed an order for :total (:items items).',
    'new_customer_title' => 'New customer',
    'new_customer_body' => ':name just created an account (:email).',
    'deleted_customer' => 'Deleted customer',
    'view' => 'View',
    'enable_desktop' => 'Enable desktop notifications',
    'desktop_enabled_title' => 'Desktop notifications are on',
    'desktop_enabled_body' => 'New orders and sign-ups will pop up here while the panel is open.',
  ],
```

```php
  'notifications' => [
    'new_order_title' => 'طلب جديد :number',
    'new_order_body' => 'قام :customer بطلب بقيمة :total (:items عنصر).',
    'new_customer_title' => 'عميل جديد',
    'new_customer_body' => 'أنشأ :name حسابًا جديدًا (:email).',
    'deleted_customer' => 'عميل محذوف',
    'view' => 'عرض',
    'enable_desktop' => 'تفعيل إشعارات سطح المكتب',
    'desktop_enabled_title' => 'إشعارات سطح المكتب مفعّلة',
    'desktop_enabled_body' => 'ستظهر الطلبات والتسجيلات الجديدة هنا أثناء فتح لوحة التحكم.',
  ],
```

`deleted_customer` covers orders whose customer account was removed (orders keep
`user_id = null` since the history-safe migration).

---

## 6. Operations

### 6.1 Queue worker

Both listeners are queued (`QUEUE_CONNECTION=database`), so **nothing appears
until a worker runs**:

```bash
php artisan queue:work
```

Without it, events fire and jobs land in the `jobs` table, but no
`notifications` row is written. In tests `QUEUE_CONNECTION=sync` runs them
inline.

### 6.2 Polling intervals

| What | Interval | Where |
| --- | --- | --- |
| Filament bell badge/modal | 15 s | `databaseNotificationsPollingInterval('15s')` |
| Browser feed | 15 s | `pollMs` in the Blade script |

Both are polling, not websockets. When Echo/Reverb is configured later,
`sendToDatabase($admin, isEventDispatched: true)` makes the bell fetch
immediately.

### 6.3 Browser permission

- The desktop icon appears while `Notification.permission === 'default'`.
- After Allow/Block it disappears; to change the choice the admin uses the
  browser's site settings (correct behaviour, no nagging).
- Requires a **secure context**: `https://…` or `http://localhost`. On a plain
  `http://custom-domain` the button never appears because the API is unavailable.

### 6.4 Read state

- Each admin has their own rows, so read state is personal.
- The bell's **Mark all as read** and the per-row **View** action (which calls
  `markAsRead()`) both work.
- The feed only returns unread rows, so a read alert never produces another
  toast.

---

## 7. Adding a new alert type

1. Add a factory on `AdminAlert`, e.g. `forLowStock(ProductVariant $variant)`,
   with a new `TYPE_*` constant, title/body translations, a URL and meta.
2. Create an event (`app/Events/…`) or reuse an existing one.
3. Create a listener in `app/Listeners` with `handle(YourEvent $event)` and
   `$this->notifier->sendToAdmins(fn () => AdminAlert::forLowStock(...))`.
4. Add the translations to both `lang/*/admin.php`.
5. Dispatch the event from the place where the fact happens (controller, job,
   scheduled command), after any transaction commits.

No change is needed in the notification class, the feed, the script, the panel
provider or the migrations.

---

## 8. Web push roadmap (not implemented)

The seam exists; the work is:

1. **Subscribe** — a service worker (`public/sw.js`) registered from the panel,
   `pushManager.subscribe({ applicationServerKey })`; POST the subscription to a
   new authenticated panel route.
2. **Store** — `push_subscriptions` table (endpoint, public key, auth token,
   user id); one user may have several browsers.
3. **Send** — install `minishlink/web-push`, implement `PushNotifier`, bind it in
   `AppServiceProvider` instead of `NullPushNotifier`, and call it from
   `AdminNotifier` (or route through the notification's `via()` with a custom
   channel).
4. **Payload** — add `toWebPush()` to `AdminAlertNotification`, mapping the same
   `AdminAlert` fields (`title`, `body`, `url`, `icon`).
5. **Keys** — VAPID keys in `.env` (`VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`,
   `VAPID_SUBJECT`); this requires touching `.env.example` (ask first).

Push is the only channel that works when the panel tab is closed; the current
browser notifications only fire while a panel page is open.

---

## 9. Design decisions and trade-offs

| Decision | Why | Cost |
| --- | --- | --- |
| Domain events dispatched from controllers | rollbacks never notify; panel-created users are silent | a new creation path must remember to dispatch |
| Queued listeners + `sendNow()` | fast checkout, one job per event | requires a queue worker |
| Notification per admin (not a broadcast row) | read state is personal, Filament-compatible | N inserts per event (N = admins) |
| Filament message stored via `getDatabaseMessage()` | bell rows are clickable and correctly formatted | payload is Filament-shaped; other clients read `toArray()` |
| `users.locale` column | queued workers have no session | one column, written on language switch |
| Polling instead of websockets | no Reverb/Pusher infrastructure | up to 15 s latency |
| Browser notifications only while open | that is what the Notification API allows without a service worker | push is the follow-up |
| No push implementation yet | not needed now, but shape is ready | dead code (`NullPushNotifier`) until then |

---

## 10. File map

```
app/
  Contracts/
    PushNotifier.php                          ← web-push seam
  Events/
    CustomerRegistered.php                    ← sign-up event
    OrderPlaced.php                           ← checkout event
  Listeners/
    NotifyAdminsOfNewCustomer.php             ← event → alerts
    NotifyAdminsOfNewOrder.php                ← event → alerts
  Notifications/
    AdminAlertNotification.php                ← database channel
  Support/
    AdminAlert.php                            ← channel-agnostic payload
    AdminNotifier.php                         ← per-admin fan-out + locale
    Push/
      NullPushNotifier.php                    ← placeholder driver
  Http/Controllers/Admin/
    AdminNotificationsFeedController.php      ← JSON for the browser script
database/migrations/
  2026_12_14_120000_create_notifications_table.php
  2026_12_14_120100_add_locale_to_users_table.php
resources/views/filament/
  notifications/browser-alerts-script.blade.php   ← polling + native toasts
  topbar/browser-alerts-button.blade.php          ← permission trigger
tests/Feature/
  AdminNotificationsTest.php                  ← 10 tests
```

Modified: `AuthController`, `OrderController`, `AdminPanelProvider`,
`AppServiceProvider`, `User`, `SetPanelLocale`, `SwitchPanelLocaleController`,
`bootstrap/app.php`, `lang/{en,ar}/admin.php`.

Current status: **116 tests passing (593 assertions)**; both migrations applied;
a queue worker is required for live delivery.
