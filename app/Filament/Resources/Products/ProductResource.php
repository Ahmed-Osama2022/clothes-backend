<?php

namespace App\Filament\Resources\Products;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Filament\Resources\Products\RelationManagers\VariantsRelationManager;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Filament\Resources\Products\Schemas\ProductInfolist;
use App\Filament\Resources\Products\Tables\ProductsTable;
use App\Filament\Support\Money;
use App\Filament\Support\SearchTitle;
use App\Models\Product;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ProductResource extends Resource
{
  protected static ?string $model = Product::class;

  protected static ?string $recordTitleAttribute = 'name';

  protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

  protected static ?int $navigationSort = 2;

  public static function getNavigationLabel(): string
  {
    return __('admin.resources.products');
  }

  public static function getModelLabel(): string
  {
    return __('admin.resources.product');
  }

  public static function getPluralModelLabel(): string
  {
    return __('admin.resources.products');
  }

  public static function getNavigationGroup(): ?string
  {
    return __('admin.groups.catalog');
  }

  /**
   * Top-bar search: the product name, both translations, and the SKUs of its
   * variants — staff usually look a product up by the code printed on the tag.
   * Dotted attributes compile to a `whereHas('variants', ...)` subquery.
   *
   * @return array<int, string>
   */
  public static function getGloballySearchableAttributes(): array
  {
    return ['name', 'title_en', 'title_ar', 'variants.sku'];
  }

  /**
   * The result details show the category, so load it with the results instead
   * of firing one query per product in the dropdown.
   */
  public static function getGlobalSearchEloquentQuery(): Builder
  {
    return parent::getGlobalSearchEloquentQuery()->with('category');
  }

  /**
   * Result heading follows the panel language, falling back to the product name.
   */
  public static function getGlobalSearchResultTitle(Model $record): string
  {
    return SearchTitle::localized($record, 'title') ?: (string) $record->name;
  }

  /**
   * Section and price make two similarly named products distinguishable.
   *
   * @return array<string, string>
   */
  public static function getGlobalSearchResultDetails(Model $record): array
  {
    return [
      __('admin.fields.category') => (string) ($record->category?->name ?? '-'),
      __('admin.fields.price') => Money::format($record->price) ?? '-',
    ];
  }

  public static function form(Schema $schema): Schema
  {
    return ProductForm::configure($schema);
  }

  public static function infolist(Schema $schema): Schema
  {
    return ProductInfolist::configure($schema);
  }

  public static function table(Table $table): Table
  {
    return ProductsTable::configure($table);
  }

  /**
   * Variants are edited in place on the product page, where the product is
   * already known — this is the natural place to give a color its photos.
   */
  public static function getRelations(): array
  {
    return [
      VariantsRelationManager::class,
    ];
  }

  public static function getPages(): array
  {
    return [
      'index' => ListProducts::route('/'),
      'create' => CreateProduct::route('/create'),
      'view' => ViewProduct::route('/{record}'),
      'edit' => EditProduct::route('/{record}/edit'),
    ];
  }
}
