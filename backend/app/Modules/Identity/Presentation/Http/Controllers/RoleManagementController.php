<?php

declare(strict_types=1);

namespace Modules\Identity\Presentation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Identity\Application\Actions\ListRoles;
use Modules\Identity\Application\Actions\SyncUserRoles;
use Modules\Identity\Domain\Exceptions\AdminSafetyViolationException;
use Modules\Identity\Domain\Models\Role;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Presentation\Http\Requests\SyncUserRolesRequest;
use Modules\Identity\Presentation\Http\Resources\AdminUserResource;
use Modules\Identity\Presentation\Http\Resources\RoleResource;

final class RoleManagementController
{
    public function index(ListRoles $action): JsonResponse
    {
        $roles = $action->handle();

        return response()->json([
            'data' => $roles->map(static fn (Role $role): array => RoleResource::make($role))->values()->all(),
        ]);
    }

    public function syncUserRoles(SyncUserRolesRequest $request, User $user, SyncUserRoles $action): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401, 'Unauthenticated.');
        }

        try {
            $updated = $action->handle($actor, $user, $request->roleSlugs());
        } catch (AdminSafetyViolationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => $exception->errorCode,
            ], 422);
        }

        return response()->json([
            'user' => AdminUserResource::make($updated),
        ]);
    }
}
