<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Orders\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\Orders\Schemas\OrderForm;
use App\Filament\Resources\Orders\Schemas\OrderInfolist;
use App\Filament\Resources\Orders\Tables\OrdersTable;
use App\Filament\Support\Money;
use App\Models\Order;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class OrderResource extends Resource
{
  protected static ?string $model = Order::class;

  protected static ?string $recordTitleAttribute = 'number';

  protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

  protected static ?int $navigationSort = 1;

  public static function getNavigationLabel(): string
  {
    return __('admin.resources.orders');
  }

  public static function getModelLabel(): string
  {
    return __('admin.resources.order');
  }

  public static function getPluralModelLabel(): string
  {
    return __('admin.resources.orders');
  }

  public static function getNavigationGroup(): ?string
  {
    return __('admin.groups.orders');
  }

  /**
   * Orders only enter the system through the checkout API, so there is no
   * "create order" page in the back office (the policy still allows the API to
   * create them).
   */
  public static function canCreate(): bool
  {
    return false;
  }

  /**
   * Top-bar search: the order number, or the customer's name/email — staff
   * usually start from "who ordered this?" or from a number on a receipt.
   *
   * @return array<int, string>
   */
  public static function getGloballySearchableAttributes(): array
  {
    return ['number', 'id', 'user.name', 'user.email'];
  }

  /**
   * The result details name the customer, so eager load them with the results.
   */
  public static function getGlobalSearchEloquentQuery(): Builder
  {
    return parent::getGlobalSearchEloquentQuery()->with('user');
  }

  /**
   * The number is the reference printed on receipts and used by support.
   */
  public static function getGlobalSearchResultTitle(Model $record): string
  {
    return (string) ($record->number ?? '#' . $record->id);
  }

  /**
   * Customer, status and total answer "is this the order I mean?" at a glance.
   *
   * @return array<string, string>
   */
  public static function getGlobalSearchResultDetails(Model $record): array
  {
    return [
      __('admin.fields.customer') => (string) ($record->user?->name ?? '-'),
      __('admin.fields.status') => __('admin.statuses.' . $record->status),
      __('admin.fields.total_amount') => Money::format($record->total_amount) ?? '-',
    ];
  }

  public static function form(Schema $schema): Schema
  {
    return OrderForm::configure($schema);
  }

  public static function infolist(Schema $schema): Schema
  {
    return OrderInfolist::configure($schema);
  }

  public static function table(Table $table): Table
  {
    return OrdersTable::configure($table);
  }

  public static function getRelations(): array
  {
    return [
      ItemsRelationManager::class,
    ];
  }

  public static function getPages(): array
  {
    return [
      'index' => ListOrders::route('/'),
      'view' => ViewOrder::route('/{record}'),
      'edit' => EditOrder::route('/{record}/edit'),
    ];
  }
}
