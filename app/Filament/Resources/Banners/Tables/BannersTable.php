<?php

namespace App\Filament\Resources\Banners\Tables;

use App\Models\Banner;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class BannersTable
{
  /**
   * Banners in storefront order. Titles are localized to the panel language, so
   * an Arabic admin reads Arabic rows.
   */
  public static function configure(Table $table): Table
  {
    return $table
      ->defaultSort('sort_order')
      ->reorderable('sort_order')
      ->columns([
        TextColumn::make('placement')
          ->label(__('admin.fields.placement'))
          ->badge()
          ->formatStateUsing(fn (string $state): string => __('admin.placements.' . $state))
          ->color(fn (string $state): string => match ($state) {
            'announcement' => 'info',
            'promo' => 'primary',
            'hero' => 'success',
            default => 'gray',
          })
          ->sortable(),
        TextColumn::make('title_en')
          ->label(__('admin.fields.title'))
          ->state(fn (Banner $record): string => $record->displayTitle())
          ->searchable(['title_en', 'title_ar']),
        TextColumn::make('ends_at')
          ->label(__('admin.fields.ends_at'))
          ->dateTime()
          ->placeholder('-')
          ->sortable()
          ->toggleable(),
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
        SelectFilter::make('placement')
          ->label(__('admin.fields.placement'))
          ->options([
            'announcement' => __('admin.placements.announcement'),
            'promo' => __('admin.placements.promo'),
            'hero' => __('admin.placements.hero'),
          ]),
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
