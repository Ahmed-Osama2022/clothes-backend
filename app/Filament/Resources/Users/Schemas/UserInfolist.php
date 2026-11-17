<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserInfolist
{
  /**
   * Read-only account card (the password is never displayed).
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.account'))
          ->schema([
            TextEntry::make('name')
              ->label(__('admin.fields.name')),
            TextEntry::make('email')
              ->label(__('admin.fields.email'))
              ->copyable(),
            TextEntry::make('roles.name')
              ->label(__('admin.fields.roles'))
              ->badge(),
            TextEntry::make('orders_count')
              ->label(__('admin.fields.orders_count'))
              ->state(fn ($record): int => $record->orders()->count()),
            TextEntry::make('created_at')
              ->label(__('admin.fields.created_at'))
              ->dateTime(),
            TextEntry::make('updated_at')
              ->label(__('admin.fields.updated_at'))
              ->dateTime(),
          ])
          ->columns(['default' => 1, 'md' => 2]),
      ]);
  }
}
