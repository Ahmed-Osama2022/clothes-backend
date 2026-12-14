<?php

namespace App\Providers;

use App\Contracts\PushNotifier;
use App\Support\Push\NullPushNotifier;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Web push is not configured yet: the no-op driver keeps the contract
        // resolvable (and testable) until a real provider is swapped in here.
        $this->app->bind(PushNotifier::class, NullPushNotifier::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
