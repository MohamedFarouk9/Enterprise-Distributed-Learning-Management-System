<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Governance\Presentation\Http\Controllers\FeatureFlagController;

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::get('/flags', [FeatureFlagController::class, 'index']);

    Route::patch('/flags/{key}', [FeatureFlagController::class, 'toggle'])
        ->where('key', '[a-z0-9._-]+')
        ->middleware('can:governance.flags.toggle');
});
