<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\StripeWebhookController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\InstructorController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\Instructor\AIQuizController;
use App\Http\Controllers\Api\StudentAIQuizController;
use App\Http\Controllers\Api\Instructor\QuizGradingController;
use App\Http\Controllers\Api\Instructor\QuizReviewController;

use App\Http\Controllers\Api\CertificateController;
use App\Http\Controllers\Api\InstructorApplicationController;

if (is_file(__DIR__.'/admin.php')) {
    require __DIR__.'/admin.php';
}

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('/admin/login', [AuthController::class, 'adminLogin'])->middleware('throttle:5,1');



// public pages (no login needed)
Route::get('/home', [HomeController::class, 'index']);
Route::get('/courses',    [CourseController::class, 'index']);
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/{type}/{id}/reviews', [ReviewController::class, 'index'])
    ->whereIn('type', ['courses', 'instructors'])
    ->whereNumber('id');

Route::get('/instructors/{id}', [InstructorController::class, 'show'])->whereNumber('id');
Route::post('/stripe/webhook', [StripeWebhookController::class, 'handle']);
Route::get('/certificates/verify/{code}', [CertificateController::class, 'verify']);
Route::get('/certificates/{code}/pdf',    [CertificateController::class, 'pdf']);


Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me'])
        ->middleware('not.banned');

    Route::post('/logout', [AuthController::class, 'logout']);

    // instructor CV: admin or the applicant only (private disk)
    Route::get('/instructor-applications/{application}/cv', [InstructorApplicationController::class, 'cv'])
        ->middleware('not.banned');
});

Route::middleware(['auth:sanctum', 'not.banned', 'role:instructor'])->prefix('instructor')->group(function () {
    Route::get('/quizzes/{quiz}/attempts', [QuizGradingController::class, 'index'])->whereNumber('quiz');
    Route::get('/quizzes/{quiz}/attempts/{attempt}/grading', [QuizGradingController::class, 'show'])
        ->whereNumber(['quiz', 'attempt']);
    Route::post('/quizzes/{quiz}/attempts/{attempt}/grading/retry', [QuizGradingController::class, 'retry'])
        ->whereNumber(['quiz', 'attempt'])->middleware('throttle:5,1,quiz-grade');
    Route::prefix('/quizzes/{quiz}/attempts/{attempt}/review')->whereNumber(['quiz', 'attempt'])->group(function () {
        Route::get('/', [QuizReviewController::class, 'show']);
        Route::patch('/', [QuizReviewController::class, 'update']);
        Route::post('/approve', [QuizReviewController::class, 'approve']);
        Route::post('/publish', [QuizReviewController::class, 'publish']);
    });
    Route::get('/quizzes/{quiz}/blueprint', [AIQuizController::class, 'blueprint'])->whereNumber('quiz');
    Route::post('/quizzes/{quiz}/blueprint', [AIQuizController::class, 'generateBlueprint'])
        ->whereNumber('quiz')->middleware('throttle:5,1');
});

Route::middleware(['auth:sanctum', 'not.banned', 'role:admin'])->prefix('admin')->group(function () {
    // routes الأدمن
});
require __DIR__.'/saleh.php';
Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
    // routes الأدمن
});

Route::middleware(['auth:sanctum', 'role:student'])->group(function () {
    Route::prefix('courses/{course}/ai-quizzes')->whereNumber('course')->middleware('not.banned')->group(function () {
        Route::get('/', [StudentAIQuizController::class, 'index']);
        Route::post('/{quiz}/attempts', [StudentAIQuizController::class, 'start'])
            ->whereNumber('quiz')->middleware('throttle:5,1,ai-start');
        Route::get('/{quiz}/attempts/{attempt}', [StudentAIQuizController::class, 'show'])
            ->whereNumber(['quiz', 'attempt']);
        Route::get('/{quiz}/attempts/{attempt}/result', [StudentAIQuizController::class, 'result'])
            ->whereNumber(['quiz', 'attempt']);
        Route::put('/{quiz}/attempts/{attempt}/answers', [StudentAIQuizController::class, 'saveAnswers'])
            ->whereNumber(['quiz', 'attempt']);
        Route::post('/{quiz}/attempts/{attempt}/submit', [StudentAIQuizController::class, 'submit'])
            ->whereNumber(['quiz', 'attempt']);
    });

    Route::post('/courses/{course}/checkout', [PaymentController::class, 'checkout']);
    Route::get('/payments/{sessionId}',       [PaymentController::class, 'status']);
    Route::post('/{type}/{id}/reviews', [ReviewController::class, 'store'])
    ->whereIn('type', ['courses', 'instructors'])
    ->whereNumber('id');
    Route::delete('/reviews/{review}', [ReviewController::class, 'destroy']);

    Route::get('/profile',           [ProfileController::class, 'show']);
    Route::post('/profile',          [ProfileController::class, 'update']);
    Route::put('/profile/password',  [ProfileController::class, 'updatePassword']);
    Route::get('/profile/payments',  [ProfileController::class, 'payments']);
    Route::get('/my-certificates', [CertificateController::class, 'index']);
});

require __DIR__.'/raghad.php';

require __DIR__.'/admin.php';
