<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\FileDownloadController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin signed (unauthenticated) routes: /api/v1/admin/*
|--------------------------------------------------------------------------
| The ONLY admin routes without a bearer token. Authorised by a time-limited URL signature that is bound to the
| requesting user; the controller re-checks that user's active flag and permission. Keep this file minimal.
*/

Route::get('/files/{media}/download', FileDownloadController::class)
    ->whereUuid('media')
    ->middleware(['signed', 'throttle:public-read'])
    ->name('files.download');
