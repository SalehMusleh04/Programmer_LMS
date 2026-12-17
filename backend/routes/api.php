<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\CategoryController;

use App\Http\Controllers\Api\AuthController;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('/admin/login', [AuthController::class, 'adminLogin'])->middleware('throttle:5,1');



// public pages (no login needed)
Route::get('/home', [HomeController::class, 'index']);
Route::get('/courses',    [CourseController::class, 'index']);
Route::get('/categories', [CategoryController::class, 'index']);


Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me',      [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
});

// مثال للفريق
Route::middleware(['auth:sanctum', 'role:instructor'])->prefix('instructor')->group(function () {
    // routes المدرّس
});
Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
    // routes الأدمن
});
