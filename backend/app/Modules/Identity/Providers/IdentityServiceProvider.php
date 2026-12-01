<?php

declare(strict_types=1);

namespace Modules\Identity\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bind Identity Contracts to Infrastructure implementations here.
    }

    public function boot(): void
    {
        $routesPath = __DIR__.'/../Presentation/Routes/api.php';

        if (file_exists($routesPath)) {
            Route::prefix('api/v1/identity')
                ->middleware('api')
                ->group($routesPath);
        }
    }
}
