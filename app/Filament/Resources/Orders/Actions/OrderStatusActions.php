<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Filament\Resources\Orders\Schemas\OrderForm;
use App\Filament\Support\OrderStatus;
use App\Models\Order;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Fulfilment shortcuts for the order screens.
 *
 * Changing a status used to mean: open the order → edit page → change the
 * select → save, i.e. two navigations for a single field. These actions apply it
 * in place: one icon next to a list row, one labelled button in the order page
 * header, and one bulk action for a whole selection. All three share the entries
 * (and therefore the colours) defined by {@see \App\Filament\Support\OrderStatus}.
 */
class OrderStatusActions
{
  /**
   * Row dropdown: one entry per lifecycle status, coloured like the badge.
   */
  public static function group(): ActionGroup
  {
    return self::menu()
      ->iconButton()
      ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
      ->color('gray')
      ->tooltip(__('admin.buttons.change_status'));
  }

  /**
   * View-page header dropdown: the same transitions as the row menu, but with a
   * visible label so it sits next to "Edit" instead of hiding behind an icon.
   *
   * This is the point of the action: moving an order from `pending` to `shipped`
   * is one field, and the edit page exists for nothing else — the header button
   * applies it in place, on the page the admin is already reading.
   */
  public static function header(): ActionGroup
  {
    return self::menu()
      ->button()
      ->label(__('admin.buttons.change_status'))
      ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
      ->color('gray');
  }

  /**
   * The dropdown itself: one entry per lifecycle status, coloured like the
   * badge. Presentation differs per placement (`group()` / `header()`); the
   * entries, the permission rule and the write are shared, so the list and the
   * view page can never disagree.
   */
  private static function menu(): ActionGroup
  {
    return ActionGroup::make(array_map(
      fn (string $status): Action => Action::make('set_' . $status)
        ->label(OrderStatus::label($status))
        ->icon(OrderStatus::icon($status))
        ->color(OrderStatus::color($status))
        // Same rule as the edit page: only admins may move an order.
        ->visible(fn (Order $record): bool => Gate::allows('update', $record))
        // The current status stays listed but greyed out, so the menu always
        // shows the full lifecycle and never reorders itself.
        ->disabled(fn (Order $record): bool => $record->status === $status)
        ->action(fn (Order $record): Order => self::apply($record, $status))
        ->successNotificationTitle(__('admin.messages.status_changed', [
          'status' => OrderStatus::label($status),
        ])),
      Order::STATUSES,
    ));
  }

  /**
   * Toolbar action: move every selected order to one status at once.
   */
  public static function bulk(): BulkAction
  {
    return BulkAction::make('change_status')
      ->label(__('admin.buttons.change_status'))
      ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
      ->visible(fn (): bool => Gate::allows('viewAny', Order::class))
      ->schema([
        Select::make('status')
          ->label(__('admin.fields.status'))
          ->options(OrderForm::statusOptions())
          ->default('processing')
          ->required()
          ->native(false),
      ])
      ->action(function (Collection $records, array $data): void {
        // Per-model saves instead of one mass UPDATE: the `updated` model event
        // is what notifies each customer (OrderObserver), and a query builder
        // update would bypass it silently.
        Order::query()
          ->whereKey($records->modelKeys())
          ->get()
          ->each(fn (Order $order) => $order->update(['status' => $data['status']]));
      })
      ->deselectRecordsAfterCompletion()
      ->successNotificationTitle(__('admin.messages.status_changed_bulk'));
  }

  /**
   * Write the new status, ignoring a no-op selection.
   *
   * The status name comes from Order::STATUSES, but it is validated again here
   * so a future rename cannot push an unknown value into the enum column.
   */
  private static function apply(Order $order, string $status): Order
  {
    abort_unless(in_array($status, Order::STATUSES, true), 422);

    $order->update(['status' => $status]);

    return $order;
  }
}
