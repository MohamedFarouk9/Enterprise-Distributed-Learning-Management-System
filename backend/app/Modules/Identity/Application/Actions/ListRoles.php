<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Identity\Domain\Models\Permission;
use Modules\Identity\Domain\Models\Role;

final class ListRoles
{
    /**
     * @return Collection<int, Role>
     */
    public function handle(): Collection
    {
        return Role::query()
            ->with([
                'permissions' => static function (BelongsToMany $query): void {
                    $query->orderBy('slug');
                },
            ])
            ->orderBy('slug')
            ->get();
    }
}
