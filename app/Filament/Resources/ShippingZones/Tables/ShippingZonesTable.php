<?php

namespace App\Filament\Resources\ShippingZones\Tables;

use App\Filament\Support\Money;
use App\Models\ShippingZone;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ShippingZonesTable
{
  /**
   * Delivery rates in the order the storefront shows them. The name column is
   * localized to the panel language, like the rest of the back office.
   */
  public static function configure(Table $table): Table
  {
    return $table
      ->defaultSort('sort_order')
      ->reorderable('sort_order')
      ->columns([
        TextColumn::make('name_en')
          ->label(__('admin.fields.name'))
          ->state(fn (ShippingZone $record): string => $record->displayName())
          ->searchable(['name_en', 'name_ar']),
        TextColumn::make('fee')
          ->label(__('admin.fields.shipping_amount'))
          ->formatStateUsing(fn ($state): ?string => Money::format($state))
          ->sortable(),
        TextColumn::make('free_over')
          ->label(__('admin.fields.free_over'))
          ->formatStateUsing(fn ($state): ?string => Money::format($state))
          ->placeholder('-')
          ->sortable(),
        IconColumn::make('is_active')
          ->label(__('admin.fields.is_active'))
          ->boolean(),
        TextColumn::make('sort_order')
          ->label(__('admin.fields.sort_order'))
          ->numeric()
          ->sortable()
          ->toggleable(isToggledHiddenByDefault: true),
        TextColumn::make('updated_at')
          ->label(__('admin.fields.updated_at'))
          ->dateTime()
          ->sortable()
          ->toggleable(isToggledHiddenByDefault: true),
      ])
      ->filters([
        TernaryFilter::make('is_active')
          ->label(__('admin.fields.is_active')),
      ])
      ->recordActions([
        EditAction::make(),
        DeleteAction::make(),
      ])
      ->toolbarActions([
        BulkActionGroup::make([
          DeleteBulkAction::make(),
        ]),
      ]);
  }
}
