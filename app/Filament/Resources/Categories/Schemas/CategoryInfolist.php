<?php

namespace App\Filament\Resources\Categories\Schemas;

use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CategoryInfolist
{
  /**
   * Read-only view of a category, including both translations and its gallery.
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.details'))
          ->schema([
            TextEntry::make('name')
              ->label(__('admin.fields.name')),
            TextEntry::make('slug')
              ->label(__('admin.fields.slug')),
            TextEntry::make('sort_order')
              ->label(__('admin.fields.sort_order'))
              ->numeric(),
            TextEntry::make('created_at')
              ->label(__('admin.fields.created_at'))
              ->dateTime(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.english'))
          ->schema([
            TextEntry::make('title_en')
              ->label(__('admin.fields.title_en'))
              ->placeholder('-'),
            TextEntry::make('description_en')
              ->label(__('admin.fields.description_en'))
              ->placeholder('-')
              ->columnSpanFull(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.arabic'))
          ->schema([
            TextEntry::make('title_ar')
              ->label(__('admin.fields.title_ar'))
              ->placeholder('-'),
            TextEntry::make('description_ar')
              ->label(__('admin.fields.description_ar'))
              ->placeholder('-')
              ->columnSpanFull(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.photos'))
          ->schema([
            RepeatableEntry::make('images')
              ->hiddenLabel()
              ->placeholder(__('admin.empty.photos'))
              ->schema([
                ImageEntry::make('image_url')
                  ->label(__('admin.fields.photo'))
                  ->height(160),
                TextEntry::make('sort_order')
                  ->label(__('admin.fields.sort_order')),
              ])
              ->columns(['default' => 1, 'md' => 3]),
          ]),
      ]);
  }
}
