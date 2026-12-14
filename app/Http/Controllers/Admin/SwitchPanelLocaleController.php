<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetPanelLocale;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * One-click language switch for the admin topbar.
 *
 * The circle beside the avatar is a plain POST form carrying the locale the
 * admin wants to read, so switching never opens a dialog or a select. The
 * choice is stored in the session (see SetPanelLocale) and the admin is sent
 * back to the page they were on, which re-renders every label — and the layout
 * direction — in the new language.
 */
class SwitchPanelLocaleController extends Controller
{
  /**
   * Store the chosen locale and bounce back to the current page.
   */
  public function __invoke(Request $request, string $locale): RedirectResponse
  {
    // Reject locales without translation files instead of storing a value
    // that SetPanelLocale would silently discard on the next request.
    abort_unless(in_array($locale, SetLocale::SUPPORTED, true), 404);

    $request->session()->put(SetPanelLocale::SESSION_KEY, $locale);

    // Persist the choice on the user too: queued admin notifications are written
    // in the recipient's language, where the session is not available.
    $request->user()?->forceFill(['locale' => $locale])->save();

    // Set now so the redirect target is generated with the right direction if
    // anything in this response needs translating.
    app()->setLocale($locale);

    return redirect()->back(
      fallback: Filament::getCurrentPanel()?->getUrl() ?? url('/admin'),
    );
  }
}
