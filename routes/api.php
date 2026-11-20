<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    require __DIR__.'/api/public.php';

    Route::prefix('admin')
        ->middleware(['auth:sanctum', 'throttle:admin-api'])
        ->group(function (): void {
            require __DIR__.'/api/admin.php';
        });
});
