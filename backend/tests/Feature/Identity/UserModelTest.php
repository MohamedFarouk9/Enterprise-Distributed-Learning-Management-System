<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Identity\Domain\Enums\UserStatus;
use Modules\Identity\Domain\Models\User;

uses(RefreshDatabase::class);

it('creates a user with a UUIDv7 primary key and active default status', function (): void {
    $user = User::factory()->create();

    expect(Str::isUuid($user->id))->toBeTrue()
        ->and($user->status)->toBe(UserStatus::Active)
        ->and($user->isSuspended())->toBeFalse();
});

it('supports suspended user state', function (): void {
    $user = User::factory()->suspended()->create();

    expect($user->status)->toBe(UserStatus::Suspended)
        ->and($user->isSuspended())->toBeTrue();
});

it('issues a Sanctum personal access token for a UUIDv7 user', function (): void {
    $user = User::factory()->create();

    $newToken = $user->createToken('test-device');

    expect($newToken->plainTextToken)->not->toBeEmpty()
        ->and($user->tokens()->count())->toBe(1);
});
