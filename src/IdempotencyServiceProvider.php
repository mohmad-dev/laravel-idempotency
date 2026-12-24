<?php

declare(strict_types=1);

namespace MohmadDev\Idempotency;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use MohmadDev\Idempotency\Http\Middleware\EnsureIdempotency;

class IdempotencyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/idempotency.php', 'idempotency');
    }

    public function boot(): void
    {
        /** @var Router $router */
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('idempotent', EnsureIdempotency::class);

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/idempotency.php' => config_path('idempotency.php'),
            ], 'idempotency-config');
        }
    }
}
