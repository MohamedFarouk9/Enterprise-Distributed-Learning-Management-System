<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Application\DTOs\AuthResult;
use Modules\Identity\Application\DTOs\RegisterUserData;
use Modules\Identity\Contracts\PermissionResolver;
use Modules\Identity\Domain\Enums\RoleSlug;
use Modules\Identity\Domain\Enums\UserStatus;
use Modules\Identity\Domain\Models\Role;
use Modules\Identity\Domain\Models\User;

final readonly class RegisterUser
{
    public function __construct(
        private PermissionResolver $permissionResolver,
    ) {}

    public function handle(RegisterUserData $data): AuthResult
    {
        return DB::transaction(function () use ($data): AuthResult {
            $email = strtolower(trim($data->email));

            $user = User::query()->create([
                'name' => trim($data->name),
                'email' => $email,
                'password' => $data->password,
                'status' => UserStatus::Active,
            ]);

            $studentRole = Role::query()->firstOrCreate(
                ['slug' => RoleSlug::Student->value],
                [
                    'name' => RoleSlug::Student->label(),
                    'description' => RoleSlug::Student->description(),
                ],
            );

            $user->roles()->syncWithoutDetaching([(string) $studentRole->getKey()]);
            $user->load('roles');

            $userId = (string) $user->getKey();
            $this->permissionResolver->forgetUser($userId);

            $plainTextToken = $user->createToken($data->deviceName)->plainTextToken;

            /** @var list<string> $roles */
            $roles = $user->roles
                ->pluck('slug')
                ->map(static fn (mixed $slug): string => (string) $slug)
                ->values()
                ->all();

            return new AuthResult(
                user: $user,
                plainTextToken: $plainTextToken,
                roles: $roles,
                permissions: $this->permissionResolver->permissionsForUser($userId),
            );
        });
    }
}
