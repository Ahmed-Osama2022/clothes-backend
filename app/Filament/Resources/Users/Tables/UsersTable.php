<?php

namespace App\Filament\Resources\Users\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UsersTable
{
  /**
   * Staff and customers in one list; the role badges tell them apart.
   */
  public static function configure(Table $table): Table
  {
    return $table
      ->defaultSort('created_at', 'desc')
      ->columns([
        TextColumn::make('name')
          ->label(__('admin.fields.name'))
          ->searchable()
          ->sortable(),
        TextColumn::make('email')
          ->label(__('admin.fields.email'))
          ->searchable()
          ->copyable(),
        TextColumn::make('roles.name')
          ->label(__('admin.fields.roles'))
          ->badge()
          ->color(fn (string $state): string => $state === 'admin' ? 'primary' : 'gray'),
        TextColumn::make('orders_count')
          ->label(__('admin.fields.orders_count'))
          ->counts('orders')
          ->badge(),
        TextColumn::make('created_at')
          ->label(__('admin.fields.created_at'))
          ->dateTime()
          ->sortable()
          ->toggleable(isToggledHiddenByDefault: true),
      ])
      ->filters([
        SelectFilter::make('roles')
          ->label(__('admin.fields.roles'))
          ->relationship('roles', 'name')
          ->preload(),
      ])
      ->recordActions([
        ViewAction::make(),
        EditAction::make(),
        // Never let an admin delete their own account from the panel.
        DeleteAction::make()
          ->hidden(fn ($record): bool => $record->id === auth()->id()),
      ])
      ->toolbarActions([
        BulkActionGroup::make([
            DeleteBulkAction::make(),
          ]),
      ]);
  }
}
