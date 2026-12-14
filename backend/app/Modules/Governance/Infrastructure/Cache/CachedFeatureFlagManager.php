<?php

declare(strict_types=1);

namespace Modules\Governance\Infrastructure\Cache;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\DB;
use Modules\Governance\Contracts\FeatureFlagManager;
use Modules\Governance\Contracts\FeatureFlagState;
use Modules\Governance\Domain\Enums\FeatureFlagKey;
use Modules\Governance\Domain\Events\FeatureFlagToggled;
use Modules\Governance\Domain\Exceptions\FeatureFlagNotFoundException;
use Modules\Governance\Domain\Models\FeatureFlag;
use Throwable;

/**
 * Hierarchical feature-flag evaluator backed by MySQL + CacheRepository.
 *
 * - Bound as `scoped` in the container so the per-request `$memo` array is
 *   cleared automatically after every HTTP request / Octane cycle.
 * - Fails closed for `ai.*` flags if storage is unavailable, so AI outages
 *   degrade gracefully without crashing core LMS endpoints.
 */
final class CachedFeatureFlagManager implements FeatureFlagManager
{
    private const string CACHE_KEY = 'lms:governance:flags:records';

    private const int TTL_SECONDS = 3600;

    /**
     * @var array<string, array{
     *     id: string,
     *     key: string,
     *     name: string,
     *     description: ?string,
     *     is_enabled: bool,
     *     parent_key: ?string,
     *     updated_by: ?string,
     *     updated_at: ?string,
     * }>|null
     */
    private ?array $memo = null;

    public function __construct(
        private readonly CacheRepository $cache,
    ) {}

    public function isEnabled(FeatureFlagKey|string $key): bool
    {
        $flagKey = $key instanceof FeatureFlagKey ? $key->value : $key;

        try {
            $records = $this->loadRecords();

            return $this->resolveEffectiveEnabled($flagKey, $records);
        } catch (Throwable) {
            // Fail closed for AI features so AI outages never degrade core LMS traffic.
            return ! str_starts_with($flagKey, 'ai.');
        }
    }

    /**
     * @return list<FeatureFlagState>
     */
    public function all(): array
    {
        $records = $this->loadRecords();
        $states = [];

        foreach ($records as $record) {
            $states[] = new FeatureFlagState(
                id: $record['id'],
                key: $record['key'],
                name: $record['name'],
                description: $record['description'],
                isEnabled: $record['is_enabled'],
                effectiveEnabled: $this->resolveEffectiveEnabled($record['key'], $records),
                parentKey: $record['parent_key'],
                updatedBy: $record['updated_by'],
                updatedAt: $record['updated_at'],
            );
        }

        return $states;
    }

    public function toggle(string $key, bool $enabled, ?string $actorId = null): FeatureFlagState
    {
        /** @var array{previous: bool, current: bool} $outcome */
        $outcome = DB::transaction(function () use ($key, $enabled, $actorId): array {
            $flag = FeatureFlag::query()
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            if ($flag === null) {
                throw FeatureFlagNotFoundException::forKey($key);
            }

            $previous = $flag->is_enabled;

            if ($previous !== $enabled) {
                $flag->update([
                    'is_enabled' => $enabled,
                    'updated_by' => $actorId,
                ]);
            }

            return [
                'previous' => $previous,
                'current' => $enabled,
            ];
        });

        $this->memo = null;
        $this->cache->forget(self::CACHE_KEY);
        $this->warmCache();

        if ($outcome['previous'] !== $outcome['current']) {
            event(new FeatureFlagToggled(
                flagKey: $key,
                previousState: $outcome['previous'],
                newState: $outcome['current'],
                actorId: $actorId,
            ));
        }

        foreach ($this->all() as $state) {
            if ($state->key === $key) {
                return $state;
            }
        }

        throw FeatureFlagNotFoundException::forKey($key);
    }

    public function warmCache(): void
    {
        $this->memo = null;
        $this->cache->forget(self::CACHE_KEY);
        $this->loadRecords();
    }

    /**
     * @return array<string, array{
     *     id: string,
     *     key: string,
     *     name: string,
     *     description: ?string,
     *     is_enabled: bool,
     *     parent_key: ?string,
     *     updated_by: ?string,
     *     updated_at: ?string,
     * }>
     */
    private function loadRecords(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        /** @var array<string, array{
         *     id: string,
         *     key: string,
         *     name: string,
         *     description: ?string,
         *     is_enabled: bool,
         *     parent_key: ?string,
         *     updated_by: ?string,
         *     updated_at: ?string,
         * }> $records
         */
        $records = $this->cache->remember(
            self::CACHE_KEY,
            self::TTL_SECONDS,
            static function (): array {
                $flags = FeatureFlag::query()
                    ->orderByRaw('CASE WHEN parent_key IS NULL THEN 0 ELSE 1 END')
                    ->orderBy('key')
                    ->get();

                $map = [];
                foreach ($flags as $flag) {
                    $map[$flag->key] = [
                        'id' => (string) $flag->getKey(),
                        'key' => $flag->key,
                        'name' => $flag->name,
                        'description' => $flag->description,
                        'is_enabled' => $flag->is_enabled,
                        'parent_key' => $flag->parent_key,
                        'updated_by' => $flag->updated_by,
                        'updated_at' => $flag->updated_at?->toIso8601String(),
                    ];
                }

                return $map;
            },
        );

        $this->memo = $records;

        return $records;
    }

    /**
     * @param  array<string, array{
     *     id: string,
     *     key: string,
     *     name: string,
     *     description: ?string,
     *     is_enabled: bool,
     *     parent_key: ?string,
     *     updated_by: ?string,
     *     updated_at: ?string,
     * }>  $records
     */
    private function resolveEffectiveEnabled(string $key, array $records): bool
    {
        $visited = [];
        $currentKey = $key;

        while ($currentKey !== null) {
            if (isset($visited[$currentKey]) || ! isset($records[$currentKey])) {
                return false;
            }

            $visited[$currentKey] = true;
            $record = $records[$currentKey];

            if (! $record['is_enabled']) {
                return false;
            }

            $currentKey = $record['parent_key'];
        }

        return true;
    }
}
