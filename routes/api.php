<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\StudentController;
use App\Http\Middleware\AuthenticateBearerToken;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login']);

    Route::middleware(AuthenticateBearerToken::class)->group(function (): void {
        Route::get('/students', [StudentController::class, 'index']);
        Route::post('/students', [StudentController::class, 'store']);
        Route::get('/students/{id}', [StudentController::class, 'show'])->whereNumber('id');
        Route::put('/students/{id}', [StudentController::class, 'update'])->whereNumber('id');
        Route::delete('/students/{id}', [StudentController::class, 'destroy'])->whereNumber('id');
    });
});