<?php

namespace App\Filament\Resources\ProductVariants\Schemas;

use App\Filament\Components\ImageGallery;
use App\Filament\Support\Money;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductVariantForm
{
  /**
   * Standalone variant page (global list → edit).
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema->components(self::fields());
  }

  /**
   * Fields shared by the standalone resource and the product's "Variants"
   * relation manager.
   *
   * The product select is skipped inside the relation manager because the
   * parent product is already known there, which also prevents moving a
   * variant to another product by accident.
   *
   * @return array<int, \Filament\Schemas\Components\Component>
   */
  public static function fields(bool $withProduct = true): array
  {
    return [
      Section::make(__('admin.sections.options'))
        ->schema(array_filter([
            $withProduct
              ? Select::make('product_id')
              ->label(__('admin.fields.product'))
              ->relationship('product', 'name')
              ->searchable()
              ->preload()
              ->required()
              : null,
            TextInput::make('size')
              ->label(__('admin.fields.size'))
              ->datalist(['XS', 'S', 'M', 'L', 'XL', 'XXL'])
              ->maxLength(255),
            TextInput::make('color_en')
              ->label(__('admin.fields.color_en'))
              ->maxLength(255),
            TextInput::make('color_ar')
              ->label(__('admin.fields.color_ar'))
              ->maxLength(255),
            ColorPicker::make('color_hex')
              ->label(__('admin.fields.color_hex')),
          ]))
        ->columns(['default' => 1, 'md' => 2]),

      Section::make(__('admin.sections.pricing'))
        ->schema([
          TextInput::make('sku')
            ->label(__('admin.fields.sku'))
            ->helperText(__('admin.helpers.sku'))
            ->maxLength(255)
            ->unique(ignoreRecord: true),
          TextInput::make('price')
            ->label(__('admin.fields.price'))
            ->helperText(__('admin.helpers.price'))
            ->numeric()
            ->minValue(0)
            ->prefix(Money::symbol()),
          TextInput::make('quantity')
            ->label(__('admin.fields.quantity'))
            ->numeric()
            ->integer()
            ->minValue(0)
            ->default(0)
            ->required(),
          TextInput::make('sort_order')
            ->label(__('admin.fields.sort_order'))
            ->numeric()
            ->default(0)
            ->required(),
          Toggle::make('is_active')
            ->label(__('admin.fields.is_active'))
            ->default(true),
        ])
        ->columns(['default' => 1, 'md' => 2]),

        // One row per photo of this size/color; the /colors endpoint groups
        // these rows back into one gallery per color.
      Section::make(__('admin.sections.photos'))
        ->schema([
          ImageGallery::make(),
        ]),
    ];
  }
}
