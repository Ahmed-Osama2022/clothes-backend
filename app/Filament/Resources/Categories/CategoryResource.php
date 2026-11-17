<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Categories\Pages\ViewCategory;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
use App\Filament\Resources\Categories\Schemas\CategoryInfolist;
use App\Filament\Resources\Categories\Tables\CategoriesTable;
use App\Filament\Support\SearchTitle;
use App\Models\Category;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CategoryResource extends Resource
{
  protected static ?string $model = Category::class;

  protected static ?string $recordTitleAttribute = 'name';

  protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

  protected static ?int $navigationSort = 1;

  /**
   * Labels are methods so they resolve in the language chosen for this request.
   */
  public static function getNavigationLabel(): string
  {
    return __('admin.resources.categories');
  }

  public static function getModelLabel(): string
  {
    return __('admin.resources.category');
  }

  public static function getPluralModelLabel(): string
  {
    return __('admin.resources.categories');
  }

  public static function getNavigationGroup(): ?string
  {
    return __('admin.groups.catalog');
  }

  /**
   * Top-bar search: the machine name plus both translations, so an admin
   * typing an Arabic title still finds the section.
   *
   * @return array<int, string>
   */
  public static function getGloballySearchableAttributes(): array
  {
    return ['name', 'title_en', 'title_ar'];
  }

  /**
   * Result heading follows the panel language, falling back to the name.
   */
  public static function getGlobalSearchResultTitle(Model $record): string
  {
    return SearchTitle::localized($record, 'title') ?: (string) $record->name;
  }

  /**
   * The slug identifies the section in the storefront, so it helps tell similar
   * sections apart in the results list.
   *
   * @return array<string, string>
   */
  public static function getGlobalSearchResultDetails(Model $record): array
  {
    return [
      __('admin.fields.slug') => (string) $record->slug,
    ];
  }

  public static function form(Schema $schema): Schema
  {
    return CategoryForm::configure($schema);
  }

  public static function infolist(Schema $schema): Schema
  {
    return CategoryInfolist::configure($schema);
  }

  public static function table(Table $table): Table
  {
    return CategoriesTable::configure($table);
  }

  public static function getPages(): array
  {
    return [
      'index' => ListCategories::route('/'),
      'create' => CreateCategory::route('/create'),
      'view' => ViewCategory::route('/{record}'),
      'edit' => EditCategory::route('/{record}/edit'),
    ];
  }
}
