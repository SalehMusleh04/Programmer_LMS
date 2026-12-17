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
<<<<<<< HEAD

Route::get('/instructors/{id}', [InstructorController::class, 'show'])->whereNumber('id');
=======
>>>>>>> 6f7bc94f85d094e7d7aa00a321e55d9e1e252695
Route::post('/stripe/webhook', [StripeWebhookController::class, 'handle']);


Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me'])
        ->middleware('not.banned');

    Route::post('/logout', [AuthController::class, 'logout']);
});

// مثال للفريق
Route::middleware(['auth:sanctum', 'not.banned', 'role:instructor'])->prefix('instructor')->group(function () {
    // routes المدرّس
});

Route::middleware(['auth:sanctum', 'not.banned', 'role:admin'])->prefix('admin')->group(function () {
    // routes الأدمن
});
require __DIR__.'/saleh.php';
Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
    // routes الأدمن
});

Route::middleware(['auth:sanctum', 'role:student'])->group(function () {
    Route::post('/courses/{course}/checkout', [PaymentController::class, 'checkout']);
    Route::get('/payments/{sessionId}',       [PaymentController::class, 'status']);
    Route::post('/{type}/{id}/reviews', [ReviewController::class, 'store'])
    ->whereIn('type', ['courses', 'instructors'])
    ->whereNumber('id');
Route::delete('/reviews/{review}', [ReviewController::class, 'destroy']);
});

require __DIR__.'/raghad.php';
