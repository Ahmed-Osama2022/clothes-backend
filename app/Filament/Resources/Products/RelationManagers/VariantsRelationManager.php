<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\ProductVariants\Schemas\ProductVariantForm;
use App\Filament\Support\Money;
use App\Models\ProductVariant;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class VariantsRelationManager extends RelationManager
{
  protected static string $relationship = 'variants';

  /**
   * The product page's "Variants" tab: every size/color row with its stock and
   * its own photo gallery, which is the entry point for attaching photos to a
   * color.
   */
  public static function getTitle(Model $ownerRecord, string $pageClass): string
  {
    return __('admin.resources.variants');
  }

  /**
   * Same fields as the standalone resource, minus the (already known) product.
   */
  public function form(Schema $schema): Schema
  {
    return $schema->components(ProductVariantForm::fields(withProduct: false));
  }

  public function table(Table $table): Table
  {
    return $table
      ->defaultSort('sort_order')
      ->reorderable('sort_order')
      ->columns([
        ColorColumn::make('color_hex')
          ->label(__('admin.fields.color_hex')),
        TextColumn::make('color_en')
          ->label(__('admin.fields.color_en'))
          ->searchable(),
        TextColumn::make('size')
          ->label(__('admin.fields.size'))
          ->badge()
          ->sortable(),
        TextColumn::make('sku')
          ->label(__('admin.fields.sku'))
          ->searchable()
          ->copyable(),
        TextColumn::make('price')
          ->label(__('admin.fields.price'))
          ->formatStateUsing(fn ($state): ?string => Money::format($state))
          ->placeholder('-'),
        TextColumn::make('quantity')
          ->label(__('admin.fields.quantity'))
          ->badge()
          ->color(fn (ProductVariant $record): string => $record->quantity > 0 ? 'success' : 'danger')
          ->sortable(),
        ToggleColumn::make('is_active')
          ->label(__('admin.fields.is_active')),
        TextColumn::make('images_count')
          ->label(__('admin.fields.photos'))
          ->counts('images')
          ->badge()
          ->toggleable(),
      ])
      ->headerActions([
        CreateAction::make()
          ->label(__('admin.resources.variant')),
      ])
      ->recordActions([
        EditAction::make(),
        DeleteAction::make(),
      ])
      ->emptyStateHeading(__('admin.empty.variants'))
      ->emptyStateDescription(fn (): string => $this->isReadOnly()
        ? __('admin.helpers.variants_empty_view')
        : __('admin.helpers.variants_empty'))
      // Without an empty-state action the admin only saw Filament's default
      // "Create a product variant to get started." copy and had no button on
      // the view page (view pages keep relation managers read-only).
      ->emptyStateActions([
        CreateAction::make('create_variant')
          ->label(__('admin.buttons.add_variant'))
          ->icon(Heroicon::OutlinedPlus)
          ->visible(fn (): bool => ! $this->isReadOnly()),
        Action::make('edit_product')
          ->label(__('admin.buttons.edit_product'))
          ->icon(Heroicon::OutlinedPencilSquare)
          ->url(fn (): string => ProductResource::getUrl('edit', ['record' => $this->getOwnerRecord()]))
          ->visible(fn (): bool => $this->isReadOnly()),
      ]);
  }
}
