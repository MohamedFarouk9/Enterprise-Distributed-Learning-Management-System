<?php

declare(strict_types=1);

use Database\Seeders\FeatureFlagSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Modules\Governance\Contracts\FeatureFlagManager;
use Modules\Governance\Domain\Enums\FeatureFlagKey;
use Modules\Governance\Domain\Events\FeatureFlagToggled;
use Modules\Governance\Domain\Models\FeatureFlag;
use Modules\Identity\Domain\Enums\RoleSlug;
use Modules\Identity\Domain\Models\Role;
use Modules\Identity\Domain\Models\User;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        RbacSeeder::class,
        FeatureFlagSeeder::class,
    ]);
});

function userWithGovernanceRole(RoleSlug $roleSlug): User
{
    $user = User::factory()->create();
    $role = Role::query()->where('slug', $roleSlug->value)->firstOrFail();
    $user->roles()->attach($role->id);

    return $user;
}

it('seeds all AI flags idempotently and preserves admin toggle state on re-seed', function (): void {
    app(FeatureFlagManager::class)->toggle(FeatureFlagKey::AiTutorChat->value, false);

    $this->seed(FeatureFlagSeeder::class);

    expect(FeatureFlag::query()->count())->toBe(count(FeatureFlagKey::cases()))
        ->and(app(FeatureFlagManager::class)->isEnabled(FeatureFlagKey::AiTutorChat))->toBeFalse();
});

it('enforces the hierarchical global AI kill-switch without mutating child flags', function (): void {
    $manager = app(FeatureFlagManager::class);

    expect($manager->isEnabled(FeatureFlagKey::AiGlobalEnabled))->toBeTrue()
        ->and($manager->isEnabled(FeatureFlagKey::AiTutorChat))->toBeTrue()
        ->and($manager->isEnabled(FeatureFlagKey::AiQuizGeneration))->toBeTrue();

    // Flipping the master switch disables all child AI features immediately
    $manager->toggle(FeatureFlagKey::AiGlobalEnabled->value, false);

    expect($manager->isEnabled(FeatureFlagKey::AiGlobalEnabled))->toBeFalse()
        ->and($manager->isEnabled(FeatureFlagKey::AiTutorChat))->toBeFalse()
        ->and($manager->isEnabled(FeatureFlagKey::AiQuizGeneration))->toBeFalse();

    // Child DB rows remain individually enabled so restoring the global switch brings them back
    expect(FeatureFlag::query()->where('key', FeatureFlagKey::AiTutorChat->value)->value('is_enabled'))
        ->toBeTrue();

    $manager->toggle(FeatureFlagKey::AiGlobalEnabled->value, true);

    expect($manager->isEnabled(FeatureFlagKey::AiTutorChat))->toBeTrue();
});

it('isolates per-feature kill-switches to only the disabled child flag', function (): void {
    $manager = app(FeatureFlagManager::class);

    $manager->toggle(FeatureFlagKey::AiQuizGeneration->value, false);

    expect($manager->isEnabled(FeatureFlagKey::AiQuizGeneration))->toBeFalse()
        ->and($manager->isEnabled(FeatureFlagKey::AiTutorChat))->toBeTrue()
        ->and($manager->isEnabled(FeatureFlagKey::AiGlobalEnabled))->toBeTrue();
});

it('blocks routes protected by EnsureFeatureEnabled middleware with 503 when disabled', function (): void {
    Route::get('/_test/ai-tutor', static fn () => response()->json(['ok' => true]))
        ->middleware(['api', 'feature:'.FeatureFlagKey::AiTutorChat->value]);

    $this->getJson('/_test/ai-tutor')
        ->assertOk()
        ->assertExactJson(['ok' => true]);

    app(FeatureFlagManager::class)->toggle(FeatureFlagKey::AiGlobalEnabled->value, false);

    $this->getJson('/_test/ai-tutor')
        ->assertStatus(503)
        ->assertJsonPath('code', 'AI_FEATURE_DISABLED')
        ->assertJsonPath('feature', FeatureFlagKey::AiTutorChat->value);
});

it('enforces RBAC on governance endpoints, dispatches FeatureFlagToggled idempotently, and handles unknown keys', function (): void {
    Event::fake([FeatureFlagToggled::class]);

    $student = userWithGovernanceRole(RoleSlug::Student);
    $instructor = userWithGovernanceRole(RoleSlug::Instructor);
    $admin = userWithGovernanceRole(RoleSlug::Admin);

    // Authenticated non-admins can read effective flags, but cannot toggle
    foreach ([$student, $instructor] as $nonAdmin) {
        Sanctum::actingAs($nonAdmin);
        $flagsResponse = $this->getJson('/api/v1/governance/flags')
            ->assertOk();

        expect($flagsResponse->json('effective_map')['ai.global_enabled'])->toBeTrue();

        $this->patchJson('/api/v1/governance/flags/ai.global_enabled', ['is_enabled' => false])
            ->assertForbidden();
    }

    // Admin can toggle
    Sanctum::actingAs($admin);

    $this->patchJson('/api/v1/governance/flags/ai.global_enabled', ['is_enabled' => false])
        ->assertOk()
        ->assertJsonPath('flag.is_enabled', false)
        ->assertJsonPath('flag.effective_enabled', false)
        ->assertJsonPath('flag.updated_by', $admin->id);

    Event::assertDispatchedTimes(FeatureFlagToggled::class, 1);

    // Repeating identical toggle does not emit duplicate domain event
    $this->patchJson('/api/v1/governance/flags/ai.global_enabled', ['is_enabled' => false])
        ->assertOk();

    Event::assertDispatchedTimes(FeatureFlagToggled::class, 1);

    // Unknown key returns 404
    $this->patchJson('/api/v1/governance/flags/ai.non_existent', ['is_enabled' => false])
        ->assertNotFound()
        ->assertJsonPath('code', 'FEATURE_FLAG_NOT_FOUND');
});

it('serves repeated flag checks from cache with zero SQL queries', function (): void {
    $manager = app(FeatureFlagManager::class);
    $manager->warmCache();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $global = $manager->isEnabled(FeatureFlagKey::AiGlobalEnabled);
    $tutor = $manager->isEnabled(FeatureFlagKey::AiTutorChat);
    $quiz = $manager->isEnabled(FeatureFlagKey::AiQuizGeneration);

    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($global)->toBeTrue()
        ->and($tutor)->toBeTrue()
        ->and($quiz)->toBeTrue()
        ->and($queryCount)->toBe(0);
});
