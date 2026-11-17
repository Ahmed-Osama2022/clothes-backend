<?php

namespace App\Filament\Resources\Pages\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class PagesTable
{
  /**
   * CMS overview: which pages exist, whether they are live and how many
   * content blocks each one has.
   */
  public static function configure(Table $table): Table
  {
    return $table
      ->defaultSort('sort_order')
      ->reorderable('sort_order')
      ->columns([
        TextColumn::make('title_en')
          ->label(__('admin.fields.title_en'))
          ->searchable()
          ->sortable(),
        TextColumn::make('title_ar')
          ->label(__('admin.fields.title_ar'))
          ->searchable()
          ->toggleable(),
        TextColumn::make('slug')
          ->label(__('admin.fields.slug'))
          ->searchable()
          ->toggleable(isToggledHiddenByDefault: true),
        ToggleColumn::make('is_published')
          ->label(__('admin.fields.is_published')),
        TextColumn::make('sections_count')
          ->label(__('admin.fields.sections_count'))
          ->counts('sections')
          ->badge(),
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
      ->filters([
        TernaryFilter::make('is_published')
          ->label(__('admin.fields.is_published')),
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
