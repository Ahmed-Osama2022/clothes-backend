<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Filament\Support\Money;
use App\Filament\Support\OrderPhoto;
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
        // Small 4:5 thumbnail of the photo snapshotted at checkout — the same
        // tile the order page shows. A line without one falls back to a neutral
        // placeholder instead of an empty cell.
        OrderPhoto::column(),
        TextColumn::make('product_name')
          ->label(__('admin.fields.product'))
          ->searchable()
          ->placeholder('-'),
        TextColumn::make('variant_label')
          ->label(__('admin.fields.variant_label'))
          ->badge()
          ->placeholder('-'),
        TextColumn::make('sku')
          ->label(__('admin.fields.sku'))
          ->placeholder('-'),
        TextColumn::make('quantity')
          ->label(__('admin.fields.quantity'))
          ->numeric(),
        TextColumn::make('unit_price')
          ->label(__('admin.fields.price'))
          ->formatStateUsing(fn ($state): ?string => Money::format($state)),
        TextColumn::make('line_total')
          ->label(__('admin.fields.line_total'))
          ->formatStateUsing(fn ($state, OrderItem $record): ?string => Money::format(
            $state ?? (float) $record->unit_price * $record->quantity
          )),
      ])
      ->emptyStateHeading(__('admin.empty.items'))
      // No header/record actions: the lines are immutable.
      ->headerActions([])
      ->recordActions([]);
  }
}
