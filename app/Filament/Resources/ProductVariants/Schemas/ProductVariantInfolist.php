<?php

namespace App\Filament\Resources\ProductVariants\Schemas;

use App\Filament\Support\Money;
use Filament\Infolists\Components\ColorEntry;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductVariantInfolist
{
  /**
   * Read-only variant card: which product/size/color it is, stock and photos.
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.options'))
          ->schema([
            TextEntry::make('product.name')
              ->label(__('admin.fields.product')),
            TextEntry::make('size')
              ->label(__('admin.fields.size'))
              ->badge(),
            TextEntry::make('color_en')
              ->label(__('admin.fields.color_en')),
            TextEntry::make('color_ar')
              ->label(__('admin.fields.color_ar')),
            ColorEntry::make('color_hex')
              ->label(__('admin.fields.color_hex')),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.pricing'))
          ->schema([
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
            TextEntry::make('sort_order')
              ->label(__('admin.fields.sort_order'))
              ->numeric(),
            IconEntry::make('is_active')
              ->label(__('admin.fields.is_active'))
              ->boolean(),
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
                TextEntry::make('sort_order')
                  ->label(__('admin.fields.sort_order')),
              ])
              ->columns(['default' => 1, 'md' => 3]),
          ]),
      ]);
  }
}
