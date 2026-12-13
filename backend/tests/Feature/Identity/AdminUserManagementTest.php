<?php

declare(strict_types=1);

use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Modules\Identity\Domain\Enums\PermissionSlug;
use Modules\Identity\Domain\Enums\RoleSlug;
use Modules\Identity\Domain\Enums\UserStatus;
use Modules\Identity\Domain\Events\UserRolesSynced;
use Modules\Identity\Domain\Events\UserStatusChanged;
use Modules\Identity\Domain\Models\Permission;
use Modules\Identity\Domain\Models\Role;
use Modules\Identity\Domain\Models\User;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

function createUserWithRole(RoleSlug $roleSlug, UserStatus $status = UserStatus::Active): User
{
    $user = User::factory()->create(['status' => $status]);
    $role = Role::query()->where('slug', $roleSlug->value)->firstOrFail();
    $user->roles()->attach($role->id);

    return $user;
}

it('requires authentication and appropriate permissions on admin endpoints', function (): void {
    $target = createUserWithRole(RoleSlug::Student);

    // Unauthenticated -> 401
    $this->getJson('/api/v1/identity/roles')->assertUnauthorized();
    $this->getJson('/api/v1/identity/users')->assertUnauthorized();
    $this->putJson("/api/v1/identity/users/{$target->id}/roles", ['roles' => ['instructor']])->assertUnauthorized();
    $this->patchJson("/api/v1/identity/users/{$target->id}/status", ['status' => 'suspended'])->assertUnauthorized();

    // Student & Instructor -> 403
    foreach ([RoleSlug::Student, RoleSlug::Instructor] as $roleSlug) {
        $actor = createUserWithRole($roleSlug);
        Sanctum::actingAs($actor);

        $this->getJson('/api/v1/identity/roles')->assertForbidden();
        $this->getJson('/api/v1/identity/users')->assertForbidden();
        $this->putJson("/api/v1/identity/users/{$target->id}/roles", ['roles' => ['instructor']])->assertForbidden();
        $this->patchJson("/api/v1/identity/users/{$target->id}/status", ['status' => 'suspended'])->assertForbidden();
    }
});

it('lists all roles with permissions eager-loaded without N+1 queries', function (): void {
    $admin = createUserWithRole(RoleSlug::Admin);
    Sanctum::actingAs($admin);

    // Warm permission cache before counting endpoint queries
    $admin->can(PermissionSlug::IdentityRolesView->value);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = $this->getJson('/api/v1/identity/roles');

    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    $response->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure([
            'data' => [
                '*' => ['id', 'slug', 'name', 'description', 'permissions' => ['*' => ['slug', 'name', 'module']]],
            ],
        ]);

    // roles + role_permission/permissions eager load = <= 2 queries (0 N+1)
    expect($queries)->toBeLessThanOrEqual(2);
});

it('lists users with pagination, filters, wildcard-safe search, and zero N+1 queries', function (): void {
    $admin = createUserWithRole(RoleSlug::Admin);

    $instructor = createUserWithRole(RoleSlug::Instructor);
    $instructor->update(['name' => 'Dr. Nadia 100% Real', 'email' => 'nadia@example.com']);

    $suspendedStudent = createUserWithRole(RoleSlug::Student, UserStatus::Suspended);
    $suspendedStudent->update(['name' => 'Suspended Student', 'email' => 'suspended.student@example.com']);

    foreach (range(1, 13) as $index) {
        $u = createUserWithRole(RoleSlug::Student);
        $u->update(['name' => "Active Learner {$index}"]);
    }

    Sanctum::actingAs($admin);
    $admin->can(PermissionSlug::IdentityUsersView->value);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $pageResponse = $this->getJson('/api/v1/identity/users?per_page=10');

    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    $pageResponse->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.per_page', 10)
        ->assertJsonPath('meta.total', 16);

    // count + users + roles eager load = <= 3 queries regardless of page size
    expect($queries)->toBeLessThanOrEqual(3);

    // Filter by role + wildcard-escaped search (`%` should NOT match everyone)
    $this->getJson('/api/v1/identity/users?role=instructor&search=%25')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $instructor->id);

    // Filter by status=suspended
    $this->getJson('/api/v1/identity/users?status=suspended')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $suspendedStudent->id);
});

it('syncs user roles, invalidates permission cache immediately, and dispatches UserRolesSynced idempotently', function (): void {
    Event::fake([UserRolesSynced::class]);

    $admin = createUserWithRole(RoleSlug::Admin);
    $target = createUserWithRole(RoleSlug::Student);

    // Warm target's permission cache as student
    expect($target->can(PermissionSlug::AuthoringCoursesManage->value))->toBeFalse();

    Sanctum::actingAs($admin);

    $this->putJson("/api/v1/identity/users/{$target->id}/roles", [
        'roles' => ['student', 'instructor'],
    ])
        ->assertOk()
        ->assertJsonPath('user.roles', ['instructor', 'student']);

    expect($target->fresh()->can(PermissionSlug::AuthoringCoursesManage->value))->toBeTrue();

    Event::assertDispatchedTimes(UserRolesSynced::class, 1);
    Event::assertDispatched(UserRolesSynced::class, function (UserRolesSynced $event) use ($admin, $target): bool {
        return $event->actorId === $admin->id
            && $event->targetUserId === $target->id
            && $event->previousRoles === ['student']
            && $event->newRoles === ['instructor', 'student'];
    });

    // Repeating identical roles should not emit a duplicate domain event
    $this->putJson("/api/v1/identity/users/{$target->id}/roles", [
        'roles' => ['INSTRUCTOR', 'student'],
    ])->assertOk();

    Event::assertDispatchedTimes(UserRolesSynced::class, 1);
});

it('suspends a user, revokes all active tokens immediately, allows reactivation, and emits UserStatusChanged idempotently', function (): void {
    Event::fake([UserStatusChanged::class]);

    $admin = createUserWithRole(RoleSlug::Admin);
    $target = createUserWithRole(RoleSlug::Student);
    $target->createToken('web');
    $target->createToken('mobile');

    expect($target->tokens()->count())->toBe(2);

    Sanctum::actingAs($admin);

    $this->patchJson("/api/v1/identity/users/{$target->id}/status", [
        'status' => 'suspended',
    ])
        ->assertOk()
        ->assertJsonPath('user.status', 'suspended');

    expect($target->tokens()->count())->toBe(0);

    Event::assertDispatchedTimes(UserStatusChanged::class, 1);
    Event::assertDispatched(UserStatusChanged::class, function (UserStatusChanged $event) use ($admin, $target): bool {
        return $event->actorId === $admin->id
            && $event->targetUserId === $target->id
            && $event->previousStatus === UserStatus::Active
            && $event->newStatus === UserStatus::Suspended;
    });

    // Idempotent repeat does not emit a second event
    $this->patchJson("/api/v1/identity/users/{$target->id}/status", [
        'status' => 'suspended',
    ])->assertOk();

    Event::assertDispatchedTimes(UserStatusChanged::class, 1);

    // Reactivate
    $this->patchJson("/api/v1/identity/users/{$target->id}/status", [
        'status' => 'active',
    ])
        ->assertOk()
        ->assertJsonPath('user.status', 'active');

    Event::assertDispatchedTimes(UserStatusChanged::class, 2);
});

it('blocks self-suspension, self-admin-role removal, and removing or suspending the last active admin', function (): void {
    $onlyActiveAdmin = createUserWithRole(RoleSlug::Admin);
    createUserWithRole(RoleSlug::Admin, UserStatus::Suspended); // suspended admin must NOT satisfy active-admin count

    Sanctum::actingAs($onlyActiveAdmin);

    // 1. Admin cannot suspend self
    $this->patchJson("/api/v1/identity/users/{$onlyActiveAdmin->id}/status", [
        'status' => 'suspended',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'SELF_SUSPENSION_FORBIDDEN');

    // 2. Admin cannot remove own admin role
    $this->putJson("/api/v1/identity/users/{$onlyActiveAdmin->id}/roles", [
        'roles' => ['student'],
    ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'SELF_ADMIN_ROLE_REMOVAL_FORBIDDEN');

    // 3. Delegated custom role with identity permissions cannot suspend or demote the last active admin
    $opsRole = Role::query()->create([
        'slug' => 'ops-manager',
        'name' => 'Operations Manager',
    ]);
    $permIds = Permission::query()
        ->whereIn('slug', [
            PermissionSlug::IdentityUsersSuspend->value,
            PermissionSlug::IdentityRolesAssign->value,
        ])
        ->pluck('id')
        ->all();
    $opsRole->permissions()->sync($permIds);

    $opsUser = User::factory()->create();
    $opsUser->roles()->attach($opsRole->id);

    Sanctum::actingAs($opsUser);

    $this->patchJson("/api/v1/identity/users/{$onlyActiveAdmin->id}/status", [
        'status' => 'suspended',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LAST_ACTIVE_ADMIN_REQUIRED');

    $this->putJson("/api/v1/identity/users/{$onlyActiveAdmin->id}/roles", [
        'roles' => ['student'],
    ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LAST_ACTIVE_ADMIN_REQUIRED');

    // 4. Once a second active admin exists, the first admin CAN be demoted/suspended by opsUser
    createUserWithRole(RoleSlug::Admin);

    $this->putJson("/api/v1/identity/users/{$onlyActiveAdmin->id}/roles", [
        'roles' => ['instructor'],
    ])
        ->assertOk()
        ->assertJsonPath('user.roles', ['instructor']);
});

it('returns 404 for non-UUID user identifiers on admin routes', function (): void {
    $admin = createUserWithRole(RoleSlug::Admin);
    Sanctum::actingAs($admin);

    $this->putJson('/api/v1/identity/users/not-a-uuid/roles', ['roles' => ['student']])
        ->assertNotFound();

    $this->patchJson('/api/v1/identity/users/not-a-uuid/status', ['status' => 'suspended'])
        ->assertNotFound();
});
