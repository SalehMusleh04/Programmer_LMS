<?php

use App\Http\Controllers\Api\Instructor\AIQuizController;
use App\Http\Controllers\Api\Instructor\MyCoursesController;
use App\Http\Controllers\Api\Instructor\OverviewController;
use App\Http\Controllers\Api\Instructor\CourseDetailsPricingController;
use App\Http\Controllers\Api\Instructor\CurriculumBuilderController;
use App\Http\Controllers\Api\Instructor\CodingProjectsController;
use App\Http\Controllers\Api\Instructor\StudentsController;
use App\Http\Controllers\Api\Instructor\ReviewsController;
use App\Http\Controllers\Api\Instructor\InstructorProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Instructor\ResourcesFilesController;
use App\Http\Controllers\Api\Instructor\CourseSubmissionController;
use App\Http\Controllers\Api\Instructor\EarningsController;
use App\Http\Controllers\Api\Instructor\ManualQuizController;

Route::middleware(['auth:sanctum', 'role:instructor'])->prefix('instructor/courses/{course}/resources')->controller(ResourcesFilesController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'save');
    Route::get('/{resource}', 'show');
    Route::patch('/{resource}', 'save');
    Route::delete('/{resource}', 'destroy');
    Route::get('/{resource}/download', 'download');
});
Route::middleware(['auth:sanctum', 'role:student'])->prefix('courses/{course}/resources')->controller(ResourcesFilesController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/{resource}/download', 'download');
});


Route::middleware(['auth:sanctum', 'role:instructor'])
    ->prefix('instructor')
    ->group(function () {
        Route::get('/dashboard', OverviewController::class);
        Route::get('/earnings', EarningsController::class);
        Route::get('/courses', [MyCoursesController::class, 'index']);
        Route::post('/courses', [CourseDetailsPricingController::class, 'store']);
        Route::get('/courses/{course}', [CourseDetailsPricingController::class, 'show']);
        Route::put('/courses/{course}', [CourseDetailsPricingController::class, 'update']);
        Route::delete('/courses/{course}', [CourseDetailsPricingController::class, 'destroy']);
        Route::post('/courses/{course}/archive', [CourseDetailsPricingController::class, 'archive']);
        Route::post('/courses/{course}/thumbnail', [CourseDetailsPricingController::class, 'uploadThumbnail']);
        Route::get('/courses/{course}/submission-readiness', [CourseSubmissionController::class, 'readiness']);
        Route::get('/courses/{course}/submissions', [CourseSubmissionController::class, 'history']);
        Route::post('/courses/{course}/revisions', [CourseSubmissionController::class, 'beginRevision']);
        Route::post('/courses/{course}/submit', [CourseSubmissionController::class, 'submit']);

        Route::get('/students', [StudentsController::class, 'index']);
        Route::get('/reviews', [ReviewsController::class, 'index']);


        Route::get('/courses/{course}/quiz-sources', [AIQuizController::class, 'sources'])->whereNumber('course');
        Route::get('/quizzes', [AIQuizController::class, 'index']);
        Route::post('/quizzes', [AIQuizController::class, 'store']);
        Route::get('/quizzes/{quiz}', [AIQuizController::class, 'show'])->whereNumber('quiz');
        Route::put('/quizzes/{quiz}', [AIQuizController::class, 'update'])->whereNumber('quiz');
        Route::patch('/quizzes/{quiz}/publication', [AIQuizController::class, 'publication'])->whereNumber('quiz');
        Route::delete('/quizzes/{quiz}', [AIQuizController::class, 'destroy'])->whereNumber('quiz');

        Route::get('/manual-quizzes', [ManualQuizController::class, 'index']);
        Route::post('/manual-quizzes', [ManualQuizController::class, 'store']);
        Route::get('/manual-quizzes/{quiz}', [ManualQuizController::class, 'show'])->whereNumber('quiz');
        Route::put('/manual-quizzes/{quiz}', [ManualQuizController::class, 'update'])->whereNumber('quiz');
        Route::patch('/manual-quizzes/{quiz}/publication', [ManualQuizController::class, 'publication'])->whereNumber('quiz');
        Route::delete('/manual-quizzes/{quiz}', [ManualQuizController::class, 'destroy'])->whereNumber('quiz');

        Route::get('/courses/{course}/curriculum', [CurriculumBuilderController::class, 'show']);
        Route::post('/courses/{course}/sections', [CurriculumBuilderController::class, 'storeSection']);
        Route::patch('/courses/{course}/sections/order', [CurriculumBuilderController::class, 'reorderSections']);
        Route::patch('/sections/{section}', [CurriculumBuilderController::class, 'updateSection']);
        Route::delete('/sections/{section}', [CurriculumBuilderController::class, 'destroySection']);
        Route::post('/sections/{section}/lessons', [CurriculumBuilderController::class, 'storeLesson']);
        Route::patch('/sections/{section}/lessons/order', [CurriculumBuilderController::class, 'reorderLessons']);
        Route::patch('/lessons/{lesson}', [CurriculumBuilderController::class, 'updateLesson']);
        Route::delete('/lessons/{lesson}', [CurriculumBuilderController::class, 'destroyLesson']);

        Route::get('/courses/{course}/submissions', [\App\Http\Controllers\Api\Instructor\ProjectSubmissionController::class, 'index']);
        Route::patch('/courses/{course}/submissions/{submission}', [\App\Http\Controllers\Api\Instructor\ProjectSubmissionController::class, 'review']);

        Route::get('/courses/{course}/projects', [CodingProjectsController::class, 'index']);
        Route::post('/courses/{course}/projects', [CodingProjectsController::class, 'store']);
        Route::get('/courses/{course}/projects/{project}', [CodingProjectsController::class, 'show']);
        Route::patch('/courses/{course}/projects/{project}', [CodingProjectsController::class, 'update']);
        Route::delete('/courses/{course}/projects/{project}', [CodingProjectsController::class, 'destroy']);


        Route::get('/profile', [InstructorProfileController::class, 'show']);
    Route::post('/profile', [InstructorProfileController::class, 'update']); // POST لأن 
    Route::put('/profile/email', [InstructorProfileController::class, 'updateEmail']);
    Route::put('/profile/password', [InstructorProfileController::class, 'updatePassword']);
    });
