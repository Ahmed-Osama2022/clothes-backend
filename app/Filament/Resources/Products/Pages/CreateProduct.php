<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
  protected static string $resource = ProductResource::class;

  /**
   * Skip the read-only view page after creation.
   *
   * Filament sends the admin to the view page by default, where relation
   * managers are read-only — so the variants tab showed an empty state with no
   * way to add one. The edit page is where variants (and their photos) are
   * created, so that is the page the admin needs next.
   */
  protected function getRedirectUrl(): string
  {
    return ProductResource::getUrl('edit', ['record' => $this->getRecord()]);
  }
}
