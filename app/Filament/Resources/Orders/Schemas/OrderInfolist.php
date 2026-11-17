<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Filament\Support\Money;
use App\Models\Order;
use App\Models\OrderItem;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrderInfolist
{
  /**
   * Read-only order: who bought what, the fulfilment status and the lines.
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.summary'))
          ->schema([
            TextEntry::make('id')
              ->label('#'),
            TextEntry::make('user.name')
              ->label(__('admin.fields.customer'))
              ->placeholder('-'),
            TextEntry::make('status')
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
              }),
            TextEntry::make('total_amount')
              ->label(__('admin.fields.total_amount'))
              ->formatStateUsing(fn ($state): ?string => Money::format($state)),
            TextEntry::make('created_at')
              ->label(__('admin.fields.created_at'))
              ->dateTime(),
            TextEntry::make('updated_at')
              ->label(__('admin.fields.updated_at'))
              ->dateTime(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.items'))
          ->schema([
            RepeatableEntry::make('items')
              ->hiddenLabel()
              ->placeholder(__('admin.empty.items'))
              ->schema([
                TextEntry::make('product.name')
                  ->label(__('admin.fields.product')),
                TextEntry::make('variant.sku')
                  ->label(__('admin.fields.sku'))
                  ->placeholder('-'),
                TextEntry::make('quantity')
                  ->label(__('admin.fields.quantity'))
                  ->numeric(),
                TextEntry::make('unit_price')
                  ->label(__('admin.fields.price'))
                  ->formatStateUsing(fn ($state): ?string => Money::format($state)),
                TextEntry::make('subtotal')
                  ->label(__('admin.fields.total_amount'))
                  ->state(fn (OrderItem $record): float => (float) $record->unit_price * $record->quantity)
                  ->formatStateUsing(fn ($state): ?string => Money::format($state)),
              ])
              ->columns(['default' => 1, 'md' => 3, 'xl' => 5]),
          ]),
      ]);
  }
}
