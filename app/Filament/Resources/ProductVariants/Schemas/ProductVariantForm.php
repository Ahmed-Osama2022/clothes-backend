<?php

namespace App\Filament\Resources\ProductVariants\Schemas;

use App\Filament\Components\ImageGallery;
use App\Filament\Support\Money;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;
use Livewire\Component;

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
            // size/color_en/color_ar are NOT NULL in the database and identify
            // the variant, so they must be filled in — leaving them empty used
            // to blow up on insert with a raw SQL constraint error.
            TextInput::make('size')
              ->label(__('admin.fields.size'))
              ->helperText(__('admin.helpers.variant_options'))
              ->datalist(['XS', 'S', 'M', 'L', 'XL', 'XXL'])
              ->maxLength(255)
              ->trim()
              ->required()
              // A product can only sell one row per size+color combination
              // (unique index on product_id, size, color_en). Catch duplicates
              // here so the admin gets a readable message instead of a 500.
              ->unique(
                table: 'product_variants',
                column: 'size',
                ignoreRecord: true,
                modifyRuleUsing: function (Unique $rule, Component $livewire, Get $get): Unique {
                  // The relation manager has no product field: the parent
                  // product on the page is the one being edited.
                  $productId = $livewire instanceof RelationManager
                    ? $livewire->getOwnerRecord()->getKey()
                    : $get('product_id');

                  // A blank color still validates as required; the lookup then
                  // matches nothing, which keeps the messages non-contradictory.
                  return $rule
                    ->where('product_id', $productId)
                    ->where('color_en', (string) $get('color_en'));
                },
              )
              ->validationMessages([
                'unique' => __('admin.validation.variant_duplicate'),
              ]),
            TextInput::make('color_en')
              ->label(__('admin.fields.color_en'))
              ->maxLength(255)
              ->trim()
              ->required(),
            TextInput::make('color_ar')
              ->label(__('admin.fields.color_ar'))
              ->maxLength(255)
              ->trim()
              ->required(),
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
