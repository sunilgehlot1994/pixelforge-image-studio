<?php

namespace App\Providers;

use App\Repositories\EloquentGenerationRepository;
use App\Repositories\GenerationRepository;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(GenerationRepository::class, EloquentGenerationRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
