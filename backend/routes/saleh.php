<?php

use App\Http\Controllers\Api\Instructor\AIQuizController;
use App\Http\Controllers\Api\InstructorPortalController;
use Illuminate\Support\Facades\Route;

// Instructor dashboard routes are kept here to avoid conflicts with team members' routes.
Route::middleware(['auth:sanctum', 'role:instructor'])
    ->prefix('instructor')
    ->group(function () {
        Route::get('/dashboard', [InstructorPortalController::class, 'dashboard']);
        Route::get('/courses', [InstructorPortalController::class, 'index']);
        Route::get('/courses/{course}/quiz-sources', [AIQuizController::class, 'sources'])->whereNumber('course');
        Route::get('/quizzes', [AIQuizController::class, 'index']);
        Route::post('/quizzes', [AIQuizController::class, 'store']);
        Route::get('/quizzes/{quiz}', [AIQuizController::class, 'show'])->whereNumber('quiz');
        Route::put('/quizzes/{quiz}', [AIQuizController::class, 'update'])->whereNumber('quiz');
        Route::patch('/quizzes/{quiz}/publication', [AIQuizController::class, 'publication'])->whereNumber('quiz');
        Route::delete('/quizzes/{quiz}', [AIQuizController::class, 'destroy'])->whereNumber('quiz');
    });
