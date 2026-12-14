# Admin Notifications — event-driven bell + desktop alerts

This document explains the admin notification system that was added on
2026-12-14: what it does, how the pieces fit together, and the actual code of
every file that was created (plus the exact changes to existing files).

Scope of this feature: **admin users only**. Customers do not receive anything
yet. Two events produce an alert:

1. a customer places an order (`POST /api/v1/orders`),
2. someone registers a storefront account (`POST /api/v1/auth/register`).

The alert reaches the admin in two ways, both over a **websocket** (Laravel
Reverb) — nothing is polled:

- **Filament database notifications** — the bell in the topbar, with an unread
  badge and a modal listing the alerts.
- **Browser (desktop) notifications** — a native OS notification raised by the
  panel while it is open, using the browser `Notification` API.

A third channel, **web push**, is deliberately not implemented; the code
contains a seam for it (§8) so it can be added without touching events,
listeners or controllers. Web push is the only way to reach an admin whose panel
tab is closed — websockets still need an open tab.

> **Hard rule — broadcast only.** This feature has no polling anywhere: no
> `wire:poll`, no `setInterval`, no feed endpoint, no scheduler. An idle panel
> makes **zero** requests; the server pushes only when an order is placed or an
> account is registered. `AdminNotificationsTest` asserts the absence of
> `wire:poll`/`setInterval` on `/admin`, `/admin/orders`, `/admin/products` and
> `/admin/categories`, and that the bell's polling interval is `null`, so a
> timer cannot be reintroduced silently.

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
                       │ read on page render
       ┌───────────────┴────────────────┐
       │                                │
┌──────▼──────────────┐        ┌────────▼─────────────────────────────┐
│ Filament bell       │        │ Reverb (websocket)                   │
│ badge + modal       │        │  private-App.Models.User.{id}        │
└──────▲──────────────┘        └────────▲─────────────────────────────┘
       │                                │
       │  .database-notifications.sent  │  .admin-alert
       │  (DatabaseNotificationsSent)   │  (AdminAlertBroadcast)
       │                                │
       └──────────┬─────────────────────┘
                  │ both dispatched per admin inside the queued listener
       ┌──────────▼─────────────────────────────────────────────────┐
       │ browser-alerts-script.blade.php → new Notification(title)  │
       └────────────────────────────────────────────────────────────┘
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
| Push (WS) | `App\Events\AdminAlertBroadcast` | translated payload for the toast |
| Push (WS) | `App\Events\OrderStatusChanged` | "your order moved" push to the customer |
| Trigger | `App\Observers\OrderObserver` | raises it on any `status` change |
| Push (WS) | `Filament\Notifications\Events\DatabaseNotificationsSent` | "bell, refresh" signal |
| Channel ACL | `routes/channels.php` | only the owner may join their channel |
| Panel | `AdminPanelProvider` | bell (no polling), render hooks, language route |
| Browser | Blade partials | permission button + websocket listener |
| Push seam | `App\Contracts\PushNotifier` + `NullPushNotifier` | placeholder for web push |

### Why events

The checkout/registration controllers only announce *what happened*. They know
nothing about the panel, the bell, the websocket or any future channel. Adding a
channel (push, Slack, mail) is a listener change, never a controller change —
and other features (analytics, customer e-mails) can subscribe to the same two
events without duplicating logic.

### Why a websocket and not polling

The read side is a delivery problem, not a trigger: the row exists the moment
the listener runs. HTTP cannot push, so the only two options are "ask again
every N seconds" or "keep a socket open". Since Reverb is MIT-licensed and
self-hosted, the panel keeps a socket open and the server pushes only when
something actually happened — zero requests when the shop is idle. The panel
therefore sends **no periodic traffic at all**: no `wire:poll`, no `setInterval`.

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
   locale to that admin's `panelLocale()` and, per admin:
   - writes **one row** in `notifications` via `Notification::sendNow()`;
   - dispatches `DatabaseNotificationsSent` → the bell re-renders its badge;
   - dispatches `AdminAlertBroadcast` → the toast gets title/body/url.
6. Both events are `ShouldBroadcast`, so they become queued `BroadcastEvent`
   jobs; the worker hands them to Reverb.
7. Reverb pushes to that admin's private channel. The bell and the toast script
   react immediately — no fetch, no timer.

### 2.2 Someone registers

Identical, minus the transaction: `AuthController::register()` creates the user,
attaches the `customer` role, then dispatches `CustomerRegistered`.

Because the event is dispatched from the API controller (not from a model
observer), staff accounts created inside the panel never notify admins.

### 2.3 The browser toast

1. The admin clicks the desktop icon in the topbar (visible only while the
   browser has not been asked yet) → `Notification.requestPermission()`.
2. The Blade script subscribes once to `private-App.Models.User.{id}` and
   listens for `.admin-alert`.
3. When the queued listener broadcasts, the handler raises
   `new Notification(title, { body, tag })`. `tag` is built from the alert type
   and record id, so a replayed broadcast replaces the toast instead of stacking.
4. Clicking the toast focuses the panel and navigates to the alert's `url`.
5. Nothing is replayed on page load: only events that arrive while the socket is
   open produce a toast. History lives in the bell.

### 2.4 A customer follows their order

The customer side is the mirror image: one private channel per account, and the
only back-office change a shopper cares about — the status.

1. The storefront signs in (Sanctum bearer token) and subscribes once to
   `private-App.Models.User.{id}`. Authorization goes to
   `POST /api/v1/broadcasting/auth` with the same `Authorization: Bearer …`
   header; the callback in `routes/channels.php` allows the owner only.
2. `src/stores/orders.js` calls `GET /api/v1/orders` once per visit. The
   controller scopes the query to the caller, so a customer receives only their
   own history (an admin calling the same URL gets every order).
3. An admin changes the status anywhere — row action, bulk action, edit page or
   `PUT /api/v1/orders/{order}` — and `OrderObserver::updated` fires.
4. `OrderStatusChanged` (queued) is pushed by Reverb as `.order-status-changed`
   with `{ orderId, number, status, previousStatus, updatedAt }`.
5. The client patches the cached row in place and toasts
   "Order ORD-… is now Shipped". No refetch, no polling, no reload — and if the
   customer is offline the push is simply missed: the next `GET /orders` shows
   the same status, because the row is the source of truth.

### 2.5 The customer turns the push into an OS notification

A toast only helps while the customer is looking at the shop, so the storefront
asks for the browser's notification permission and re-raises status pushes as
real OS notifications.

1. After every sign-in/registration (and after a reload with a stored session)
   `src/components/NotificationPrompt.vue` shows a slim bar — but only while the
   permission is still `default`, i.e. never asked, and only once per session.
   "Not now" writes a `sessionStorage` flag that logout clears, so the next login
   asks again without nagging in between. `denied` hides the bar for good (the
   browser owns that decision).
2. The permission itself is requested from the "Enable" click
   (`src/lib/notifications.js` → `Notification.requestPermission()`), because
   browsers ignore prompts that are not tied to a user gesture.
3. `orders.applyStatusChange()` (the websocket handler from §2.4) now patches the
   open order receipt as well, then calls
   `notifications.notifyOrderStatus({ orderId, number, status })`. The store
   shows a `new Notification()` with `tag: order-{id}` (repeat changes on one
   order replace each other) and `onclick` → focus the shop tab and open
   `/orders/{id}`. The in-app toast is only emitted when the tab is visible.
4. No service worker and no push subscription are involved: the tab must be
   **open** (a background tab is enough). Closed-tab delivery is the web push
   work in §8, which would also replace this client-side path.
5. Mobile Chrome refuses `new Notification()` without a service worker; the call
   is guarded and falls back to the toast, so nothing breaks.

Related backend detail used by the same screens: an order line carries the photo
snapshotted at checkout (`order_items.image_url` → `OrderItemResource.image`) —
the picture of the colour that was ordered (the variant's own gallery, falling
back to the product gallery). A receipt, and therefore the notification's target
page, still shows the right picture after the product is deleted.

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
| `created_at`, `updated_at` | timestamps | ordering in the bell |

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

Filament ignores `type`, `url` and `meta`; they exist for the websocket payload
and for future channels. `duration: persistent` is what makes a database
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
 * panel, the bell or the websocket channel.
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
 * the database bell (`toFilament()`), the websocket toast (`toArray()`) and, when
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
   * The shape the websocket payload and future channels read.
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
- The **order matters**: the row is written before either broadcast, so a client
  that reacts to the signal finds the notification already in the database.
- Two broadcasts per admin per event is deliberate: Filament's signal has no
  payload (the bell only re-queries), while the toast needs the already
  translated text. Sending one custom event to the bell would not be understood
  by Filament's component.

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
 * database (Filament bell); later `PushChannel` alongside it, served by
 * `toWebPush()`. The class deliberately does not implement `ShouldQueue`: the
 * listeners are already queued, so sending now inside the worker keeps this to
 * one job per event instead of one per recipient.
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
   * Stored payload: Filament's own message array plus the extra keys the bell
   * ignores (type/url/meta) so other clients can deep-link.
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

### 4.10 `app/Events/AdminAlertBroadcast.php`

The toast payload over the socket.

```php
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
```

Notes:

- Channel resolution mirrors Filament's `DatabaseNotifications::getBroadcastChannel()`:
  `receivesBroadcastNotificationsOn()` when the model defines it, otherwise
  `App\Models\User.{id}`. Both the bell and the toast therefore land on the
  same private channel.
- `broadcastAs()` is the event name on the wire; Echo listens with a leading dot
  (`.admin-alert`) for custom names.
- `ShouldBroadcast` rather than `ShouldBroadcastNow`: the broadcast is a queued
  `BroadcastEvent` job. If Reverb is down, only that job retries — the
  notification insert is already committed and cannot run twice.

### 4.11 `routes/channels.php`

The authorization for that private channel.

```php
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
```

Notes:

- Without this file every subscription is rejected with 403: Reverb calls
  `POST /broadcasting/auth`, which runs this callback through the `web` guard.
- Channel parameters arrive as **strings**, hence the `(int)` cast; a strict
  `===` against `$user->getKey()` (int) would always be false and the panel would
  silently fall back to "websocket connected but nothing arrives".
- Loaded by `->withBroadcasting(...)` in `bootstrap/app.php` (§5.8).

### 4.12 `resources/views/filament/notifications/browser-alerts-script.blade.php`

The websocket listener + native toast script, rendered once per panel page at
`PanelsRenderHook::BODY_END`.

```blade
@php
  // Same private channel Filament's bell uses: "App.Models.User.{id}".
  $alertUser = auth()->user();
  $alertChannel = $alertUser
    ? str_replace('\\', '.', $alertUser::class) . '.' . $alertUser->getKey()
    : null;
@endphp

{{--
  Browser (desktop) notifications for admins — event-driven, no polling.

  Rendered at PanelsRenderHook::BODY_END. Filament's layout boots `window.Echo`
  from config('filament.broadcasting.echo') and fires the `EchoLoaded` event, so
  usually `window.Echo` already exists when this runs.

  This script subscribes to the signed-in admin's private channel and listens for
  `.admin-alert`, the event AdminNotifier broadcasts together with the database
  notification. There is no timer and no fetch: a toast appears only when a
  customer actually places an order or registers. The bell beside it refreshes
  from Filament's own `.database-notifications.sent` broadcast.

  The topbar button (filament/topbar/browser-alerts-button.blade.php) asks for the
  permission, because browsers only prompt after a user gesture.
--}}
@if ($alertChannel)
  <script>
    (() => {
      const channelName = @json($alertChannel);

      const supportsNotifications = 'Notification' in window && window.isSecureContext;

      // --- Permission button -------------------------------------------------
      // Navigation replaces the topbar DOM, so this is re-bound on every page.
      const button = document.querySelector('[data-clothes-alert-permission]');

      if (button) {
        button.hidden = !supportsNotifications || Notification.permission !== 'default';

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

      // --- Live alerts -------------------------------------------------------
      const toast = (payload) => {
        if (!supportsNotifications || Notification.permission !== 'granted') {
          return;
        }

        const notification = new Notification(payload.title || '', {
          body: payload.body || '',
          // Stable per record: a replayed broadcast replaces the existing toast
          // instead of stacking a duplicate, while different events stack.
          tag: [payload.type, payload.meta?.orderId ?? payload.meta?.userId ?? payload.url].join(':'),
        });

        notification.onclick = () => {
          window.focus();

          if (payload.url) {
            window.location.assign(payload.url);
          }

          notification.close();
        };
      };

      // Subscribed once per page load (the panel is an SPA, so this script is
      // re-executed after every navigation and must not double-subscribe).
      const subscribe = () => {
        if (!window.Echo || window.__clothesAdminAlertsSubscribed) {
          return;
        }

        window.__clothesAdminAlertsSubscribed = true;

        // Leading dot = the custom name set by AdminAlertBroadcast::broadcastAs().
        window.Echo.private(channelName).listen('.admin-alert', toast);
      };

      subscribe();

      // Filament dispatches EchoLoaded right after creating window.Echo; keep
      // the listener for the case where this hook runs first.
      window.addEventListener('EchoLoaded', subscribe);
    })();
  </script>
@endif
```

Design notes:

- **No timer, no fetch.** The only traffic is the websocket handshake and the
  broadcast payload itself; an idle panel makes zero requests.
- **Secure context required for the toast.** `window.isSecureContext` gates the
  `Notification` API: Chrome refuses it on plain `http://` origins other than
  `localhost`. (The websocket itself is fine over `ws://`.)
- **Same channel as the bell.** `App\Models\User.{id}` — one socket, two
  listeners: Filament's `.database-notifications.sent` and ours `.admin-alert`.
- **SPA-safe.** The panel uses `->spa()`, so this script re-runs on navigation;
  `window.__clothesAdminAlertsSubscribed` keeps a single subscription. `Echo`
  is created once by Filament's layout with `data-navigate-once`, which is why
  the code also listens for `EchoLoaded` instead of assuming `window.Echo` exists.
- **No replay on load.** Unlike the old polling version there is nothing to
  de-duplicate: history lives in the bell, and only events that arrive while the
  socket is open become toasts.
- **`@php` block instead of `@auth`.** The channel name is computed once (same
  naming as `AdminAlertBroadcast`), and a guest never receives the script at all.

### 4.13 `resources/views/filament/topbar/browser-alerts-button.blade.php`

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

### 4.14 `database/migrations/2026_12_14_120000_create_notifications_table.php`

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

### 4.15 `database/migrations/2026_12_14_120100_add_locale_to_users_table.php`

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

### 4.16 `tests/Feature/AdminNotificationsTest.php`

Ten tests pin the whole chain. They run with `QUEUE_CONNECTION=sync`, so the
queued listeners execute inline and the assertions look at real `notifications`
rows. `BROADCAST_CONNECTION=null` keeps the broadcasts off the network.

```php
<?php

namespace Tests\Feature;

use App\Contracts\PushNotifier;
use App\Events\AdminAlertBroadcast;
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
use Filament\Notifications\Events\DatabaseNotificationsSent;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Admin notifications travel event → listener → row + broadcasts → bell/toast.
 *
 * The suite runs with QUEUE_CONNECTION=sync, so the queued listeners execute
 * inline and the assertions can look at the real `notifications` rows instead
 * of a faked bus. BROADCAST_CONNECTION=null keeps the websocket pushes offline.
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

  public function test_a_new_alert_is_pushed_to_the_admins_private_channel(): void
  {
    // Event::fake([DatabaseNotificationsSent, AdminAlertBroadcast]) →
    // bell signal once + toast payload on private-App.Models.User.{id},
    // broadcastAs "admin-alert"
  }

  public function test_an_admin_can_only_subscribe_to_their_own_notification_channel(): void
  {
    // POST /broadcasting/auth: own channel 200 + {auth}, another admin 403
  }

  public function test_the_panel_receives_notifications_over_websockets_without_polling(): void
  {
    // getDatabaseNotificationsPollingInterval() === null + no feed route
    // + EchoFactory / private channel / ".admin-alert" in the HTML
    // + assertDontSee('wire:poll') and assertDontSee('setInterval') on
    //   /admin, /admin/orders, /admin/products, /admin/categories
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

### 4.17 `app/Events/OrderStatusChanged.php`

Queued broadcast to the order's owner. Small payload, no translated label (the
client translates the status code with vue-i18n).

```php
<?php

namespace App\Events;

use App\Models\Order;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A customer's order moved to a new status (the only back-office change a
 * shopper actually cares about).
 *
 * Pushed over the customer's own private channel, the same one they use for
 * account alerts, so the storefront needs a single websocket subscription. The
 * payload is deliberately small: the status *code* plus enough context to show
 * "Order ORD-2026-000012 is now shipped" and to update the cached list without
 * refetching. The label is translated in the client (vue-i18n), because the
 * customer's browser knows their current language while this job only knows
 * `users.locale`.
 *
 * Implemented as `ShouldBroadcast` (queued): if Reverb is down the *broadcast*
 * job retries on its own and the status update itself is never re-applied.
 */
class OrderStatusChanged implements ShouldBroadcast
{
  use Dispatchable;
  use InteractsWithSockets;
  use SerializesModels;

  public function __construct(
    public readonly Order $order,
    public readonly string $previousStatus,
  ) {}

  /**
   * The customer's private channel. Orders without a customer (deleted
   * account) never reach this event — the observer skips them — but returning
   * a channel for a null owner would still be a bug, so the type is non-null.
   *
   * @return array<int, PrivateChannel>
   */
  public function broadcastOn(): array
  {
    /** @var User $customer */
    $customer = $this->order->user;

    return [new PrivateChannel($customer->notificationChannelName())];
  }

  /**
   * Event name the storefront listens for (dot in Echo = custom name).
   */
  public function broadcastAs(): string
  {
    return 'order-status-changed';
  }

  /**
   * @return array<string, mixed>
   */
  public function broadcastWith(): array
  {
    return [
      'orderId' => $this->order->getKey(),
      'number' => $this->order->number,
      'status' => $this->order->status,
      'previousStatus' => $this->previousStatus,
      // ISO-8601 so the client can show "updated 2 min ago" without guessing
      // the server timezone.
      'updatedAt' => $this->order->updated_at?->toIso8601String(),
    ];
  }
}
```

### 4.18 `app/Observers/OrderObserver.php`

The single trigger for customer pushes. Registered with
`#[ObservedBy([OrderObserver::class])]` on the `Order` model, so it runs for the
panel actions, the bulk action, the edit page and the admin API alike.

```php
<?php

namespace App\Observers;

use App\Events\OrderStatusChanged;
use App\Models\Order;

/**
 * Announces status changes to the customer who owns the order.
 *
 * Every write path goes through a model save — the admin row actions, the bulk
 * action (after being switched from a mass UPDATE), the Filament edit page and
 * the API's admin `PUT /orders/{order}` — so an observer is the one place that
 * cannot be forgotten. Checkout only *creates* orders, so a new order never
 * fires this.
 */
class OrderObserver
{
  /**
   * Runs after the row is persisted: `wasChanged()` tells us whether the status
   * column took part in this save, and `getOriginal()` still holds the value
   * from before it (Laravel syncs the original after the `updated` event).
   */
  public function updated(Order $order): void
  {
    if (! $order->wasChanged('status')) {
      return;
    }

    // Orders keep their history when a customer account is deleted (`user_id`
    // becomes null); there is nobody to push to in that case.
    if ($order->user_id === null) {
      return;
    }

    OrderStatusChanged::dispatch(
      $order->loadMissing('user'),
      (string) $order->getOriginal('status'),
    );
  }
}
```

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

`index()` became role-aware instead of gaining a second endpoint — the
storefront reuses `GET /api/v1/orders`:

```php
  public function index(Request $request)
  {
    Gate::authorize('viewAny', Order::class);

    /** @var \App\Models\User $user */
    $user = $request->user();

    $orders = Order::query()
      ->with(self::RELATIONS)
      ->withCount('items')
      // A customer must never see another customer's order; admins skip the
      // filter and receive every row.
      ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->getKey()))
      ->latest('id')
      ->get();

    return OrderResource::collection($orders);
  }
```

`OrderPolicy::viewAny()` now returns `true` for any authenticated caller: it only
keeps guests out, while the scoping above decides *which* rows come back.

### 5.3 `app/Providers/Filament/AdminPanelProvider.php`

```php
      // Desktop notifications: the button asks for the browser permission (a
      // gesture is required); the script at BODY_END listens on the admin's
      // private websocket channel and raises the OS toast when an alert arrives.
      ->renderHook(
        PanelsRenderHook::USER_MENU_BEFORE,
        fn () => view('filament.topbar.browser-alerts-button'),
      )
      ->renderHook(
        PanelsRenderHook::BODY_END,
        fn () => view('filament.notifications.browser-alerts-script'),
      )
      // Database notifications power the topbar bell. No polling interval: the
      // bell refreshes from the `.database-notifications.sent` broadcast that
      // AdminNotifier dispatches, so the panel is silent until something
      // actually happens.
      ->databaseNotifications()
      ->databaseNotificationsPollingInterval(null)
      ->authenticatedRoutes(function (): void {
        Route::post('/language/{locale}', SwitchPanelLocaleController::class)
          ->name('language');
      })
```

Resulting topbar order: global search → bell (Filament) → language circle →
desktop icon → avatar.

`databaseNotificationsPollingInterval(null)` is the whole "stop polling" switch:
Filament's component only renders `wire:poll.{interval}` when an interval is set,
so the bell renders once and then waits for the broadcast (the HTML contains no
`wire:poll` attribute at all).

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

`notificationChannelName()` is the one place that knows the private channel
naming, shared by the beam (admins), the status push (customers) and the panel:

```php
  public function notificationChannelName(): string
  {
    if (method_exists($this, 'receivesBroadcastNotificationsOn')) {
      return $this->receivesBroadcastNotificationsOn();
    }

    return str_replace('\\', '.', static::class) . '.' . $this->getKey();
  }
```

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
  // WebSockets for the admin panel (Reverb): registers POST /broadcasting/auth
  // behind the web/session middleware and loads the channel authorizations.
  // Without it every private-channel subscription is rejected with 403 and the
  // panel silently stays on polling.
  ->withBroadcasting(__DIR__ . '/../routes/channels.php')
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

### 5.10 `routes/api.php`

A Sanctum-token twin of the panel's `/broadcasting/auth`, mounted under the
versioned prefix so the SPA keeps one base URL (and `config/cors.php` already
covers `api/*`):

```php
  // Private-channel authorization for the storefront.
  //
  // The panel already exposes the session-based `/broadcasting/auth` (registered
  // by withBroadcasting), but a Sanctum-token client has no session cookie, so
  // it needs the same handshake through the API guard. Echo calls this with
  // "Authorization: Bearer <token>" and the channel callback in routes/channels
  // decides who may subscribe. Lives under /api/v1 so the SPA can reuse its one
  // base URL, and under `api/*` so CORS already covers it.
  Route::post('broadcasting/auth', [BroadcastController::class, 'authenticate'])
    ->middleware('auth:sanctum')
    ->name('api.v1.broadcasting.auth');
```

### 5.11 `app/Models/Order.php`

```php
/**
 * Status changes are announced to the customer from the observer (see
 * OrderObserver), so every write path — panel actions, bulk action, API —
 * shares one trigger.
 */
#[ObservedBy([OrderObserver::class])]
class Order extends Model
```

### 5.12 `app/Filament/Resources/Orders/Actions/OrderStatusActions.php`

The bulk action used to issue one mass `UPDATE`, which bypasses model events.
It now saves per model so every affected customer gets their own broadcast:

```php
      ->action(function (Collection $records, array $data): void {
        // Per-model saves instead of one mass UPDATE: the `updated` model event
        // is what notifies each customer (OrderObserver), and a query builder
        // update would bypass it silently.
        Order::query()
          ->whereKey($records->modelKeys())
          ->get()
          ->each(fn (Order $order) => $order->update(['status' => $data['status']]));
      })
```

### 5.13 `tests/Feature/OrderStatusBroadcastTest.php`

Thirteen tests (`OrderStatusBroadcastTest`) pin the customer contract:

- a status change dispatches `OrderStatusChanged` with the previous status;
- the event targets `private-App.Models.User.{id}`, is named
  `order-status-changed`, carries the documented payload and is `ShouldBroadcast`
  (queued, not `...Now`);
- saving a non-status column, re-saving the same status, or an order whose
  `user_id` is `null` broadcasts nothing;
- the panel row action, the bulk action (one event **per order**) and
  `PUT /api/v1/orders/{order}` all go through the observer;
- `POST /api/v1/broadcasting/auth` returns 200 for the owner's channel, 403 for
  someone else's and 401 without a token;
- a customer still cannot change their own status (403).

The orders list tests in `OrderEndpointTest` were updated for the new scope:
customer = own rows only (200, empty array when none), admin = every row,
guest = 401.

---

## 6. Operations

### 6.1 Two daemons

There is no timer anywhere, but two long-running processes are required:

```bash
php artisan queue:work    # runs the listeners + the broadcast jobs
php artisan reverb:start  # the websocket server (0.0.0.0:8080)
```

- `queue:work` writes the `notifications` row and hands the two
  `BroadcastEvent` jobs to Reverb.
- `reverb:start` keeps the socket open and pushes to each admin's private
  channel.

Without the worker, jobs pile up in `jobs` and nothing is written. Without
Reverb, the rows still land (bell updates on the next page render) and the
broadcast jobs fail/retry, so no alert is lost. In tests `QUEUE_CONNECTION=sync`
runs everything inline and `BROADCAST_CONNECTION=null` discards the pushes.

In production both belong in supervisor (or `php artisan reverb:start` behind
your process manager); for a quick local run, two terminals are enough.

The storefront adds a third process when you work on it: `npm run dev` in
`clothes-frontend/` (Vite). It connects straight to `ws://api.clothes.test:8080`,
so Reverb must be running for a status change to appear without a reload — the
`GET /orders` request already covers the "page opens" case.

### 6.2 Latency

| Hop | Time |
| --- | --- |
| order/registration → notification row + broadcasts | one queue job (ms) |
| broadcast → bell badge / OS toast | websocket push (ms) |
| page loads, idle panels | **no requests at all** |

Reverb's ping keeps the connection alive (`ping_interval`), which is the only
periodic frame — an empty websocket ping, not an application request.

### 6.3 Configuration

| Key | Purpose |
| --- | --- |
| `BROADCAST_CONNECTION=reverb` | makes `ShouldBroadcast` events go to Reverb |
| `REVERB_APP_ID` / `REVERB_APP_KEY` / `REVERB_APP_SECRET` | app credentials shared with the client |
| `REVERB_HOST` / `REVERB_PORT` / `REVERB_SCHEME` | the address the **browser** dials (`api.clothes.test:8080`, `http`) |
| `config/filament.php` → `broadcasting.echo` | Filament's `window.Echo` bootstrap (broadcaster, key, wsHost/Port, auth endpoint) |
| `routes/channels.php` | private-channel authorization (`POST /broadcasting/auth` + the API twin) |
| `VITE_REVERB_APP_KEY/HOST/PORT/SCHEME` (frontend) | the storefront's `laravel-echo` client (`src/lib/echo.js`); must match the keys above |

The browser connects to `ws://api.clothes.test:8080`; if the panel is served over
HTTPS, switch `REVERB_SCHEME=https` and put Reverb behind TLS, otherwise the
browser blocks the socket as mixed content. The storefront is a separate origin:
it authorizes against `POST /api/v1/broadcasting/auth` with its bearer token
(`VITE_REVERB_APP_KEY` empty disables the socket — the orders page still works,
it just stops updating live).

### 6.4 Browser permission

- The desktop icon appears while `Notification.permission === 'default'`.
- After Allow/Block it disappears; to change the choice the admin uses the
  browser's site settings (correct behaviour, no nagging).
- Requires a **secure context**: `https://…` or `http://localhost`. On a plain
  `http://custom-domain` the button never appears because the API is unavailable.

### 6.5 Read state

- Each admin has their own rows, so read state is personal.
- The bell's **Mark all as read** and the per-row **View** action (which calls
  `markAsRead()`) both work.
- Read state affects the bell only; the toast already fired when the event
  happened and is not re-raised.

### 6.6 Verifying "no polling" yourself

```bash
# 1. No timer in the codebase (expected: no output)
grep -rn "pollingInterval\|wire:poll\|setInterval" app resources config routes

# 2. No timer in the rendered panel (expected: no output)
curl -s http://api.clothes.test/admin | grep -o "wire:poll[^\"']*"

# 3. Watch the socket instead
php artisan reverb:start --debug
#    DevTools → Network → WS → ws://api.clothes.test:8080
#    frames: pusher:connection_established → pusher:subscribe → admin-alert
```

The automated version of steps 1–2 lives in
`AdminNotificationsTest::test_the_panel_receives_notifications_over_websockets_without_polling`.

### 6.7 The storefront client (Vue 3)

The customer app uses the official pair — `laravel-echo` + `pusher-js` — and the
same single subscription for everything order-related. `src/lib/echo.js`:

```js
  echo = new Echo({
    broadcaster: 'reverb',
    Pusher,
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
    wsPort: port,
    wssPort: port,
    forceTLS: scheme === 'https',
    // Websockets only: no HTTP long-polling fallback (that would be a timer).
    enabledTransports: ['ws', 'wss'],
    // Full URL, not a path: the SPA runs on a different origin than the API.
    authEndpoint: `${apiBase}/broadcasting/auth`,
    auth: {
      headers: {
        Authorization: `Bearer ${token}`,
        Accept: 'application/json',
      },
    },
  });
```

`src/stores/orders.js` subscribes and patches the cached order in place:

```js
      const channelName = `App.Models.User.${user.id}`;
      this.channelName = channelName;
      this.live = true;

      // Dot prefix = custom event name (Echo namespaces framework events).
      echo.private(channelName).listen('.order-status-changed', (payload) => this.applyStatusChange(payload));
```

`applyStatusChange()` rewrites `status` / `updatedAt` on the matching row and
toasts `orders.statusChanged` ("Order {number} is now {status}") — the label is
translated client-side, so the customer's current language wins. The socket is
dropped on logout (`disconnectEcho()`), so a token is never reused across users.

### 6.8 Trying it end-to-end

```bash
# 1. Backend daemons (two terminals, or supervisor)
php artisan reverb:start --debug   # --debug prints connect/subscribe/publish frames
php artisan queue:work             # restart it after changing BROADCAST_CONNECTION

# 2. Storefront
cd ../clothes-frontend && npm run dev

# 3. Browser: sign in, open /orders (keep the tab open), then in the panel
#    open /admin/orders and use the row action to move one of that customer's
#    orders to "shipped".
```

Expected: the Reverb console logs a `pusher:subscribe` for
`private-App.Models.User.{id}` and then the publish; the orders page flips the
badge **and** the bar updates without a reload, plus a toast. In DevTools →
Network → WS → Frames you can read the same `order-status-changed` payload.

Nothing to check on the DB side: pushing never writes. The status change is the
only write, and it already happened in the panel.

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

No change is needed in the notification class, the broadcast event, the script,
the panel provider or the migrations.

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

Push is the only channel that works when the tab is closed; the websocket toast
needs an open tab (a background tab still receives it as long as the browser keeps
the socket alive). Until then, the storefront's `Notification` API integration
(`src/lib/notifications.js`, §2.5) is the closest thing to a desktop alert: it
works with the storefront tab open, including minimised. A service worker would
also fix the Android Chrome limitation described in §2.5 step 5.

---

## 9. Design decisions and trade-offs

| Decision | Why | Cost |
| --- | --- | --- |
| Domain events dispatched from controllers | rollbacks never notify; panel-created users are silent | a new creation path must remember to dispatch |
| Queued listeners + `sendNow()` | fast checkout, one job per event | requires a queue worker |
| Notification per admin (not a broadcast row) | read state is personal, Filament-compatible | N inserts per event (N = admins) |
| Filament message stored via `getDatabaseMessage()` | bell rows are clickable and correctly formatted | payload is Filament-shaped; other clients read `toArray()` |
| `users.locale` column | queued workers have no session | one column, written on language switch |
| Websocket (Reverb) instead of polling | zero idle traffic, instant delivery, MIT/self-hosted | two daemons to run (queue + reverb) |
| Two broadcasts per alert | the bell signal has no payload; the toast needs text | two tiny jobs per admin per event |
| `ShouldBroadcast` (queued) not `...Now` | a websocket outage retries only the broadcast, never the insert | delivery waits for the worker |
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
    OrderStatusChanged.php                    ← customer status push
  Observers/
    OrderObserver.php                         ← the one status-change trigger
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
database/migrations/
  2026_12_14_120000_create_notifications_table.php
  2026_12_14_120100_add_locale_to_users_table.php
routes/
  channels.php                                ← private channel authorization
config/
  filament.php                                ← Filament's Echo bootstrap
  reverb.php                                  ← Reverb server config
resources/views/filament/
  notifications/browser-alerts-script.blade.php   ← websocket + native toasts
  topbar/browser-alerts-button.blade.php          ← permission trigger
tests/Feature/
  AdminNotificationsTest.php                  ← 10 tests (panel side)
  OrderStatusBroadcastTest.php                ← 13 tests (customer side)
```

Storefront (`clothes-frontend/`): `src/lib/echo.js` (Reverb client),
`src/stores/orders.js` (list + subscription), `src/components/OrderStatusBar.vue`,
`src/views/OrdersView.vue` (route `/orders`), `src/utils/orderStatus.js`,
`src/api/orders.js` (`fetchOrders`), `VITE_REVERB_*` in `.env`/`.env.example`.

Modified: `AuthController`, `OrderController` (`index()` scope),
`OrderStatusActions` (per-model bulk), `AdminPanelProvider`, `AppServiceProvider`,
`User` (+`notificationChannelName()`), `Order` (+`#[ObservedBy]`),
`OrderPolicy` (`viewAny`), `SetPanelLocale`, `SwitchPanelLocaleController`,
`bootstrap/app.php`, `routes/api.php` (broadcasting auth),
`lang/{en,ar}/admin.php`, `docs/api/v1.php`, `phpunit.xml`, `composer.json`
(`laravel/reverb`), `.env` (Reverb keys).

Current status: **135 tests passing (672 assertions)**; both migrations applied;
`queue:work` + `reverb:start` are required for live delivery.
