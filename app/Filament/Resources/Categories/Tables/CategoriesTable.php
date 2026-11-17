<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Models\Category;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CategoriesTable
{
  /**
   * Overview of the catalog sections: cover photo, names, how many products
   * they hold and the editorial order. Narrow screens scroll horizontally.
   */
  public static function configure(Table $table): Table
  {
    return $table
      ->defaultSort('sort_order')
      ->reorderable('sort_order')
      ->columns([
        ImageColumn::make('cover')
          ->label(__('admin.fields.image'))
          ->getStateUsing(fn (Category $record): ?string => $record->images->first()?->image_url)
          ->imageSize(48),
        TextColumn::make('name')
          ->label(__('admin.fields.name'))
          ->searchable()
          ->sortable(),
        TextColumn::make('slug')
          ->label(__('admin.fields.slug'))
          ->searchable()
          ->toggleable(isToggledHiddenByDefault: true),
        TextColumn::make('title_en')
          ->label(__('admin.fields.title_en'))
          ->searchable()
          ->toggleable(),
        TextColumn::make('title_ar')
          ->label(__('admin.fields.title_ar'))
          ->searchable()
          ->toggleable(),
        TextColumn::make('products_count')
          ->label(__('admin.fields.products_count'))
          ->counts('products')
          ->badge()
          ->sortable(),
        TextColumn::make('sort_order')
          ->label(__('admin.fields.sort_order'))
          ->numeric()
          ->sortable(),
        TextColumn::make('updated_at')
          ->label(__('admin.fields.updated_at'))
          ->dateTime()
          ->sortable()
          ->toggleable(isToggledHiddenByDefault: true),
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
