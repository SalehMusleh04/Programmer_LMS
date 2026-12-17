<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('/admin/login', [AuthController::class, 'adminLogin'])->middleware('throttle:5,1');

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