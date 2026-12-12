<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Actions;

use Laravel\Sanctum\PersonalAccessToken;
use Modules\Identity\Domain\Models\User;

final class LogoutUser
{
    public function handle(User $user, ?string $bearerToken = null): void
    {
        if ($bearerToken === null || $bearerToken === '') {
            return;
        }

        $token = PersonalAccessToken::findToken($bearerToken);

        if ($token !== null) {
            $user->tokens()->whereKey($token->getKey())->delete();
        }
    }
}
