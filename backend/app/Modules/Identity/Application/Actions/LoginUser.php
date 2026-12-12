<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Actions;

use Illuminate\Support\Facades\Hash;
use Modules\Identity\Application\DTOs\AuthResult;
use Modules\Identity\Application\DTOs\LoginCredentials;
use Modules\Identity\Contracts\PermissionResolver;
use Modules\Identity\Domain\Exceptions\AccountSuspendedException;
use Modules\Identity\Domain\Exceptions\InvalidCredentialsException;
use Modules\Identity\Domain\Models\User;

final readonly class LoginUser
{
    public function __construct(
        private PermissionResolver $permissionResolver,
    ) {}

    public function handle(LoginCredentials $credentials): AuthResult
    {
        $email = strtolower(trim($credentials->email));

        $user = User::query()
            ->with('roles')
            ->where('email', $email)
            ->first();

        // Always verify password BEFORE checking suspension to prevent account enumeration.
        if ($user === null || ! Hash::check($credentials->password, $user->password)) {
            throw new InvalidCredentialsException;
        }

        if ($user->isSuspended()) {
            throw new AccountSuspendedException;
        }

        $userId = (string) $user->getKey();
        $plainTextToken = $user->createToken($credentials->deviceName)->plainTextToken;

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
    }
}
