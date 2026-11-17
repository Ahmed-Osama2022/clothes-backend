<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserForm
{
  /**
   * Panel accounts. The password is only written when the field is filled, so
   * editing a user never blanks their password; on create it is required.
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.account'))
          ->schema([
            TextInput::make('name')
              ->label(__('admin.fields.name'))
              ->required()
              ->maxLength(255),
            TextInput::make('email')
              ->label(__('admin.fields.email'))
              ->email()
              ->required()
              ->maxLength(255)
              ->unique(ignoreRecord: true),
            TextInput::make('password')
              ->label(__('admin.fields.password'))
              ->password()
              ->revealable()
              ->minLength(8)
              ->required(fn (string $operation): bool => $operation === 'create')
              ->dehydrated(fn (?string $state): bool => filled($state)),
            TextInput::make('password_confirmation')
              ->label(__('admin.fields.password_confirmation'))
              ->password()
              ->revealable()
              ->same('password')
              ->dehydrated(false)
              ->required(fn (string $operation): bool => $operation === 'create'),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.roles'))
          ->schema([
            Select::make('roles')
              ->label(__('admin.fields.roles'))
              ->relationship('roles', 'name')
              ->multiple()
              ->preload()
              ->required(),
          ]),
      ]);
  }
}
