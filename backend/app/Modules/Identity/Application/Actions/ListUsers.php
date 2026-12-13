<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Identity\Domain\Enums\RoleSlug;
use Modules\Identity\Domain\Enums\UserStatus;
use Modules\Identity\Domain\Models\Role;
use Modules\Identity\Domain\Models\User;

final class ListUsers
{
    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function handle(
        int $perPage = 20,
        ?UserStatus $status = null,
        ?RoleSlug $role = null,
        ?string $search = null,
    ): LengthAwarePaginator {
        $query = User::query()
            ->with([
                'roles' => static function (BelongsToMany $relation): void {
                    /** @var BelongsToMany<Role, User> $relation */
                    $relation->orderBy('slug');
                },
            ])
            ->orderByDesc('created_at');

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($role !== null) {
            $query->whereHas('roles', static function (Builder $relation) use ($role): void {
                $relation->where('roles.slug', $role->value);
            });
        }

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $pattern = '%'.$escaped.'%';

            $query->where(static function (Builder $subQuery) use ($pattern): void {
                $subQuery->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        return $query->paginate($perPage);
    }
}
