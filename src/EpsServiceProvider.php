<?php

namespace Sixersoft\Eps;

use Illuminate\Support\ServiceProvider;
use Sixersoft\Eps\EPS;

class EpsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/eps.php',
            'eps'
        );

        $this->app->singleton(EPS::class, function ($app) {
            return new EPS(config('eps', []));
        });

        // Alias for easy access
        $this->app->alias(EPS::class, 'eps');
    }

    public function boot(): void
    {
        // Publish config
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/eps.php' => config_path('eps.php'),
            ], 'eps-config');
        }

        // Optionally publish example controller / views (commented for minimal package)
        // $this->publishes([
        //     __DIR__ . '/../resources/views' => resource_path('views/vendor/eps'),
        // ], 'eps-views');
    }
}
