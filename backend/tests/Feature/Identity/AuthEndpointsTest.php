<?php

declare(strict_types=1);

use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Identity\Domain\Enums\PermissionSlug;
use Modules\Identity\Domain\Enums\RoleSlug;
use Modules\Identity\Domain\Enums\UserStatus;
use Modules\Identity\Domain\Models\Role;
use Modules\Identity\Domain\Models\User;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

it('registers a student user, normalizes email, and returns a prefixed Sanctum token', function (): void {
    $response = $this->postJson('/api/v1/identity/auth/register', [
        'name' => 'Sara Ahmed',
        'email' => '  Sara.Ahmed@Example.COM ',
        'password' => 'StrongPass#2026',
        'password_confirmation' => 'StrongPass#2026',
    ]);

    $response->assertCreated()
        ->assertJsonStructure([
            'token',
            'token_type',
            'user' => ['id', 'name', 'email', 'status', 'roles', 'permissions', 'created_at'],
        ])
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('user.email', 'sara.ahmed@example.com')
        ->assertJsonPath('user.status', UserStatus::Active->value)
        ->assertJsonPath('user.roles', [RoleSlug::Student->value])
        ->assertJsonMissingPath('user.password');

    expect($response->json('token'))->toMatch('/^\d+\|lms_/')
        ->and($response->json('user.permissions'))->toContain(
            PermissionSlug::CatalogCoursesBrowse->value,
            PermissionSlug::LearningCoursesEnroll->value,
        );
});

it('rejects weak passwords and case-insensitive duplicate emails during registration', function (): void {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->postJson('/api/v1/identity/auth/register', [
        'name' => 'Weak User',
        'email' => 'TAKEN@example.com',
        'password' => 'weak',
        'password_confirmation' => 'weak',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);
});

it('logs in an active user and returns roles and permissions', function (): void {
    $user = User::factory()->create([
        'email' => 'omar@example.com',
        'password' => Hash::make('ValidPass#2026'),
    ]);
    $instructorRole = Role::query()->where('slug', RoleSlug::Instructor->value)->firstOrFail();
    $user->roles()->attach($instructorRole->id);

    $response = $this->postJson('/api/v1/identity/auth/login', [
        'email' => 'OMAR@example.com',
        'password' => 'ValidPass#2026',
    ]);

    $response->assertOk()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('user.email', 'omar@example.com')
        ->assertJsonPath('user.roles', [RoleSlug::Instructor->value]);

    expect($response->json('token'))->toMatch('/^\d+\|lms_/')
        ->and($response->json('user.permissions'))->toContain(PermissionSlug::AuthoringCoursesManage->value);
});

it('prevents account enumeration by returning identical 401 responses for unknown email and wrong password', function (): void {
    User::factory()->create([
        'email' => 'real@example.com',
        'password' => Hash::make('ValidPass#2026'),
    ]);

    $unknownResponse = $this->postJson('/api/v1/identity/auth/login', [
        'email' => 'nobody@example.com',
        'password' => 'WrongPass#2026',
    ]);

    $wrongPassResponse = $this->postJson('/api/v1/identity/auth/login', [
        'email' => 'real@example.com',
        'password' => 'WrongPass#2026',
    ]);

    $unknownResponse->assertUnauthorized()
        ->assertExactJson([
            'message' => 'Invalid credentials.',
            'code' => 'INVALID_CREDENTIALS',
        ]);

    $wrongPassResponse->assertUnauthorized()
        ->assertExactJson($unknownResponse->json());
});

it('checks password before suspension and blocks suspended users with 403 on valid password', function (): void {
    User::factory()->suspended()->create([
        'email' => 'suspended@example.com',
        'password' => Hash::make('ValidPass#2026'),
    ]);

    // Wrong password on suspended account must still look like invalid credentials
    $this->postJson('/api/v1/identity/auth/login', [
        'email' => 'suspended@example.com',
        'password' => 'WrongPass#2026',
    ])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'INVALID_CREDENTIALS');

    // Correct password reveals suspended state
    $this->postJson('/api/v1/identity/auth/login', [
        'email' => 'suspended@example.com',
        'password' => 'ValidPass#2026',
    ])
        ->assertForbidden()
        ->assertJsonPath('code', 'ACCOUNT_SUSPENDED');
});

it('returns authenticated user profile on /me and rejects unauthenticated requests', function (): void {
    $this->getJson('/api/v1/identity/auth/me')->assertUnauthorized();

    $user = User::factory()->create();
    $studentRole = Role::query()->where('slug', RoleSlug::Student->value)->firstOrFail();
    $user->roles()->attach($studentRole->id);
    $token = $user->createToken('web')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/identity/auth/me')
        ->assertOk()
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.roles', [RoleSlug::Student->value]);
});

it('immediately blocks and revokes active tokens when a user is suspended mid-session', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('web')->plainTextToken;

    expect($user->tokens()->count())->toBe(1);

    $user->update(['status' => UserStatus::Suspended]);

    $this->withToken($token)
        ->getJson('/api/v1/identity/auth/me')
        ->assertForbidden()
        ->assertJsonPath('code', 'ACCOUNT_SUSPENDED');

    expect($user->tokens()->count())->toBe(0);
});

it('revokes the current token on logout so subsequent requests fail with 401', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('web')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/identity/auth/logout')
        ->assertNoContent();

    app('auth')->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/identity/auth/me')
        ->assertUnauthorized();
});

it('rate limits repeated login and registration attempts with 429', function (): void {
    User::factory()->create([
        'email' => 'target@example.com',
        'password' => Hash::make('ValidPass#2026'),
    ]);

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->postJson('/api/v1/identity/auth/login', [
            'email' => 'target@example.com',
            'password' => 'WrongPass#2026',
        ])->assertUnauthorized();
    }

    $this->postJson('/api/v1/identity/auth/login', [
        'email' => 'target@example.com',
        'password' => 'WrongPass#2026',
    ])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->postJson('/api/v1/identity/auth/register', [
            'name' => 'Rate Test',
            'email' => "rate{$attempt}@example.com",
            'password' => 'StrongPass#2026',
            'password_confirmation' => 'StrongPass#2026',
        ])->assertCreated();
    }

    $this->postJson('/api/v1/identity/auth/register', [
        'name' => 'Rate Test 6',
        'email' => 'rate6@example.com',
        'password' => 'StrongPass#2026',
        'password_confirmation' => 'StrongPass#2026',
    ])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');
});
