<?php

namespace App\Filament\Resources\ProductVariants;

use App\Filament\Resources\ProductVariants\Pages\CreateProductVariant;
use App\Filament\Resources\ProductVariants\Pages\EditProductVariant;
use App\Filament\Resources\ProductVariants\Pages\ListProductVariants;
use App\Filament\Resources\ProductVariants\Pages\ViewProductVariant;
use App\Filament\Resources\ProductVariants\Schemas\ProductVariantForm;
use App\Filament\Resources\ProductVariants\Schemas\ProductVariantInfolist;
use App\Filament\Resources\ProductVariants\Tables\ProductVariantsTable;
use App\Filament\Support\SearchTitle;
use App\Models\ProductVariant;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ProductVariantResource extends Resource
{
  protected static ?string $model = ProductVariant::class;

  protected static ?string $recordTitleAttribute = 'sku';

  protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

  protected static ?int $navigationSort = 3;

  public static function getNavigationLabel(): string
  {
    return __('admin.resources.variants');
  }

  public static function getModelLabel(): string
  {
    return __('admin.resources.variant');
  }

  public static function getPluralModelLabel(): string
  {
    return __('admin.resources.variants');
  }

  public static function getNavigationGroup(): ?string
  {
    return __('admin.groups.catalog');
  }

  /**
   * Top-bar search covers the SKU, both colour names, the size and the parent
   * product, which is how staff describe an item ("white large tee").
   *
   * @return array<int, string>
   */
  public static function getGloballySearchableAttributes(): array
  {
    return ['sku', 'color_en', 'color_ar', 'size', 'product.name'];
  }

  /**
   * The details rows name the product, so eager load it with the results.
   */
  public static function getGlobalSearchEloquentQuery(): Builder
  {
    return parent::getGlobalSearchEloquentQuery()->with('product');
  }

  /**
   * The details repeat the product, size and colour: several variants share a
   * product, and a SKU alone rarely says which one is which.
   *
   * @return array<string, string>
   */
  public static function getGlobalSearchResultDetails(Model $record): array
  {
    return [
      __('admin.fields.product') => (string) ($record->product?->name ?? '-'),
      __('admin.fields.size') => (string) ($record->size ?: '-'),
      __('admin.fields.color') => SearchTitle::localized($record, 'color') ?: '-',
    ];
  }

  public static function form(Schema $schema): Schema
  {
    return ProductVariantForm::configure($schema);
  }

  public static function infolist(Schema $schema): Schema
  {
    return ProductVariantInfolist::configure($schema);
  }

  public static function table(Table $table): Table
  {
    return ProductVariantsTable::configure($table);
  }

  public static function getPages(): array
  {
    return [
      'index' => ListProductVariants::route('/'),
      'create' => CreateProductVariant::route('/create'),
      'view' => ViewProductVariant::route('/{record}'),
      'edit' => EditProductVariant::route('/{record}/edit'),
    ];
  }
}
