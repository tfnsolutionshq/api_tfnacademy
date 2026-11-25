<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Public API (/api/v1/*). The admin API lives in routes/admin.php (registered in bootstrap/app.php).
Route::prefix('v1')->group(function (): void {
    require __DIR__.'/api/public.php';
});
