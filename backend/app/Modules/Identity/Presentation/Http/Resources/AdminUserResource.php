<?php

declare(strict_types=1);

namespace Modules\Identity\Presentation\Http\Resources;

use Modules\Identity\Domain\Models\User;

final readonly class AdminUserResource
{
    /**
     * @return array{
     *     id: string,
     *     name: string,
     *     email: string,
     *     status: string,
     *     roles: list<string>,
     *     created_at: ?string,
     * }
     */
    public static function make(User $user): array
    {
        /** @var list<string> $roles */
        $roles = $user->roles
            ->pluck('slug')
            ->map(static fn (mixed $slug): string => (string) $slug)
            ->sort()
            ->values()
            ->all();

        return [
            'id' => (string) $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status->value,
            'roles' => $roles,
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
