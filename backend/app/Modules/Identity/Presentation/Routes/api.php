<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Domain\Enums\PermissionSlug;
use Modules\Identity\Presentation\Http\Controllers\AuthController;
use Modules\Identity\Presentation\Http\Controllers\RoleManagementController;
use Modules\Identity\Presentation\Http\Controllers\UserManagementController;

Route::post('/auth/register', [AuthController::class, 'register'])
    ->middleware('throttle:identity-register');

Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:identity-login');

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);

    Route::get('/roles', [RoleManagementController::class, 'index'])
        ->middleware('can:'.PermissionSlug::IdentityRolesView->value);

    Route::get('/users', [UserManagementController::class, 'index'])
        ->middleware('can:'.PermissionSlug::IdentityUsersView->value);

    Route::put('/users/{user}/roles', [RoleManagementController::class, 'syncUserRoles'])
        ->whereUuid('user')
        ->middleware('can:'.PermissionSlug::IdentityRolesAssign->value);

    Route::patch('/users/{user}/status', [UserManagementController::class, 'updateStatus'])
        ->whereUuid('user')
        ->middleware('can:'.PermissionSlug::IdentityUsersSuspend->value);
});
