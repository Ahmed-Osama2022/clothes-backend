<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the admin panel's language to every panel request.
 *
 * Unlike the API (which reads ?lang=), the panel stores the choice in the
 * session so it survives page loads; the fallback is APP_LOCALE from .env, the
 * project default. Switching the locale is enough for Filament to translate its
 * own UI and flip the layout to RTL, because its direction comes from the
 * `filament-panels::layout.direction` translation of the current locale.
 */
class SetPanelLocale
{
  /**
   * Session key holding the chosen panel language.
   */
  public const SESSION_KEY = 'panel_locale';

  /**
   * Handle an incoming request.
   */
  public function handle(Request $request, Closure $next): Response
  {
    $locale = $request->session()->get(self::SESSION_KEY, config('app.locale'));

    // Ignore stale/unknown values (e.g. a manually edited session) instead of
    // ending up with a locale that has no translation files.
    if (! is_string($locale) || ! in_array($locale, SetLocale::SUPPORTED, true)) {
      $locale = config('app.locale');
    }

    app()->setLocale($locale);

    return $next($request);
  }
}
