<?php

namespace App\Filament\Resources\Pages\RelationManagers;

use App\Models\PageSection;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SectionsRelationManager extends RelationManager
{
  protected static string $relationship = 'sections';

  /**
   * The building blocks of a page. `type` decides how the API groups the row
   * (text, stats, contact, social), so it is chosen from a fixed list.
   */
  public static function getTitle(Model $ownerRecord, string $pageClass): string
  {
    return __('admin.resources.sections');
  }

  public function form(Schema $schema): Schema
  {
    return $schema
      ->components([
        Select::make('type')
          ->label(__('admin.fields.type'))
          ->options(self::typeOptions())
          ->default('text')
          ->required()
          ->native(false)
          ->helperText(__('admin.helpers.section_type')),
        TextInput::make('heading_en')
          ->label(__('admin.fields.heading_en'))
          ->maxLength(255),
        TextInput::make('heading_ar')
          ->label(__('admin.fields.heading_ar'))
          ->maxLength(255),
        Textarea::make('body_en')
          ->label(__('admin.fields.body_en'))
          ->rows(3)
          ->columnSpanFull(),
        Textarea::make('body_ar')
          ->label(__('admin.fields.body_ar'))
          ->rows(3)
          ->columnSpanFull(),
        TextInput::make('value')
          ->label(__('admin.fields.value'))
          ->maxLength(255),
        TextInput::make('sort_order')
          ->label(__('admin.fields.sort_order'))
          ->numeric()
          ->default(0)
          ->required(),
      ])
      ->columns(['default' => 1, 'md' => 2]);
  }

  public function table(Table $table): Table
  {
    return $table
      ->defaultSort('sort_order')
      ->reorderable('sort_order')
      ->columns([
        TextColumn::make('type')
          ->label(__('admin.fields.type'))
          ->badge()
          ->formatStateUsing(fn (string $state): string => __('admin.types.' . $state))
          ->color(fn (string $state): string => match ($state) {
            'text' => 'gray',
            'stats' => 'info',
            'contact' => 'success',
            'social' => 'primary',
            default => 'gray',
          }),
        TextColumn::make('heading_en')
          ->label(__('admin.fields.heading_en'))
          ->searchable(),
        TextColumn::make('heading_ar')
          ->label(__('admin.fields.heading_ar'))
          ->searchable()
          ->toggleable(),
        TextColumn::make('value')
          ->label(__('admin.fields.value'))
          ->toggleable(),
        TextColumn::make('sort_order')
          ->label(__('admin.fields.sort_order'))
          ->numeric(),
      ])
      ->headerActions([
        CreateAction::make()
          ->label(__('admin.resources.section')),
      ])
      ->recordActions([
        EditAction::make(),
        DeleteAction::make(),
      ])
      ->emptyStateHeading(__('admin.empty.sections'));
  }

  /**
   * Block kind choices labelled in the panel language.
   *
   * @return array<string, string>
   */
  protected static function typeOptions(): array
  {
    $options = [];

    foreach (PageSection::TYPES as $type) {
      $options[$type] = __('admin.types.' . $type);
    }

    return $options;
  }
}
