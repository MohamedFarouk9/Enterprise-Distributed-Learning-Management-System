<?php

declare(strict_types=1);

namespace Modules\Identity\Presentation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Identity\Application\Actions\GetAuthenticatedProfile;
use Modules\Identity\Application\Actions\LoginUser;
use Modules\Identity\Application\Actions\LogoutUser;
use Modules\Identity\Application\Actions\RegisterUser;
use Modules\Identity\Domain\Exceptions\AccountSuspendedException;
use Modules\Identity\Domain\Exceptions\InvalidCredentialsException;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Presentation\Http\Requests\LoginRequest;
use Modules\Identity\Presentation\Http\Requests\RegisterRequest;
use Modules\Identity\Presentation\Http\Resources\AuthenticatedUserResource;

final class AuthController
{
    public function register(RegisterRequest $request, RegisterUser $action): JsonResponse
    {
        $result = $action->handle($request->toDto());

        return response()->json([
            'token' => $result->plainTextToken,
            'token_type' => 'Bearer',
            'user' => AuthenticatedUserResource::make(
                $result->user,
                $result->roles,
                $result->permissions,
            ),
        ], 201);
    }

    public function login(LoginRequest $request, LoginUser $action): JsonResponse
    {
        try {
            $result = $action->handle($request->toDto());
        } catch (InvalidCredentialsException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'INVALID_CREDENTIALS',
            ], 401);
        } catch (AccountSuspendedException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'ACCOUNT_SUSPENDED',
            ], 403);
        }

        return response()->json([
            'token' => $result->plainTextToken,
            'token_type' => 'Bearer',
            'user' => AuthenticatedUserResource::make(
                $result->user,
                $result->roles,
                $result->permissions,
            ),
        ]);
    }

    public function logout(Request $request, LogoutUser $action): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401, 'Unauthenticated.');
        }

        $action->handle($user, $request->bearerToken());

        return response()->noContent();
    }

    public function me(Request $request, GetAuthenticatedProfile $action): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401, 'Unauthenticated.');
        }

        $profile = $action->handle($user);

        return response()->json([
            'user' => AuthenticatedUserResource::make(
                $profile['user'],
                $profile['roles'],
                $profile['permissions'],
            ),
        ]);
    }
}
