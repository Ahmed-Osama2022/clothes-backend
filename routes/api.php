<?php

use App\Http\Controllers\Api\V1\AboutController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BannerController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ShippingZoneController;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Support\Facades\Route;

// API_v1 Routes
Route::group(['prefix' => 'v1', 'namespace' => "App\Http\Controllers\Api\V1"], function () {
  // Authentication — the single auth surface, also used by the storefront SPA.
  // Stateless Sanctum bearer tokens: register/login hand one out, logout
  // revokes it, me identifies the caller. Login and register are throttled
  // per IP to slow credential stuffing and fake sign-ups. Tokens come back in
  // the JSON body (no CSRF cookie), so a SPA on another origin only needs to
  // store the token and send "Authorization: Bearer <token>" afterwards.
  Route::prefix('auth')->controller(AuthController::class)->group(function () {
    Route::post('register', 'register')->middleware('throttle:6,1');
    Route::post('login', 'login')->middleware('throttle:6,1');
    Route::post('logout', 'logout')->middleware('auth:sanctum');
    Route::get('me', 'me')->middleware('auth:sanctum');
  });

  // Categories
  // Route::apiResource('categories', 'CategoryController'); // OR
  Route::apiResource('categories', CategoryController::class);

  // Products
  Route::apiResource('products', 'ProductController');
  // Color galleries (photos stored on the variants) are opt-in: clients call
  // this only when they render a swatch/gallery per color.
  Route::get('products/{product}/colors', 'ProductController@colors')
    ->name('api.v1.products.colors');

  // Delivery options for checkout. Public: the storefront shows the fee before
  // the customer signs in; checkout accepts only the chosen id.
  Route::get('shipping-zones', [ShippingZoneController::class, 'index'])
    ->name('api.v1.shipping-zones.index');

  // Marketing banners (announcement strip, promo + countdown). Public: the home
  // page renders them before anyone signs in; only live rows are returned.
  Route::get('banners', [BannerController::class, 'index'])
    ->name('api.v1.banners.index');

  // Orders
  // Every order belongs to a customer, so checkout requires a Sanctum-
  // authenticated caller (the storefront posts with the customer's token).
  Route::apiResource('orders', 'OrderController')->middleware('auth:sanctum');

  // Static content pages (aggregated for the Vue SPA and the Flutter app).
  Route::get('about', [AboutController::class, 'show'])->name('api.v1.about');

  // Private-channel authorization for the storefront.
  //
  // The panel already exposes the session-based `/broadcasting/auth` (registered
  // by withBroadcasting), but a Sanctum-token client has no session cookie, so
  // it needs the same handshake through the API guard. Echo calls this with
  // "Authorization: Bearer <token>" and the channel callback in routes/channels
  // decides who may subscribe. Lives under /api/v1 so the SPA can reuse its one
  // base URL, and under `api/*` so CORS already covers it.
  Route::post('broadcasting/auth', [BroadcastController::class, 'authenticate'])
    ->middleware('auth:sanctum')
    ->name('api.v1.broadcasting.auth');
});


/**
 * |----------------------------------------------------------------------|
 * | TEST: API test routes
 * |----------------------------------------------------------------------|
 */
// TEST: route
Route::get('/test', function () {
  return ['message' => 'Test route is working!'];
});
