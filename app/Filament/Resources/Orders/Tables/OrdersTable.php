<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Filament\Resources\Orders\Actions\OrderStatusActions;
use App\Filament\Resources\Orders\Schemas\OrderForm;
use App\Filament\Support\Money;
use App\Models\Order;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class OrdersTable
{
  /**
   * Fulfilment queue: newest first, with the status visible at a glance and a
   * filter per status.
   */
  public static function configure(Table $table): Table
  {
    return $table
      ->defaultSort('created_at', 'desc')
      ->columns([
        TextColumn::make('number')
          ->label(__('admin.fields.number'))
          ->searchable()
          ->sortable(),
        TextColumn::make('user.name')
          ->label(__('admin.fields.customer'))
          ->searchable()
          ->sortable()
          ->placeholder('-'),
        TextColumn::make('status')
          ->label(__('admin.fields.status'))
          ->badge()
          ->formatStateUsing(fn (string $state): string => __('admin.statuses.' . $state))
          ->color(fn (string $state): string => match ($state) {
            'pending' => 'warning',
            'processing' => 'info',
            'shipped' => 'primary',
            'delivered' => 'success',
            'cancelled' => 'danger',
            default => 'gray',
          })
          ->sortable(),
        TextColumn::make('items_count')
          ->label(__('admin.fields.items'))
          ->counts('items')
          ->badge(),
        TextColumn::make('subtotal')
          ->label(__('admin.fields.subtotal'))
          ->formatStateUsing(fn ($state): ?string => Money::format($state))
          ->sortable()
          ->toggleable(isToggledHiddenByDefault: true),
        TextColumn::make('shipping_amount')
          ->label(__('admin.fields.shipping_amount'))
          ->formatStateUsing(fn ($state): ?string => Money::format($state))
          ->sortable()
          ->toggleable(),
        TextColumn::make('total_amount')
          ->label(__('admin.fields.total_amount'))
          ->formatStateUsing(fn ($state): ?string => Money::format($state))
          ->sortable(),
        TextColumn::make('created_at')
          ->label(__('admin.fields.created_at'))
          ->dateTime()
          ->sortable(),
      ])
      ->filters([
        SelectFilter::make('status')
          ->label(__('admin.fields.status'))
          ->options(OrderForm::statusOptions()),
      ])
      ->recordActions([
        ViewAction::make(),
        // No EditAction here: the order edit page only exposes the status, and
        // that is now one click away in this row. Keeping both would push the
        // Delete button out of the viewport on narrower screens. The edit page
        // is still reachable from the view page.
        // Quick fulfilment: pick the next status without leaving the list.
        OrderStatusActions::group(),
        DeleteAction::make(),
      ])
      ->toolbarActions([
        BulkActionGroup::make([
            OrderStatusActions::bulk(),
            DeleteBulkAction::make(),
          ]),
      ]);
  }
}
