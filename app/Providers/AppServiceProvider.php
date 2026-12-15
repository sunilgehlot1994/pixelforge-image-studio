<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // TLS-terminating hosts may pass HTTP to PHP.
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
    }
}
