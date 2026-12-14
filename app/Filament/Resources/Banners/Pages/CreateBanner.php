<?php

namespace App\Filament\Resources\Banners\Pages;

use App\Filament\Resources\Banners\BannerResource;
use App\Filament\Resources\Banners\Schemas\BannerForm;
use Filament\Resources\Pages\CreateRecord;

class CreateBanner extends CreateRecord
{
  protected static string $resource = BannerResource::class;

  /**
   * Hero slides default to a one-week window when no end date was entered.
   *
   * @param  array<string, mixed>  $data
   * @return array<string, mixed>
   */
  protected function mutateFormDataBeforeCreate(array $data): array
  {
    return BannerForm::withScheduleDefault($data);
  }
}
