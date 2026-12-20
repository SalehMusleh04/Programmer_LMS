<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\StudentLearningController;

Route::get('/courses/{course}', [
    StudentLearningController::class,
    'details',
]);

Route::middleware(['auth:sanctum', 'role:student'])->group(function () {
    Route::get('/my-courses/analytics', [StudentLearningController::class, 'analytics']);

    Route::get('/my-courses', [
        StudentLearningController::class,
        'index',
    ]);

    Route::get('/courses/{course}/player', [
        StudentLearningController::class,
        'player',
    ]);

    Route::post('/courses/{course}/lessons/{lesson}/complete', [
        StudentLearningController::class,
        'complete',
    ]);

    Route::post('/courses/{course}/projects/{project}/submission', [StudentLearningController::class, 'submitProject']);

    Route::get('/courses/{course}/quizzes/{quiz}', [
        StudentLearningController::class,
        'quiz',
    ]);

    Route::post('/courses/{course}/quizzes/{quiz}/attempts', [
        StudentLearningController::class,
        'startManualQuiz',
    ])->whereNumber(['course', 'quiz']);

    Route::post('/courses/{course}/quizzes/{quiz}/attempts/{attempt}/submit', [
        StudentLearningController::class,
        'submitManualAttempt',
    ])->whereNumber(['course', 'quiz', 'attempt']);

    Route::post('/courses/{course}/quizzes/{quiz}', [
        StudentLearningController::class,
        'submit',
    ]);
});
