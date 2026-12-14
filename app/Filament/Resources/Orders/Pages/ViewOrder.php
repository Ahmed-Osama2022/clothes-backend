<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\Actions\OrderStatusActions;
use App\Filament\Resources\Orders\OrderResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewOrder extends ViewRecord
{
  protected static string $resource = OrderResource::class;

  protected function getHeaderActions(): array
  {
    return [
      // Fulfilment shortcut: moving an order to the next status no longer means
      // opening the edit page (which only exposes that one field). Same menu as
      // the list rows, applied in place on this page.
      OrderStatusActions::header(),
      EditAction::make(),
    ];
  }
}
