<?php

namespace App\Filament\Resources\ShippingZones;

use App\Filament\Resources\ShippingZones\Pages\CreateShippingZone;
use App\Filament\Resources\ShippingZones\Pages\EditShippingZone;
use App\Filament\Resources\ShippingZones\Pages\ListShippingZones;
use App\Filament\Resources\ShippingZones\Schemas\ShippingZoneForm;
use App\Filament\Resources\ShippingZones\Tables\ShippingZonesTable;
use App\Filament\Support\Money;
use App\Filament\Support\SearchTitle;
use App\Models\ShippingZone;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ShippingZoneResource extends Resource
{
  protected static ?string $model = ShippingZone::class;

  protected static ?string $recordTitleAttribute = 'name_en';

  protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

  protected static ?int $navigationSort = 2;

  public static function getNavigationLabel(): string
  {
    return __('admin.resources.shipping_zones');
  }

  public static function getModelLabel(): string
  {
    return __('admin.resources.shipping_zone');
  }

  public static function getPluralModelLabel(): string
  {
    return __('admin.resources.shipping_zones');
  }

  public static function getNavigationGroup(): ?string
  {
    return __('admin.groups.orders');
  }

  /**
   * Top-bar search: both translations, so a zone is found in either language.
   *
   * @return array<int, string>
   */
  public static function getGloballySearchableAttributes(): array
  {
    return ['name_en', 'name_ar'];
  }

  public static function getGlobalSearchResultTitle(Model $record): string
  {
    return SearchTitle::localized($record, 'name');
  }

  /**
   * The fee is the reason someone opens this screen; show it in the results.
   *
   * @return array<string, string>
   */
  public static function getGlobalSearchResultDetails(Model $record): array
  {
    return [
      __('admin.fields.shipping_amount') => Money::format($record->fee) ?? '-',
    ];
  }

  public static function form(Schema $schema): Schema
  {
    return ShippingZoneForm::configure($schema);
  }

  public static function table(Table $table): Table
  {
    return ShippingZonesTable::configure($table);
  }

  public static function getPages(): array
  {
    return [
      'index' => ListShippingZones::route('/'),
      'create' => CreateShippingZone::route('/create'),
      'edit' => EditShippingZone::route('/{record}/edit'),
    ];
  }
}
