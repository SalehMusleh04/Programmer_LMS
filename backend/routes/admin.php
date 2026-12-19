<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Api\Admin\CourseSubmissionController;

Route::prefix('admin')
    ->middleware(['auth:sanctum', 'not.banned', 'role:admin'])
    ->group(function () {
        Route::get('/users', [UserController::class, 'index']);

        Route::get('/users/{id}', [UserController::class, 'show'])
            ->whereNumber('id');

        Route::patch('/users/{id}/ban', [UserController::class, 'ban'])
            ->whereNumber('id');

        Route::patch('/users/{id}/unban', [UserController::class, 'unban'])
            ->whereNumber('id');

        Route::get('/course-submissions', [CourseSubmissionController::class, 'index']);
        Route::get('/course-submissions/{submission}', [CourseSubmissionController::class, 'show'])->whereNumber('submission');
        Route::post('/course-submissions/{submission}/approve', [CourseSubmissionController::class, 'approve'])->whereNumber('submission');
        Route::post('/course-submissions/{submission}/reject', [CourseSubmissionController::class, 'reject'])->whereNumber('submission');
        Route::get('/course-submissions/{submission}/resources/{resource}/download', [CourseSubmissionController::class, 'downloadResource'])
            ->whereNumber('submission')->whereNumber('resource')->name('admin.course-submissions.resources.download');
    });
