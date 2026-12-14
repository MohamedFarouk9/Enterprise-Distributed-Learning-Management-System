<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Governance\Contracts\FeatureFlagManager;
use Modules\Governance\Domain\Enums\FeatureFlagKey;
use Modules\Governance\Domain\Models\FeatureFlag;

class FeatureFlagSeeder extends Seeder
{
    /**
     * Seed canonical AI kill-switch and feature flags idempotently.
     */
    public function run(): void
    {
        foreach (FeatureFlagKey::cases() as $flagCase) {
            $existing = FeatureFlag::query()
                ->where('key', $flagCase->value)
                ->first();

            if ($existing !== null) {
                // Update descriptive metadata without overwriting an admin's live toggle state.
                $existing->update([
                    'name' => $flagCase->label(),
                    'description' => $flagCase->description(),
                    'parent_key' => $flagCase->parentKey()?->value,
                ]);
            } else {
                FeatureFlag::query()->create([
                    'key' => $flagCase->value,
                    'name' => $flagCase->label(),
                    'description' => $flagCase->description(),
                    'is_enabled' => true,
                    'parent_key' => $flagCase->parentKey()?->value,
                ]);
            }
        }

        app(FeatureFlagManager::class)->warmCache();
    }
}
