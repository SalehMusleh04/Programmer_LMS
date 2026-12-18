<?php

use App\Http\Controllers\Admin\InstructorApplicationController;
use App\Http\Controllers\Admin\InstructorApplicationReportingController;
use App\Http\Controllers\Admin\RoleAccountController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserReportingController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->middleware(['auth:sanctum', 'not.banned', 'role:admin'])
    ->group(function () {

        // User Management
        Route::get('/users', [UserController::class, 'index']);

        Route::get('/users/statistics', [UserReportingController::class, 'statistics']);

        Route::get('/users/export', [UserReportingController::class, 'export'])
            ->middleware('throttle:10,1');

        Route::get('/users/{id}', [UserController::class, 'show'])
            ->whereNumber('id');

        Route::patch('/users/{id}/ban', [UserController::class, 'ban'])
            ->whereNumber('id');

        Route::patch('/users/{id}/unban', [UserController::class, 'unban'])
            ->whereNumber('id');

        foreach (['instructors' => 'instructor', 'students' => 'student'] as $path => $role) {
            Route::get("/{$path}", [RoleAccountController::class, 'index'])->defaults('account_role', $role);
            Route::get("/{$path}/statistics", [RoleAccountController::class, 'statistics'])->defaults('account_role', $role);
            Route::get("/{$path}/export", [UserReportingController::class, 'export'])
                ->defaults('account_role', $role)->middleware('throttle:10,1');
            Route::get("/{$path}/{id}", [RoleAccountController::class, 'show'])->whereNumber('id')->defaults('account_role', $role);
            Route::patch("/{$path}/{id}/ban", [RoleAccountController::class, 'ban'])->whereNumber('id')->defaults('account_role', $role);
            Route::patch("/{$path}/{id}/unban", [RoleAccountController::class, 'unban'])->whereNumber('id')->defaults('account_role', $role);
        }

        // Instructor Applications Management
        Route::get('/instructor-applications', [
            InstructorApplicationController::class,
            'index',
        ]);

        Route::get('/instructor-applications/statistics', [InstructorApplicationReportingController::class, 'statistics']);
        Route::get('/instructor-applications/export', [InstructorApplicationReportingController::class, 'export'])
            ->middleware('throttle:10,1');
        Route::get('/instructor-applications/specializations', [InstructorApplicationReportingController::class, 'specializations']);

        Route::get('/instructor-applications/{id}', [
            InstructorApplicationController::class,
            'show',
        ])->whereNumber('id');

        Route::patch('/instructor-applications/{id}/approve', [
            InstructorApplicationController::class,
            'approve',
        ])->whereNumber('id');

        Route::patch('/instructor-applications/{id}/reject', [
            InstructorApplicationController::class,
            'reject',
        ])->whereNumber('id');
    });
