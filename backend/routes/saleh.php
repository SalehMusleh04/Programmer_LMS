<?php

use App\Http\Controllers\Api\InstructorPortalController;
use Illuminate\Support\Facades\Route;

// Instructor dashboard routes are kept here to avoid conflicts with team members' routes.
Route::middleware(['auth:sanctum', 'role:instructor'])
    ->prefix('instructor')
    ->group(function () {
        Route::get('/dashboard', [InstructorPortalController::class, 'dashboard']);
        Route::get('/courses', [InstructorPortalController::class, 'index']);
    });
