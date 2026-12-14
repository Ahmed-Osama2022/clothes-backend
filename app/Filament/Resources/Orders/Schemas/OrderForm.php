<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Filament\Support\Money;
use App\Filament\Support\OrderStatus;
use App\Models\Order;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrderForm
{
  /**
   * Admin edits are limited to the order status: the customer, the amount
   * breakdown and the totals are written by the checkout endpoint (or by the
   * shipping rates the customer chose), so they stay read-only here.
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.status'))
          ->schema([
            TextEntry::make('number')
              ->label(__('admin.fields.number'))
              ->state(fn (?Order $record): string => (string) ($record?->number ?? '-')),
            Select::make('user_id')
              ->label(__('admin.fields.customer'))
              ->relationship('user', 'name')
              ->searchable()
              ->preload()
              ->disabled()
              ->dehydrated(false),
            // The same coloured badge the list and the order page show, so the
            // colour language is identical wherever staff lands. The select
            // below is the editable value being saved.
            TextEntry::make('current_status')
              ->label(__('admin.fields.current_status'))
              ->badge()
              ->state(fn (?Order $record): ?string => $record?->status)
              ->formatStateUsing(fn (string $state): string => OrderStatus::label($state))
              ->color(fn (string $state): string => OrderStatus::color($state))
              ->placeholder('-'),
            Select::make('status')
              ->label(__('admin.fields.status'))
              ->options(self::statusOptions())
              ->required()
              ->native(false),
            TextEntry::make('subtotal')
              ->label(__('admin.fields.subtotal'))
              ->state(fn (?Order $record): ?string => Money::format($record?->subtotal)),
            TextEntry::make('shipping_label')
              ->label(__('admin.fields.shipping_zone'))
              ->state(fn (?Order $record): string => $record
                ? (string) (app()->getLocale() === 'ar'
                  ? ($record->shipping_label_ar ?: $record->shipping_label_en)
                  : ($record->shipping_label_en ?: $record->shipping_label_ar))
                : '-'),
            TextEntry::make('shipping_amount')
              ->label(__('admin.fields.shipping_amount'))
              ->state(fn (?Order $record): ?string => Money::format($record?->shipping_amount)),
            TextEntry::make('discount_amount')
              ->label(__('admin.fields.discount_amount'))
              ->state(fn (?Order $record): ?string => Money::format($record?->discount_amount)),
            TextEntry::make('total_amount')
              ->label(__('admin.fields.total_amount'))
              ->state(fn (?Order $record): ?string => Money::format($record?->total_amount)),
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
    // One definition of the label/colour pair for the whole panel.
    return OrderStatus::options();
  }
}
