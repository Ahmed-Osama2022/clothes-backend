<?php

namespace App\Filament\Resources\Banners\Pages;

use App\Filament\Resources\Banners\BannerResource;
use App\Filament\Resources\Banners\Schemas\BannerForm;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditBanner extends EditRecord
{
  protected static string $resource = BannerResource::class;

  /**
   * Show the one-week default in the end-date field before the admin saves.
   *
   * Without this, a hero slide with no end date opens with an empty picker and
   * only gets its end date after pressing Save — the admin never sees the value
   * they are about to store. Prefilling uses the same helper as the save hook,
   * so what is displayed is exactly what will be written. Nothing is persisted
   * here; the record still has `ends_at = null` until Save is pressed.
   *
   * @param  array<string, mixed>  $data
   * @return array<string, mixed>
   */
  protected function mutateFormDataBeforeFill(array $data): array
  {
    return BannerForm::withScheduleDefault($data);
  }

  /**
   * Same one-week default as the create page: when a hero slide is saved with
   * no end date, it ends a week after `starts_at` (or from this edit date).
   *
   * @param  array<string, mixed>  $data
   * @return array<string, mixed>
   */
  protected function mutateFormDataBeforeSave(array $data): array
  {
    return BannerForm::withScheduleDefault($data);
  }

  protected function getHeaderActions(): array
  {
    return [
      DeleteAction::make(),
    ];
  }
}
