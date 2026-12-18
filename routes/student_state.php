<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Student\Home\HomeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Student state: /api/v1/student/state
|--------------------------------------------------------------------------
| Registered in bootstrap/app.php WITHOUT `password.changed`, so the server can tell the front end that a password
| change is required (every other student route answers 403 PASSWORD_CHANGE_REQUIRED until it is done). It still
| needs auth, an active account, `student.access` and its own permission, and returns only the caller's own data.
*/

Route::get('/state', [HomeController::class, 'state'])
    ->middleware('can:student-dashboard.view')
    ->name('state');
