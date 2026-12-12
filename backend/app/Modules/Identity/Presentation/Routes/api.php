<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Presentation\Http\Controllers\AuthController;

Route::post('/auth/register', [AuthController::class, 'register'])
    ->middleware('throttle:identity-register');

Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:identity-login');

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
});
