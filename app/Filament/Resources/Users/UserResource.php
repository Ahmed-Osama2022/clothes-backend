<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Schemas\UserInfolist;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class UserResource extends Resource
{
  protected static ?string $model = User::class;

  protected static ?string $recordTitleAttribute = 'name';

  protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

  protected static ?int $navigationSort = 1;

  public static function getNavigationLabel(): string
  {
    return __('admin.resources.users');
  }

  public static function getModelLabel(): string
  {
    return __('admin.resources.user');
  }

  public static function getPluralModelLabel(): string
  {
    return __('admin.resources.users');
  }

  public static function getNavigationGroup(): ?string
  {
    return __('admin.groups.people');
  }

  /**
   * Top-bar search by name or email: an admin is more likely to have the email
   * from an order than the customer's display name.
   *
   * @return array<int, string>
   */
  public static function getGloballySearchableAttributes(): array
  {
    return ['name', 'email'];
  }

  /**
   * The details show the roles, so eager load them with the results.
   */
  public static function getGlobalSearchEloquentQuery(): Builder
  {
    return parent::getGlobalSearchEloquentQuery()->with('roles');
  }

  /**
   * Email and roles separate two customers with the same name.
   *
   * @return array<string, string>
   */
  public static function getGlobalSearchResultDetails(Model $record): array
  {
    return [
      __('admin.fields.email') => (string) $record->email,
      __('admin.fields.roles') => $record->roles->pluck('name')->implode(', ') ?: '-',
    ];
  }

  public static function form(Schema $schema): Schema
  {
    return UserForm::configure($schema);
  }

  public static function infolist(Schema $schema): Schema
  {
    return UserInfolist::configure($schema);
  }

  public static function table(Table $table): Table
  {
    return UsersTable::configure($table);
  }

  public static function getPages(): array
  {
    return [
      'index' => ListUsers::route('/'),
      'create' => CreateUser::route('/create'),
      'view' => ViewUser::route('/{record}'),
      'edit' => EditUser::route('/{record}/edit'),
    ];
  }
}
