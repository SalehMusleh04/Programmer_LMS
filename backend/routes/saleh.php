<?php

use App\Http\Controllers\Api\Instructor\MyCoursesController;
use App\Http\Controllers\Api\Instructor\OverviewController;
use App\Http\Controllers\Api\Instructor\CourseDetailsPricingController;
use Illuminate\Support\Facades\Route;

// Instructor dashboard routes are kept here to avoid conflicts with team members' routes.
Route::middleware(['auth:sanctum', 'role:instructor'])
    ->prefix('instructor')
    ->group(function () {
        Route::get('/dashboard', OverviewController::class);
        Route::get('/courses', [MyCoursesController::class, 'index']);
        Route::post('/courses', [CourseDetailsPricingController::class, 'store']);
        Route::get('/courses/{course}', [CourseDetailsPricingController::class, 'show']);
        Route::put('/courses/{course}', [CourseDetailsPricingController::class, 'update']);
        Route::delete('/courses/{course}', [CourseDetailsPricingController::class, 'destroy']);
        Route::post('/courses/{course}/archive', [CourseDetailsPricingController::class, 'archive']);
        Route::post('/courses/{course}/thumbnail', [CourseDetailsPricingController::class, 'uploadThumbnail']);
    });
