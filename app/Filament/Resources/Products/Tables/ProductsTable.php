<?php

namespace App\Filament\Resources\Products\Tables;

use App\Filament\Support\Money;
use App\Models\Product;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProductsTable
{
  /**
   * Catalog overview: cover photo, price, how many variants and how much stock
   * each product has, plus the featured flag that drives the storefront.
   */
  public static function configure(Table $table): Table
  {
    return $table
      ->defaultSort('sort_order')
      ->reorderable('sort_order')
      ->modifyQueryUsing(fn (Builder $query): Builder => $query
        ->with('images')
        ->withSum('variants as stock', 'quantity'))
      ->columns([
        ImageColumn::make('cover')
          ->label(__('admin.fields.image'))
          ->getStateUsing(fn (Product $record): ?string => $record->images->first()?->image_url)
          ->imageSize(48),
        TextColumn::make('name')
          ->label(__('admin.fields.name'))
          ->searchable()
          ->sortable(),
        TextColumn::make('category.name')
          ->label(__('admin.fields.category'))
          ->badge()
          ->searchable()
          ->sortable(),
        TextColumn::make('price')
          ->label(__('admin.fields.price'))
          ->formatStateUsing(fn ($state): ?string => Money::format($state))
          ->sortable(),
        TextColumn::make('variants_count')
          ->label(__('admin.fields.variants_count'))
          ->counts('variants')
          ->badge(),
        TextColumn::make('stock')
          ->label(__('admin.fields.stock'))
          ->badge()
          ->color(fn (Product $record): string => ($record->stock ?? 0) > 0 ? 'success' : 'danger')
          ->sortable(),
        ToggleColumn::make('is_featured')
          ->label(__('admin.fields.is_featured')),
        TextColumn::make('sort_order')
          ->label(__('admin.fields.sort_order'))
          ->numeric()
          ->sortable()
          ->toggleable(isToggledHiddenByDefault: true),
      ])
      ->filters([
        SelectFilter::make('category')
          ->label(__('admin.fields.category'))
          ->relationship('category', 'name')
          ->searchable()
          ->preload(),
        TernaryFilter::make('is_featured')
          ->label(__('admin.fields.is_featured')),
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
