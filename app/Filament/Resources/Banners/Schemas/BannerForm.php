<?php

namespace App\Filament\Resources\Banners\Schemas;

use App\Models\Banner;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class BannerForm
{
  /**
   * Banner editor: slot + schedule, both translations, CTA and optional image.
   *
   * Editing a banner changes the storefront on the next API request — no
   * deploy and no frontend copy to keep in sync.
   */
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make(__('admin.sections.details'))
          ->schema([
            Select::make('placement')
              ->label(__('admin.fields.placement'))
              ->options(self::placementOptions())
              ->required()
              // Live so the hero-only fields appear as soon as it is picked.
              ->live()
              ->native(false),
            TextInput::make('sort_order')
              ->label(__('admin.fields.sort_order'))
              ->numeric()
              ->default(0)
              ->required(),
            Toggle::make('is_active')
              ->label(__('admin.fields.is_active'))
              ->default(true),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        // Schedule is separated so the quick-fill buttons sit next to the dates
        // they change. Clicking a button only fills the fields; the admin still
        // presses Save, exactly like a manual edit.
        Section::make(__('admin.sections.schedule'))
          ->description(__('admin.helpers.banner_schedule'))
          ->afterHeader([
            Action::make('schedule_one_week')
              ->label(__('admin.buttons.one_week'))
              ->icon(Heroicon::OutlinedCalendarDays)
              ->color('gray')
              ->button()
              ->size(Size::Small)
              ->action(function (Set $set): void {
                $set('starts_at', now());
                $set('ends_at', now()->addWeek());
              }),
            Action::make('schedule_two_weeks')
              ->label(__('admin.buttons.two_weeks'))
              ->color('gray')
              ->button()
              ->size(Size::Small)
              ->action(function (Set $set): void {
                $set('starts_at', now());
                $set('ends_at', now()->addWeeks(2));
              }),
            Action::make('schedule_one_month')
              ->label(__('admin.buttons.one_month'))
              ->color('gray')
              ->button()
              ->size(Size::Small)
              ->action(function (Set $set): void {
                $set('starts_at', now());
                $set('ends_at', now()->addMonth());
              }),
            Action::make('schedule_clear')
              ->label(__('admin.buttons.clear_dates'))
              ->color('danger')
              ->button()
              ->size(Size::Small)
              ->action(function (Set $set): void {
                $set('starts_at', null);
                $set('ends_at', null);
              }),
          ])
          ->schema([
            DateTimePicker::make('starts_at')
              ->label(__('admin.fields.starts_at'))
              ->seconds(false)
              ->nullable(),
            DateTimePicker::make('ends_at')
              ->label(__('admin.fields.ends_at'))
              ->helperText(__('admin.helpers.banner_ends_at'))
              ->seconds(false)
              ->after('starts_at')
              ->nullable(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.english'))
          ->schema([
            TextInput::make('eyebrow_en')
              ->label(__('admin.fields.eyebrow_en'))
              ->helperText(__('admin.helpers.banner_eyebrow'))
              ->maxLength(255),
            TextInput::make('title_en')
              ->label(__('admin.fields.title_en'))
              ->helperText(__('admin.helpers.banner_title'))
              ->required()
              ->maxLength(255),
            Textarea::make('subtitle_en')
              ->label(__('admin.fields.subtitle_en'))
              ->rows(3)
              ->columnSpanFull(),
            TextInput::make('cta_label_en')
              ->label(__('admin.fields.cta_label_en'))
              ->maxLength(255),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.arabic'))
          ->schema([
            TextInput::make('eyebrow_ar')
              ->label(__('admin.fields.eyebrow_ar'))
              ->maxLength(255),
            TextInput::make('title_ar')
              ->label(__('admin.fields.title_ar'))
              ->helperText(__('admin.helpers.banner_title'))
              ->required()
              ->maxLength(255),
            Textarea::make('subtitle_ar')
              ->label(__('admin.fields.subtitle_ar'))
              ->rows(3)
              ->columnSpanFull(),
            TextInput::make('cta_label_ar')
              ->label(__('admin.fields.cta_label_ar'))
              ->maxLength(255),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        // Hero slider extras. Each row with placement "hero" is one slide; add
        // more rows (and reorder them) to add or reorder slides.
        Section::make(__('admin.sections.hero_slide'))
          ->description(__('admin.helpers.banner_hero'))
          ->visible(fn (Get $get): bool => $get('placement') === 'hero')
          ->schema([
            TextInput::make('accent_en')
              ->label(__('admin.fields.accent_en'))
              ->maxLength(255),
            TextInput::make('accent_ar')
              ->label(__('admin.fields.accent_ar'))
              ->maxLength(255),
            TextInput::make('tag_en')
              ->label(__('admin.fields.tag_en'))
              ->maxLength(255),
            TextInput::make('tag_ar')
              ->label(__('admin.fields.tag_ar'))
              ->maxLength(255),
            TextInput::make('price_label_en')
              ->label(__('admin.fields.price_label_en'))
              ->maxLength(255),
            TextInput::make('price_label_ar')
              ->label(__('admin.fields.price_label_ar'))
              ->maxLength(255),
            TextInput::make('discount_label_en')
              ->label(__('admin.fields.discount_label_en'))
              ->helperText(__('admin.helpers.banner_discount'))
              ->maxLength(255),
            TextInput::make('discount_label_ar')
              ->label(__('admin.fields.discount_label_ar'))
              ->maxLength(255),
            TextInput::make('pill_en')
              ->label(__('admin.fields.pill_en'))
              ->maxLength(255),
            TextInput::make('pill_ar')
              ->label(__('admin.fields.pill_ar'))
              ->maxLength(255),
            TextInput::make('secondary_cta_label_en')
              ->label(__('admin.fields.secondary_cta_label_en'))
              ->maxLength(255),
            TextInput::make('secondary_cta_label_ar')
              ->label(__('admin.fields.secondary_cta_label_ar'))
              ->maxLength(255),
            TextInput::make('secondary_cta_url')
              ->label(__('admin.fields.secondary_cta_url'))
              ->helperText(__('admin.helpers.cta_url'))
              ->maxLength(255)
              ->columnSpanFull(),
          ])
          ->columns(['default' => 1, 'md' => 2]),

        Section::make(__('admin.sections.media'))
          ->schema([
            FileUpload::make('image_url')
              ->label(__('admin.fields.image'))
              ->helperText(__('admin.helpers.banner_image'))
              ->image()
              ->disk('public')
              ->directory('shop/banners')
              ->visibility('public')
              // Seeded rows may hold a full URL, which the disk cannot stat.
              ->fetchFileInformation(false)
              ->getUploadedFileUsing(fn (string $file): array => [
                'name' => basename(parse_url($file, PHP_URL_PATH) ?: $file),
                'size' => 0,
                'type' => null,
                'url' => self::imageUrl($file),
              ])
              ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => $file->store('shop/banners', 'public'))
              ->columnSpanFull(),
            TextInput::make('cta_url')
              ->label(__('admin.fields.cta_url'))
              ->helperText(__('admin.helpers.cta_url'))
              ->maxLength(255)
              ->columnSpanFull(),
          ]),
      ]);
  }

  /**
   * Default a hero slide to a one-week campaign when the admin leaves the end
   * date empty.
   *
   * Hero slides are temporary campaigns, so "no end date" is almost always a
   * forgotten field rather than "run forever". The window starts from
   * `starts_at` when it is set (a scheduled campaign), otherwise from the
   * moment the record is saved (the edit page date). Other placements are left
   * untouched: the announcement strip is permanent by design.
   *
   * Called from CreateBanner/EditBanner, so it affects both the panel and
   * anything else that saves through Filament.
   *
   * @param  array<string, mixed>  $data
   * @return array<string, mixed>
   */
  public static function withScheduleDefault(array $data): array
  {
    if (($data['placement'] ?? null) !== 'hero' || filled($data['ends_at'] ?? null)) {
      return $data;
    }

    $data['ends_at'] = filled($data['starts_at'] ?? null)
      ? Carbon::parse($data['starts_at'])->addWeek()
      : now()->addWeek();

    return $data;
  }

  /**
   * Placement machine names mapped to their translated labels.
   *
   * @return array<string, string>
   */
  private static function placementOptions(): array
  {
    $options = [];

    foreach (Banner::PLACEMENTS as $placement) {
      $options[$placement] = __('admin.placements.' . $placement);
    }

    return $options;
  }

  /**
   * Resolve a stored value (URL or public-disk path) for the upload preview.
   */
  private static function imageUrl(string $file): string
  {
    if (Str::startsWith($file, ['http://', 'https://', '//'])) {
      return $file;
    }

    return Storage::disk('public')->url($file);
  }
}
