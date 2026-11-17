<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Filament\Components\ImageGallery;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CategoryForm
{
  /**
   * Category editor: identity + slug, both translations, then the tile/gallery
   * photos. Sections stack on phones and sit side by side from `md` up.
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.details'))
          ->schema([
            TextInput::make('name')
              ->label(__('admin.fields.name'))
              ->required()
              ->maxLength(255),
            TextInput::make('slug')
              ->label(__('admin.fields.slug'))
              ->helperText(__('admin.helpers.slug'))
              ->maxLength(255)
              ->unique(ignoreRecord: true),
            TextInput::make('sort_order')
              ->label(__('admin.fields.sort_order'))
              ->numeric()
              ->default(0)
              ->required(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.english'))
          ->schema([
            TextInput::make('title_en')
              ->label(__('admin.fields.title_en'))
              ->maxLength(255),
            Textarea::make('description_en')
              ->label(__('admin.fields.description_en'))
              ->rows(4)
              ->columnSpanFull(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.arabic'))
          ->schema([
            TextInput::make('title_ar')
              ->label(__('admin.fields.title_ar'))
              ->maxLength(255),
            Textarea::make('description_ar')
              ->label(__('admin.fields.description_ar'))
              ->rows(4)
              ->columnSpanFull(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.photos'))
          ->schema([
            ImageGallery::make(),
          ]),
      ]);
  }
}
