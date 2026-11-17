<?php

namespace App\Filament\Resources\ProductVariants\Tables;

use App\Filament\Support\Money;
use App\Models\ProductVariant;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ProductVariantsTable
{
  /**
   * Flat list of every size/color row in the shop, so staff can find a SKU
   * without opening each product.
   */
  public static function configure(Table $table): Table
  {
    return $table
      ->defaultSort('product_id')
      ->columns([
        TextColumn::make('product.name')
          ->label(__('admin.fields.product'))
          ->searchable()
          ->sortable(),
        ColorColumn::make('color_hex')
          ->label(__('admin.fields.color_hex')),
        TextColumn::make('color_en')
          ->label(__('admin.fields.color_en'))
          ->searchable(),
        TextColumn::make('size')
          ->label(__('admin.fields.size'))
          ->badge()
          ->searchable(),
        TextColumn::make('sku')
          ->label(__('admin.fields.sku'))
          ->searchable()
          ->copyable(),
        TextColumn::make('price')
          ->label(__('admin.fields.price'))
          ->formatStateUsing(fn ($state): ?string => Money::format($state))
          ->placeholder('-')
          ->sortable(),
        TextColumn::make('quantity')
          ->label(__('admin.fields.quantity'))
          ->badge()
          ->color(fn (ProductVariant $record): string => $record->quantity > 0 ? 'success' : 'danger')
          ->sortable(),
        ToggleColumn::make('is_active')
          ->label(__('admin.fields.is_active')),
        TextColumn::make('images_count')
          ->label(__('admin.fields.photos'))
          ->counts('images')
          ->badge()
          ->toggleable(),
        TextColumn::make('sort_order')
          ->label(__('admin.fields.sort_order'))
          ->numeric()
          ->sortable()
          ->toggleable(isToggledHiddenByDefault: true),
      ])
      ->filters([
        SelectFilter::make('product')
          ->label(__('admin.fields.product'))
          ->relationship('product', 'name')
          ->searchable()
          ->preload(),
        SelectFilter::make('size')
          ->label(__('admin.fields.size'))
          ->options(fn (): array => ProductVariant::query()
            ->whereNotNull('size')
            ->distinct()
            ->orderBy('size')
            ->pluck('size', 'size')
            ->all()),
        TernaryFilter::make('is_active')
          ->label(__('admin.fields.is_active')),
      ])
      ->recordActions([
        ViewAction::make(),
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
