<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Auth;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\PermissionResolver;

/**
 * Resolves a user's effective permission slugs in a single indexed join and
 * caches them using a versioned cache key (O(1) global invalidation without KEYS *).
 *
 * Bound as `scoped` in the container so the per-request `$memo` array is
 * automatically cleared at the end of every HTTP request / Octane cycle.
 */
final class CachedPermissionResolver implements PermissionResolver
{
    private const string VERSION_KEY = 'lms:identity:perms:version';

    private const int TTL_SECONDS = 3600;

    /** @var array<string, array<string, true>> */
    private array $memo = [];

    public function __construct(
        private readonly CacheRepository $cache,
    ) {}

    /**
     * @return list<string>
     */
    public function permissionsForUser(string $userId): array
    {
        return array_keys($this->loadPermissionMap($userId));
    }

    public function userHasPermission(string $userId, string $permission): bool
    {
        $map = $this->loadPermissionMap($userId);

        return isset($map[$permission]);
    }

    public function forgetUser(string $userId): void
    {
        unset($this->memo[$userId]);
        $this->cache->forget($this->userCacheKey($userId));
    }

    public function forgetAll(): void
    {
        $this->memo = [];
        $nextVersion = $this->currentVersion() + 1;
        $this->cache->forever(self::VERSION_KEY, $nextVersion);
    }

    /**
     * @return array<string, true>
     */
    private function loadPermissionMap(string $userId): array
    {
        if (isset($this->memo[$userId])) {
            return $this->memo[$userId];
        }

        /** @var list<string> $slugs */
        $slugs = $this->cache->remember(
            $this->userCacheKey($userId),
            self::TTL_SECONDS,
            static function () use ($userId): array {
                return DB::table('permissions')
                    ->join('role_permission', 'permissions.id', '=', 'role_permission.permission_id')
                    ->join('user_role', 'role_permission.role_id', '=', 'user_role.role_id')
                    ->where('user_role.user_id', $userId)
                    ->distinct()
                    ->orderBy('permissions.slug')
                    ->pluck('permissions.slug')
                    ->map(static fn (mixed $slug): string => (string) $slug)
                    ->values()
                    ->all();
            },
        );

        $map = [];
        foreach ($slugs as $slug) {
            $map[$slug] = true;
        }

        $this->memo[$userId] = $map;

        return $map;
    }

    private function userCacheKey(string $userId): string
    {
        return sprintf('lms:identity:perms:v%d:%s', $this->currentVersion(), $userId);
    }

    private function currentVersion(): int
    {
        $version = $this->cache->get(self::VERSION_KEY);

        if (is_int($version) && $version >= 1) {
            return $version;
        }

        if (is_numeric($version) && (int) $version >= 1) {
            return (int) $version;
        }

        $this->cache->forever(self::VERSION_KEY, 1);

        return 1;
    }
}
