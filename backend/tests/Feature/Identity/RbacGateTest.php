<?php

declare(strict_types=1);

use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\PermissionResolver;
use Modules\Identity\Domain\Enums\PermissionSlug;
use Modules\Identity\Domain\Enums\RoleSlug;
use Modules\Identity\Domain\Enums\UserStatus;
use Modules\Identity\Domain\Models\Permission;
use Modules\Identity\Domain\Models\Role;
use Modules\Identity\Domain\Models\User;

uses(RefreshDatabase::class);

it('seeds roles and permissions idempotently without duplicates', function (): void {
    $this->seed(RbacSeeder::class);
    $this->seed(RbacSeeder::class);

    expect(Role::query()->count())->toBe(count(RoleSlug::cases()))
        ->and(Permission::query()->count())->toBe(count(PermissionSlug::cases()));
});

it('grants student permissions and denies instructor or admin permissions', function (): void {
    $this->seed(RbacSeeder::class);

    $student = User::factory()->create();
    $studentRole = Role::query()->where('slug', RoleSlug::Student->value)->firstOrFail();
    $student->roles()->attach($studentRole->id);

    expect($student->hasRole(RoleSlug::Student))->toBeTrue()
        ->and($student->can(PermissionSlug::CatalogCoursesBrowse->value))->toBeTrue()
        ->and($student->can(PermissionSlug::LearningCoursesEnroll->value))->toBeTrue()
        ->and($student->can(PermissionSlug::AuthoringCoursesManage->value))->toBeFalse()
        ->and($student->can(PermissionSlug::GovernanceFlagsToggle->value))->toBeFalse()
        ->and($student->can(PermissionSlug::IdentityUsersSuspend->value))->toBeFalse();
});

it('grants instructor authoring permissions while denying governance and admin actions', function (): void {
    $this->seed(RbacSeeder::class);

    $instructor = User::factory()->create();
    $instructorRole = Role::query()->where('slug', RoleSlug::Instructor->value)->firstOrFail();
    $instructor->roles()->attach($instructorRole->id);

    expect($instructor->can(PermissionSlug::CatalogCoursesBrowse->value))->toBeTrue()
        ->and($instructor->can(PermissionSlug::AuthoringCoursesManage->value))->toBeTrue()
        ->and($instructor->can(PermissionSlug::GovernanceFlagsToggle->value))->toBeFalse()
        ->and($instructor->can(PermissionSlug::IdentityRolesAssign->value))->toBeFalse();
});

it('grants admin all defined permissions', function (): void {
    $this->seed(RbacSeeder::class);

    $admin = User::factory()->create();
    $adminRole = Role::query()->where('slug', RoleSlug::Admin->value)->firstOrFail();
    $admin->roles()->attach($adminRole->id);

    foreach (PermissionSlug::cases() as $permission) {
        expect($admin->can($permission->value))->toBeTrue();
    }
});

it('immediately blocks all permissions when an admin user is suspended', function (): void {
    $this->seed(RbacSeeder::class);

    $admin = User::factory()->suspended()->create();
    $adminRole = Role::query()->where('slug', RoleSlug::Admin->value)->firstOrFail();
    $admin->roles()->attach($adminRole->id);

    expect($admin->status)->toBe(UserStatus::Suspended)
        ->and($admin->can(PermissionSlug::GovernanceFlagsToggle->value))->toBeFalse()
        ->and($admin->can(PermissionSlug::CatalogCoursesBrowse->value))->toBeFalse();
});

it('caches user permissions with zero repeat queries and invalidates on forgetUser and forgetAll', function (): void {
    $this->seed(RbacSeeder::class);

    $user = User::factory()->create();
    $studentRole = Role::query()->where('slug', RoleSlug::Student->value)->firstOrFail();
    $instructorRole = Role::query()->where('slug', RoleSlug::Instructor->value)->firstOrFail();
    $user->roles()->attach($studentRole->id);

    // Warm the cache
    expect($user->can(PermissionSlug::CatalogCoursesBrowse->value))->toBeTrue()
        ->and($user->can(PermissionSlug::AuthoringCoursesManage->value))->toBeFalse();

    // Subsequent permission checks should execute 0 SQL queries
    DB::flushQueryLog();
    DB::enableQueryLog();

    $canBrowse = $user->can(PermissionSlug::CatalogCoursesBrowse->value);
    $canEnroll = $user->can(PermissionSlug::LearningCoursesEnroll->value);
    $canToggle = $user->can(PermissionSlug::GovernanceFlagsToggle->value);

    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($canBrowse)->toBeTrue()
        ->and($canEnroll)->toBeTrue()
        ->and($canToggle)->toBeFalse()
        ->and($queryCount)->toBe(0);

    // Attach instructor role and invalidate via forgetUser()
    $user->roles()->attach($instructorRole->id);
    app(PermissionResolver::class)->forgetUser($user->id);

    expect($user->can(PermissionSlug::AuthoringCoursesManage->value))->toBeTrue();

    // Detach instructor role and invalidate globally via version bump forgetAll()
    $user->roles()->detach($instructorRole->id);
    app(PermissionResolver::class)->forgetAll();

    expect($user->can(PermissionSlug::AuthoringCoursesManage->value))->toBeFalse();
});
