<?php

namespace App\Filament\Resources\Pages\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PageInfolist
{
  /**
   * Read-only page preview: both translations, the content blocks in order and
   * the hero/gallery photos.
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.details'))
          ->schema([
            TextEntry::make('slug')
              ->label(__('admin.fields.slug')),
            TextEntry::make('title_en')
              ->label(__('admin.fields.title_en'))
              ->placeholder('-'),
            TextEntry::make('title_ar')
              ->label(__('admin.fields.title_ar'))
              ->placeholder('-'),
            IconEntry::make('is_published')
              ->label(__('admin.fields.is_published'))
              ->boolean(),
            TextEntry::make('sort_order')
              ->label(__('admin.fields.sort_order'))
              ->numeric(),
            TextEntry::make('updated_at')
              ->label(__('admin.fields.updated_at'))
              ->dateTime(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.english'))
          ->schema([
            TextEntry::make('intro_en')
              ->label(__('admin.fields.intro_en'))
              ->placeholder('-')
              ->columnSpanFull(),
          ]),

        Section::make(__('admin.sections.arabic'))
          ->schema([
            TextEntry::make('intro_ar')
              ->label(__('admin.fields.intro_ar'))
              ->placeholder('-')
              ->columnSpanFull(),
          ]),

        Section::make(__('admin.sections.content'))
          ->schema([
            RepeatableEntry::make('sections')
              ->hiddenLabel()
              ->placeholder(__('admin.empty.sections'))
              ->schema([
                TextEntry::make('type')
                  ->label(__('admin.fields.type'))
                  ->badge()
                  ->formatStateUsing(fn (string $state): string => __('admin.types.' . $state)),
                TextEntry::make('heading_en')
                  ->label(__('admin.fields.heading_en'))
                  ->placeholder('-'),
                TextEntry::make('heading_ar')
                  ->label(__('admin.fields.heading_ar'))
                  ->placeholder('-'),
                TextEntry::make('body_en')
                  ->label(__('admin.fields.body_en'))
                  ->placeholder('-')
                  ->columnSpanFull(),
                TextEntry::make('body_ar')
                  ->label(__('admin.fields.body_ar'))
                  ->placeholder('-')
                  ->columnSpanFull(),
                TextEntry::make('value')
                  ->label(__('admin.fields.value'))
                  ->placeholder('-'),
              ])
              ->columns(['default' => 1, 'md' => 2]),
          ]),

        Section::make(__('admin.sections.photos'))
          ->schema([
            RepeatableEntry::make('images')
              ->hiddenLabel()
              ->placeholder(__('admin.empty.photos'))
              ->schema([
                ImageEntry::make('image_url')
                  ->label(__('admin.fields.photo'))
                  ->height(160),
              ])
              ->columns(['default' => 1, 'md' => 3]),
          ]),
      ]);
  }
}
