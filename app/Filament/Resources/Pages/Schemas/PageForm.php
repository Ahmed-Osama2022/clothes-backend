<?php

namespace App\Filament\Resources\Pages\Schemas;

use App\Filament\Components\ImageGallery;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PageForm
{
  /**
   * CMS editor for standalone pages (About, shipping info, …). Content blocks
   * are managed on the page's "Sections" tab once the page exists.
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.details'))
          ->schema([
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
            Toggle::make('is_published')
              ->label(__('admin.fields.is_published'))
              ->default(true),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.english'))
          ->schema([
            TextInput::make('title_en')
              ->label(__('admin.fields.title_en'))
              ->maxLength(255),
            Textarea::make('intro_en')
              ->label(__('admin.fields.intro_en'))
              ->rows(4)
              ->columnSpanFull(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.arabic'))
          ->schema([
            TextInput::make('title_ar')
              ->label(__('admin.fields.title_ar'))
              ->maxLength(255),
            Textarea::make('intro_ar')
              ->label(__('admin.fields.intro_ar'))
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
