<?php

use App\Http\Controllers\Api\Instructor\MyCoursesController;
use App\Http\Controllers\Api\Instructor\OverviewController;
use App\Http\Controllers\Api\Instructor\CourseDetailsPricingController;
use App\Http\Controllers\Api\Instructor\CurriculumBuilderController;
use App\Http\Controllers\Api\Instructor\CodingProjectsController;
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
        Route::get('/courses/{course}/curriculum', [CurriculumBuilderController::class, 'show']);
        Route::post('/courses/{course}/sections', [CurriculumBuilderController::class, 'storeSection']);
        Route::patch('/courses/{course}/sections/order', [CurriculumBuilderController::class, 'reorderSections']);
        Route::patch('/sections/{section}', [CurriculumBuilderController::class, 'updateSection']);
        Route::delete('/sections/{section}', [CurriculumBuilderController::class, 'destroySection']);
        Route::post('/sections/{section}/lessons', [CurriculumBuilderController::class, 'storeLesson']);
        Route::patch('/sections/{section}/lessons/order', [CurriculumBuilderController::class, 'reorderLessons']);
        Route::patch('/lessons/{lesson}', [CurriculumBuilderController::class, 'updateLesson']);
        Route::delete('/lessons/{lesson}', [CurriculumBuilderController::class, 'destroyLesson']);
        Route::get('/courses/{course}/projects', [CodingProjectsController::class, 'index']);
        Route::post('/courses/{course}/projects', [CodingProjectsController::class, 'store']);
        Route::get('/courses/{course}/projects/{project}', [CodingProjectsController::class, 'show']);
        Route::patch('/courses/{course}/projects/{project}', [CodingProjectsController::class, 'update']);
        Route::delete('/courses/{course}/projects/{project}', [CodingProjectsController::class, 'destroy']);
    });
