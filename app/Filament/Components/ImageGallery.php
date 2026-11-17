<?php

namespace App\Filament\Components;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The photo editor shared by categories, products, variants and pages.
 *
 * Photos are polymorphic `images` rows (`image_url` + `sort_order`), so a
 * relationship repeater gives each owner its own gallery without a new table:
 * one repeater item = one row. Reordering the rows rewrites `sort_order`, which
 * is the order the API returns.
 *
 * `image_url` accepts both shapes the project stores:
 * - an absolute URL (seeded Unsplash photos) — shown as-is;
 * - a path on the `public` disk (admin uploads) — resolved through Storage.
 */
class ImageGallery
{
  /**
   * Build the gallery repeater for a model's images relation.
   */
  public static function make(string $relationship = 'images'): Repeater
  {
    return Repeater::make($relationship)
      ->relationship()
      ->label(__('admin.fields.photos'))
      ->addActionLabel(__('admin.fields.photo'))
      ->schema([
        FileUpload::make('image_url')
          ->label(__('admin.fields.photo'))
          ->image()
          ->disk('public')
          ->directory('shop/uploads')
          ->visibility('public')
          // State can be a full URL, which the disk cannot stat, so skip the
          // existence probe and resolve previews in getUploadedFileUsing().
          ->fetchFileInformation(false)
          ->getUploadedFileUsing(fn (string $file): array => [
            'name' => basename(parse_url($file, PHP_URL_PATH) ?: $file),
            'size' => 0,
            'type' => null,
            'url' => self::url($file),
          ])
          // Store the disk path; the Image accessor turns it into a URL when
          // the API serializes the row.
          ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => $file->store('shop/uploads', 'public'))
          ->required(),
        TextInput::make('sort_order')
          ->label(__('admin.fields.sort_order'))
          ->numeric()
          ->default(0),
      ])
      ->columns(['default' => 1, 'md' => 3])
      ->itemLabel(fn (array $state): ?string => filled($state['image_url'] ?? null)
        ? basename(parse_url($state['image_url'], PHP_URL_PATH) ?: $state['image_url'])
        : null)
      ->collapsible()
      ->collapsed()
      ->cloneable(false)
      ->reorderable()
      ->orderColumn('sort_order')
      ->defaultItems(0)
      ->columnSpanFull();
  }

  /**
   * Resolve a stored value (URL or public-disk path) to a browsable URL.
   */
  private static function url(string $file): string
  {
    if (Str::startsWith($file, ['http://', 'https://', '//'])) {
      return $file;
    }

    return Storage::disk('public')->url($file);
  }
}
