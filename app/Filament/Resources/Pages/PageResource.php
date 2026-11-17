<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Pages\Pages\ViewPage;
use App\Filament\Resources\Pages\RelationManagers\SectionsRelationManager;
use App\Filament\Resources\Pages\Schemas\PageForm;
use App\Filament\Resources\Pages\Schemas\PageInfolist;
use App\Filament\Resources\Pages\Tables\PagesTable;
use App\Filament\Support\SearchTitle;
use App\Models\Page;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PageResource extends Resource
{
  protected static ?string $model = Page::class;

  protected static ?string $recordTitleAttribute = 'title_en';

  protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

  protected static ?int $navigationSort = 1;

  public static function getNavigationLabel(): string
  {
    return __('admin.resources.pages');
  }

  public static function getModelLabel(): string
  {
    return __('admin.resources.page');
  }

  public static function getPluralModelLabel(): string
  {
    return __('admin.resources.pages');
  }

  public static function getNavigationGroup(): ?string
  {
    return __('admin.groups.content');
  }

  /**
   * Top-bar search: both titles and the slug (pages have no neutral name).
   *
   * @return array<int, string>
   */
  public static function getGloballySearchableAttributes(): array
  {
    return ['title_en', 'title_ar', 'slug'];
  }

  /**
   * `$recordTitleAttribute` is `title_en`, which would leave an Arabic panel
   * showing English headings — resolve the title in the active locale instead.
   */
  public static function getGlobalSearchResultTitle(Model $record): string
  {
    return SearchTitle::localized($record, 'title') ?: (string) $record->slug;
  }

  /**
   * The slug is the page's address, so it is what an admin recognises.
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
    return PageForm::configure($schema);
  }

  public static function infolist(Schema $schema): Schema
  {
    return PageInfolist::configure($schema);
  }

  public static function table(Table $table): Table
  {
    return PagesTable::configure($table);
  }

  public static function getRelations(): array
  {
    return [
      SectionsRelationManager::class,
    ];
  }

  public static function getPages(): array
  {
    return [
      'index' => ListPages::route('/'),
      'create' => CreatePage::route('/create'),
      'view' => ViewPage::route('/{record}'),
      'edit' => EditPage::route('/{record}/edit'),
    ];
  }
}
