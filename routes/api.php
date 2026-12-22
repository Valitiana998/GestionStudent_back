<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CourseController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\EnrollmentController;
use App\Http\Controllers\Api\V1\InstructorController;
use App\Http\Controllers\Api\V1\StudentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login']);

    Route::get('/courses', [CourseController::class, 'index']);
    Route::get('/courses/{id}', [CourseController::class, 'show'])->whereNumber('id');
    Route::get('/courses/{id}/description', [CourseController::class, 'description'])->whereNumber('id');
    Route::get('/courses/{id}/description/stream', [CourseController::class, 'streamDescription'])->whereNumber('id');
    Route::get('/instructors', [InstructorController::class, 'index']);

    Route::post('/webhooks/stripe', [EnrollmentController::class, 'stripeWebhook']);
    // Webhook HMAC simulé requis par le cahier des charges de l’examen.
    Route::post('/webhooks/payment', [EnrollmentController::class, 'paymentWebhook']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/dashboard', DashboardController::class);

        Route::get('/students', [StudentController::class, 'index']);
        Route::post('/students', [StudentController::class, 'store']);
        Route::get('/students/{id}', [StudentController::class, 'show'])->whereNumber('id');
        Route::put('/students/{id}', [StudentController::class, 'update'])->whereNumber('id');
        Route::delete('/students/{id}', [StudentController::class, 'destroy'])->whereNumber('id');

        Route::post('/courses', [CourseController::class, 'store']);
        Route::put('/courses/{id}', [CourseController::class, 'update'])->whereNumber('id');
        Route::delete('/courses/{id}', [CourseController::class, 'destroy'])->whereNumber('id');
        Route::post('/courses/{id}/generate-description', [CourseController::class, 'generateDescription'])->whereNumber('id');

        Route::post('/instructors', [InstructorController::class, 'store']);

        Route::get('/enrollments', [EnrollmentController::class, 'index']);
        Route::post('/enrollments', [EnrollmentController::class, 'store']);
        Route::post('/enrollments/{id}/checkout', [EnrollmentController::class, 'checkout'])->whereNumber('id');
        Route::patch('/enrollments/{id}/complete', [EnrollmentController::class, 'complete'])->whereNumber('id');
    });
});