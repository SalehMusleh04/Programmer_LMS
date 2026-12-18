<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\UserController;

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
    });