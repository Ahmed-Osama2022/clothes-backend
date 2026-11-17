<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Filament\Support\Money;
use App\Models\Order;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrderForm
{
  /**
   * Admin edits are limited to the order status: the customer and the total are
   * written by the checkout endpoint, so they stay read-only here.
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.status'))
          ->schema([
            Select::make('user_id')
              ->label(__('admin.fields.customer'))
              ->relationship('user', 'name')
              ->searchable()
              ->preload()
              ->disabled()
              ->dehydrated(false),
            Select::make('status')
              ->label(__('admin.fields.status'))
              ->options(self::statusOptions())
              ->required()
              ->native(false),
            TextInput::make('total_amount')
              ->label(__('admin.fields.total_amount'))
              ->numeric()
              ->prefix(Money::symbol())
              ->disabled()
              ->dehydrated(false),
          ])
          ->columns(['default' => 1, 'md' => 3]),
      ]);
  }

  /**
   * Status choices keyed by the enum values stored in the database, labelled
   * in the active panel language.
   *
   * @return array<string, string>
   */
  public static function statusOptions(): array
  {
    $options = [];

    foreach (Order::STATUSES as $status) {
      $options[$status] = __('admin.statuses.' . $status);
    }

    return $options;
  }
}
