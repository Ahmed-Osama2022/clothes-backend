<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Filament\Support\Money;
use App\Models\OrderItem;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ItemsRelationManager extends RelationManager
{
  protected static string $relationship = 'items';

  /**
   * Order lines are a historical record of checkout, so this tab is read-only:
   * prices and quantities must never be edited after the order was placed.
   */
  public static function getTitle(Model $ownerRecord, string $pageClass): string
  {
    return __('admin.sections.items');
  }

  public function table(Table $table): Table
  {
    return $table
      ->columns([
        TextColumn::make('product.name')
          ->label(__('admin.fields.product'))
          ->searchable(),
        TextColumn::make('variant.sku')
          ->label(__('admin.fields.sku'))
          ->placeholder('-'),
        TextColumn::make('variant.size')
          ->label(__('admin.fields.size'))
          ->badge()
          ->placeholder('-'),
        TextColumn::make('variant.color_en')
          ->label(__('admin.fields.color_en'))
          ->placeholder('-'),
        TextColumn::make('quantity')
          ->label(__('admin.fields.quantity'))
          ->numeric(),
        TextColumn::make('unit_price')
          ->label(__('admin.fields.price'))
          ->formatStateUsing(fn ($state): ?string => Money::format($state)),
        TextColumn::make('subtotal')
          ->label(__('admin.fields.total_amount'))
          ->state(fn (OrderItem $record): float => (float) $record->unit_price * $record->quantity)
          ->formatStateUsing(fn ($state): ?string => Money::format($state)),
      ])
      ->emptyStateHeading(__('admin.empty.items'))
      // No header/record actions: the lines are immutable.
      ->headerActions([])
      ->recordActions([]);
  }
}
