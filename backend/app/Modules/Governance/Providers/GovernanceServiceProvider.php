<?php

declare(strict_types=1);

namespace Modules\Governance\Providers;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Governance\Contracts\FeatureFlagManager;
use Modules\Governance\Infrastructure\Cache\CachedFeatureFlagManager;
use Modules\Governance\Presentation\Http\Middleware\EnsureFeatureEnabled;

final class GovernanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(FeatureFlagManager::class, CachedFeatureFlagManager::class);
    }

    public function boot(): void
    {
        $this->app->make(Router::class)->aliasMiddleware('feature', EnsureFeatureEnabled::class);

        $routesPath = __DIR__.'/../Presentation/Routes/api.php';

        if (file_exists($routesPath)) {
            Route::prefix('api/v1/governance')
                ->middleware('api')
                ->group($routesPath);
        }
    }
}
