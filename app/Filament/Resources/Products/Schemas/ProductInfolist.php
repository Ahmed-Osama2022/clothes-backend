<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Support\Money;
use Filament\Infolists\Components\ColorEntry;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductInfolist
{
  /**
   * Read-only product page: header data, both translations, the product
   * gallery and a summary of every sellable variant.
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.details'))
          ->schema([
            TextEntry::make('name')
              ->label(__('admin.fields.name')),
            TextEntry::make('category.name')
              ->label(__('admin.fields.category'))
              ->badge(),
            TextEntry::make('slug')
              ->label(__('admin.fields.slug')),
            TextEntry::make('price')
              ->label(__('admin.fields.price'))
              ->formatStateUsing(fn ($state): ?string => Money::format($state)),
            IconEntry::make('is_featured')
              ->label(__('admin.fields.is_featured'))
              ->boolean(),
            TextEntry::make('sort_order')
              ->label(__('admin.fields.sort_order'))
              ->numeric(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.english'))
          ->schema([
            TextEntry::make('title_en')
              ->label(__('admin.fields.title_en'))
              ->placeholder('-'),
            TextEntry::make('description_en')
              ->label(__('admin.fields.description_en'))
              ->placeholder('-')
              ->columnSpanFull(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.arabic'))
          ->schema([
            TextEntry::make('title_ar')
              ->label(__('admin.fields.title_ar'))
              ->placeholder('-'),
            TextEntry::make('description_ar')
              ->label(__('admin.fields.description_ar'))
              ->placeholder('-')
              ->columnSpanFull(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.photos'))
          ->schema([
            RepeatableEntry::make('images')
              ->hiddenLabel()
              ->placeholder(__('admin.empty.photos'))
              ->schema([
                ImageEntry::make('image_url')
                  ->label(__('admin.fields.photo'))
                  ->height(160),
              ])
              ->columns(['default' => 1, 'md' => 3]),
          ]),

        Section::make(__('admin.sections.options'))
          ->schema([
            RepeatableEntry::make('variants')
              ->hiddenLabel()
              ->placeholder(__('admin.empty.variants'))
              ->schema([
                ColorEntry::make('color_hex')
                  ->label(__('admin.fields.color_hex')),
                TextEntry::make('color_en')
                  ->label(__('admin.fields.color_en')),
                TextEntry::make('size')
                  ->label(__('admin.fields.size'))
                  ->badge(),
                TextEntry::make('sku')
                  ->label(__('admin.fields.sku'))
                  ->copyable(),
                TextEntry::make('price')
                  ->label(__('admin.fields.price'))
                  ->formatStateUsing(fn ($state): ?string => Money::format($state))
                  ->placeholder('-'),
                TextEntry::make('quantity')
                  ->label(__('admin.fields.quantity'))
                  ->numeric(),
                IconEntry::make('is_active')
                  ->label(__('admin.fields.is_active'))
                  ->boolean(),
              ])
              ->columns(['default' => 1, 'md' => 3, 'xl' => 4]),
          ]),
      ]);
  }
}
