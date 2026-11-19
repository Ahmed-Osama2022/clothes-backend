<?php

namespace App\Filament\Resources\ShippingZones\Schemas;

use App\Filament\Support\Money;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ShippingZoneForm
{
  /**
   * Rate editor. The admin changes the policy here; orders keep the amount they
   * were charged, so editing a zone never rewrites past orders.
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.details'))
          ->schema([
            TextInput::make('name_en')
              ->label(__('admin.fields.title_en'))
              ->required()
              ->maxLength(255),
            TextInput::make('name_ar')
              ->label(__('admin.fields.title_ar'))
              ->required()
              ->maxLength(255),
            TextInput::make('fee')
              ->label(__('admin.fields.shipping_amount'))
              ->numeric()
              ->minValue(0)
              ->step(0.01)
              ->prefix(Money::symbol())
              ->required(),
            TextInput::make('free_over')
              ->label(__('admin.fields.free_over'))
              ->helperText(__('admin.helpers.free_over'))
              ->numeric()
              ->minValue(0)
              ->step(0.01)
              ->prefix(Money::symbol())
              ->nullable(),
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
      ]);
  }
}
