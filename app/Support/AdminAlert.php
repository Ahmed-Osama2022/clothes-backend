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
