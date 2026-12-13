<?php

declare(strict_types=1);

namespace Modules\Identity\Presentation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Identity\Application\Actions\ListUsers;
use Modules\Identity\Application\Actions\UpdateUserStatus;
use Modules\Identity\Domain\Exceptions\AdminSafetyViolationException;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Presentation\Http\Requests\ListUsersRequest;
use Modules\Identity\Presentation\Http\Requests\UpdateUserStatusRequest;
use Modules\Identity\Presentation\Http\Resources\AdminUserResource;

final class UserManagementController
{
    public function index(ListUsersRequest $request, ListUsers $action): JsonResponse
    {
        $paginator = $action->handle(
            perPage: $request->perPage(),
            status: $request->statusFilter(),
            role: $request->roleFilter(),
            search: $request->searchTerm(),
        );

        return response()->json([
            'data' => array_values(array_map(
                static fn (User $user): array => AdminUserResource::make($user),
                $paginator->items(),
            )),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function updateStatus(
        UpdateUserStatusRequest $request,
        User $user,
        UpdateUserStatus $action,
    ): JsonResponse {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401, 'Unauthenticated.');
        }

        try {
            $updated = $action->handle($actor, $user, $request->targetStatus());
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
