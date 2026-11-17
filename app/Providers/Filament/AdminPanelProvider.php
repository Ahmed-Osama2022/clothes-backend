<?php

namespace App\Providers\Filament;

use App\Http\Middleware\SetPanelLocale;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Component;

class AdminPanelProvider extends PanelProvider
{
  /**
   * Configure the admin panel.
   *
   * The palette mirrors the storefront so the back office and the shop feel
   * like one product: purple #9333ea as the primary colour, slate neutrals and
   * a light-only UI (no dark-mode toggle) while the storefront is light too.
   */
  public function panel(Panel $panel): Panel
  {
    return $panel
      ->default()
      ->id('admin')
      ->path('admin')
      ->login()
      ->brandName('Clothes Shop')
      // Light theme only, matching the storefront.
      ->darkMode(false)
      ->colors([
        // Anchor colours extracted from the storefront build CSS.
        'primary' => Color::hex('#9333ea'),
        'danger' => Color::Rose,
        'success' => Color::Emerald,
        'warning' => Color::Amber,
        'info' => Color::Sky,
        'gray' => Color::Slate,
      ])
      // Let wide tables (orders, variants) use the whole viewport; forms and
      // cards still cap themselves, so nothing stretches awkwardly.
      ->maxContentWidth(Width::Full)
      // On tablets/desktops the sidebar collapses to icons, leaving room for
      // the content; on phones it stays an off-canvas drawer.
      ->sidebarCollapsibleOnDesktop()
      // Language switcher lives in the user menu: EN/AR, persisted in the
      // session; until the admin picks one, APP_LOCALE from .env applies.
      ->userMenuItems([
        'locale' => Action::make('locale')
          ->label(fn(): string => __('admin.language'))
          ->icon('heroicon-o-language')
          ->schema([
            Select::make('locale')
              ->label(__('admin.language'))
              ->options([
                'en' => __('admin.language_en'),
                'ar' => __('admin.language_ar'),
              ])
              ->default(fn(): string => app()->getLocale())
              ->required()
              ->native(false),
          ])
          ->action(function (array $data, Component $livewire): void {
            session()->put(SetPanelLocale::SESSION_KEY, $data['locale']);
            app()->setLocale($data['locale']);

            // Reload the current page so every label re-renders in the new
            // language (Filament also flips the layout direction for Arabic).
            $livewire->redirect(request()->header('Referer') ?? url('/admin'));
          }),
      ])
      ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
      ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
      ->pages([
        Dashboard::class,
      ])
      ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
      ->widgets([
        AccountWidget::class,
      ])
      ->middleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        // Must run after the session starts: the chosen language is stored in it.
        SetPanelLocale::class,
        AuthenticateSession::class,
        ShareErrorsFromSession::class,
        VerifyCsrfToken::class,
        SubstituteBindings::class,
        DisableBladeIconComponents::class,
        DispatchServingFilamentEvent::class,
      ])
      ->authMiddleware([
        Authenticate::class,
      ])
      ->spa();
  }
}
