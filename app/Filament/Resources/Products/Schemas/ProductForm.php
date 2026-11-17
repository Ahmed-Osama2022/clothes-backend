<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Components\ImageGallery;
use App\Filament\Support\Money;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductForm
{
  /**
   * Product editor. Variants are managed from the product's "Variants" tab
   * (relation manager) after the product exists — that is where each color
   * gets its own photo gallery.
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.details'))
          ->schema([
            Select::make('category_id')
              ->label(__('admin.fields.category'))
              ->relationship('category', 'name')
              ->searchable()
              ->preload()
              ->required()
              // Create a missing section without leaving the product form.
              ->createOptionForm([
                TextInput::make('name')
                  ->label(__('admin.fields.name'))
                  ->required()
                  ->maxLength(255),
                TextInput::make('slug')
                  ->label(__('admin.fields.slug'))
                  ->helperText(__('admin.helpers.slug'))
                  ->maxLength(255),
              ]),
            TextInput::make('name')
              ->label(__('admin.fields.name'))
              ->required()
              ->maxLength(255),
            TextInput::make('slug')
              ->label(__('admin.fields.slug'))
              ->helperText(__('admin.helpers.slug'))
              ->maxLength(255)
              ->unique(ignoreRecord: true),
            TextInput::make('price')
              ->label(__('admin.fields.price'))
              ->numeric()
              ->minValue(0)
              ->prefix(Money::symbol())
              ->required(),
            TextInput::make('sort_order')
              ->label(__('admin.fields.sort_order'))
              ->numeric()
              ->default(0)
              ->required(),
            Toggle::make('is_featured')
              ->label(__('admin.fields.is_featured'))
              ->default(false),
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
