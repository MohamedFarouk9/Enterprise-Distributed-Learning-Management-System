<?php

declare(strict_types=1);

namespace Modules\Identity\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Identity\Contracts\PermissionResolver;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Infrastructure\Auth\CachedPermissionResolver;
use Modules\Identity\Presentation\Http\Middleware\EnsureUserIsActive;

final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(PermissionResolver::class, CachedPermissionResolver::class);
    }

    public function boot(): void
    {
        $this->app->make(Router::class)->aliasMiddleware('active', EnsureUserIsActive::class);

        RateLimiter::for('identity-login', static function (Request $request): Limit {
            $email = strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute(5)->by($email.'|'.(string) $request->ip());
        });

        RateLimiter::for('identity-register', static function (Request $request): Limit {
            return Limit::perMinute(5)->by((string) $request->ip());
        });

        Gate::before(function (Authenticatable $user, string $ability): ?bool {
            if (! $user instanceof User) {
                return null;
            }

            if ($user->isSuspended()) {
                return false;
            }

            $resolver = $this->app->make(PermissionResolver::class);

            if ($resolver->userHasPermission((string) $user->getAuthIdentifier(), $ability)) {
                return true;
            }

            return null;
        });

        $routesPath = __DIR__.'/../Presentation/Routes/api.php';

        if (file_exists($routesPath)) {
            Route::prefix('api/v1/identity')
                ->middleware('api')
                ->group($routesPath);
        }
    }
}
