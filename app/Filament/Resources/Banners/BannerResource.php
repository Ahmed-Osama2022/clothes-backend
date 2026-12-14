<?php

namespace App\Filament\Resources\Banners;

use App\Filament\Resources\Banners\Pages\CreateBanner;
use App\Filament\Resources\Banners\Pages\EditBanner;
use App\Filament\Resources\Banners\Pages\ListBanners;
use App\Filament\Resources\Banners\Schemas\BannerForm;
use App\Filament\Resources\Banners\Tables\BannersTable;
use App\Models\Banner;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class BannerResource extends Resource
{
  protected static ?string $model = Banner::class;

  protected static ?string $recordTitleAttribute = 'title_en';

  protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

  protected static ?int $navigationSort = 2;

  public static function getNavigationLabel(): string
  {
    return __('admin.resources.banners');
  }

  public static function getModelLabel(): string
  {
    return __('admin.resources.banner');
  }

  public static function getPluralModelLabel(): string
  {
    return __('admin.resources.banners');
  }

  public static function getNavigationGroup(): ?string
  {
    return __('admin.groups.content');
  }

  /**
   * Top-bar search: both translations, so a banner is found in either language.
   *
   * @return array<int, string>
   */
  public static function getGloballySearchableAttributes(): array
  {
    return ['title_en', 'title_ar'];
  }

  public static function getGlobalSearchResultTitle(Model $record): string
  {
    return $record->displayTitle();
  }

  /**
   * The placement tells an admin which slot the matching row came from.
   *
   * @return array<string, string>
   */
  public static function getGlobalSearchResultDetails(Model $record): array
  {
    return [
      __('admin.fields.placement') => __('admin.placements.' . $record->placement),
    ];
  }

  public static function form(Schema $schema): Schema
  {
    return BannerForm::configure($schema);
  }

  public static function table(Table $table): Table
  {
    return BannersTable::configure($table);
  }

  public static function getPages(): array
  {
    return [
      'index' => ListBanners::route('/'),
      'create' => CreateBanner::route('/create'),
      'edit' => EditBanner::route('/{record}/edit'),
    ];
  }
}
