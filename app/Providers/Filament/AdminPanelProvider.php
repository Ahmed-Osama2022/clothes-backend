<?php

namespace App\Providers\Filament;

use App\Http\Controllers\Admin\SwitchPanelLocaleController;
use App\Http\Middleware\SetPanelLocale;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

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
      ->darkMode(true)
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
      // Language switch: one click on a circle beside the avatar that shows
      // the other language's code (EN <-> AR). No dialog, no select. The POST
      // route lives inside the panel so only signed-in admins can use it.
      ->renderHook(
        PanelsRenderHook::USER_MENU_BEFORE,
        fn () => view('filament.topbar.language-switcher'),
      )
      // Desktop notifications: the button asks for the browser permission (a
      // gesture is required); the script at BODY_END listens on the admin's
      // private websocket channel and raises the OS toast when an alert arrives.
      ->renderHook(
        PanelsRenderHook::USER_MENU_BEFORE,
        fn () => view('filament.topbar.browser-alerts-button'),
      )
      ->renderHook(
        PanelsRenderHook::BODY_END,
        fn () => view('filament.notifications.browser-alerts-script'),
      )
      // Database notifications power the topbar bell. No polling interval: the
      // bell refreshes from the `.database-notifications.sent` broadcast that
      // AdminNotifier dispatches, so the panel is silent until something
      // actually happens.
      ->databaseNotifications()
      ->databaseNotificationsPollingInterval(null)
      ->authenticatedRoutes(function (): void {
        Route::post('/language/{locale}', SwitchPanelLocaleController::class)
          ->name('language');
      })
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
