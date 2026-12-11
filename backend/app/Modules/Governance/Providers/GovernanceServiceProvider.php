<?php

declare(strict_types=1);

namespace Modules\Governance\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class GovernanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bind Governance Contracts to Infrastructure implementations here.
    }

    public function boot(): void
    {
        $routesPath = __DIR__.'/../Presentation/Routes/api.php';

        if (file_exists($routesPath)) {
            Route::prefix('api/v1/governance')
                ->middleware('api')
                ->group($routesPath);
        }
    }
}
