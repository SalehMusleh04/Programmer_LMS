<?php

use App\Http\Controllers\Admin\AdminProfileController;
use App\Http\Controllers\Admin\AnalyticsReportController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DashboardInsightsController;
use App\Http\Controllers\Admin\AdminAiController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\ReviewModerationController;
use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\InstructorApplicationController;
use App\Http\Controllers\Admin\InstructorApplicationReportingController;
use App\Http\Controllers\Admin\RoleAccountController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Api\Admin\CourseSubmissionController;
use App\Http\Controllers\Admin\UserReportingController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->middleware(['auth:sanctum', 'not.banned', 'role:admin'])
    ->group(function () {
        Route::get('/profile', [AdminProfileController::class, 'show']);
        Route::post('/profile', [AdminProfileController::class, 'update'])->middleware('throttle:10,1');
        Route::put('/profile/password', [AdminProfileController::class, 'password'])->middleware('throttle:6,1');
        Route::get('/dashboard', DashboardController::class);
        Route::get('/dashboard/insights', [DashboardInsightsController::class, 'show']);
        Route::get('/dashboard/insights/settings', [DashboardInsightsController::class, 'settings']);
        Route::put('/dashboard/insights/settings', [DashboardInsightsController::class, 'save'])->middleware('throttle:6,1');
        Route::post('/dashboard/insights/generate', [DashboardInsightsController::class, 'generate'])->middleware('throttle:4,1,dashboard-insights');
        Route::post('/dashboard/insights/refresh', [DashboardInsightsController::class, 'refresh'])->middleware('throttle:4,1,dashboard-insights');
        Route::post('/dashboard/insights/test', [DashboardInsightsController::class, 'test'])->middleware('throttle:4,1,dashboard-insights');
        Route::get('/reports/options/{entity}', [AnalyticsReportController::class, 'options'])
            ->whereIn('entity', ['categories', 'instructors', 'courses']);
        Route::get('/reports/users', [AnalyticsReportController::class, 'users']);
        Route::get('/reports/users/export', [AnalyticsReportController::class, 'exportUsers'])->middleware('throttle:10,1');
        Route::get('/reports/ai', [AnalyticsReportController::class, 'ai']);
        Route::get('/reports/ai/export', [AnalyticsReportController::class, 'exportAi'])->middleware('throttle:10,1');
        Route::get('/reports/{report}', [AnalyticsReportController::class, 'detail'])
            ->whereIn('report', ['instructors', 'courses', 'financial', 'learning']);
        Route::get('/reports/{report}/export', [AnalyticsReportController::class, 'exportDetail'])
            ->whereIn('report', ['instructors', 'courses', 'financial', 'learning'])->middleware('throttle:10,1');
        Route::get('/payments', [PaymentController::class, 'index']);
        Route::get('/payments/statistics', [PaymentController::class, 'statistics']);
        Route::get('/payments/course-options', [PaymentController::class, 'courseOptions']);
        Route::get('/payments/export', [PaymentController::class, 'export'])->middleware('throttle:10,1');
        Route::get('/payments/{id}', [PaymentController::class, 'show'])->whereNumber('id');

        Route::get('/reviews', [ReviewModerationController::class, 'index']);
        Route::get('/reviews/statistics', [ReviewModerationController::class, 'statistics']);
        Route::get('/reviews/{id}', [ReviewModerationController::class, 'show'])->whereNumber('id');
        Route::patch('/reviews/{id}/visibility', [ReviewModerationController::class, 'visibility'])->whereNumber('id');
        Route::post('/reviews/{id}/analysis', [ReviewModerationController::class, 'analysis'])->whereNumber('id')->middleware('throttle:6,1');

        Route::get('/ai/connection', [AdminAiController::class, 'connection']);
        Route::put('/ai/connection', [AdminAiController::class, 'saveConnection'])->middleware('throttle:6,1');
        Route::post('/ai/connection/test', [AdminAiController::class, 'testConnection'])->middleware('throttle:4,1');
        Route::get('/ai/models', [AdminAiController::class, 'models'])->middleware('throttle:12,1');
        Route::get('/ai/review-moderation', [AdminAiController::class, 'moderation']);
        Route::put('/ai/review-moderation', [AdminAiController::class, 'saveModeration']);
        Route::post('/ai/review-moderation/test-prompt', [AdminAiController::class, 'testPrompt'])->middleware('throttle:4,1');
        Route::get('/ai/review-moderation/usage', [AdminAiController::class, 'usage']);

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

        Route::get('/course-submissions', [CourseSubmissionController::class, 'index']);
        Route::get('/course-submissions/{submission}', [CourseSubmissionController::class, 'show'])->whereNumber('submission');
        Route::post('/course-submissions/{submission}/approve', [CourseSubmissionController::class, 'approve'])->whereNumber('submission');
        Route::post('/course-submissions/{submission}/reject', [CourseSubmissionController::class, 'reject'])->whereNumber('submission');
        Route::get('/course-submissions/{submission}/resources/{resource}/download', [CourseSubmissionController::class, 'downloadResource'])
            ->whereNumber('submission')->whereNumber('resource')->name('admin.course-submissions.resources.download');

        foreach (['instructors' => 'instructor', 'students' => 'student'] as $path => $role) {
            Route::get("/{$path}", [RoleAccountController::class, 'index'])->defaults('account_role', $role);
            Route::get("/{$path}/statistics", [RoleAccountController::class, 'statistics'])->defaults('account_role', $role);
            Route::get("/{$path}/export", [UserReportingController::class, 'export'])
                ->defaults('account_role', $role)->middleware('throttle:10,1');
            Route::get("/{$path}/{id}", [RoleAccountController::class, 'show'])->whereNumber('id')->defaults('account_role', $role);
            Route::patch("/{$path}/{id}/ban", [RoleAccountController::class, 'ban'])->whereNumber('id')->defaults('account_role', $role);
            Route::patch("/{$path}/{id}/unban", [RoleAccountController::class, 'unban'])->whereNumber('id')->defaults('account_role', $role);
        }

        Route::get('/categories', [CategoryController::class, 'index']);
        Route::get('/categories/statistics', [CategoryController::class, 'statistics']);
        Route::get('/categories/export', [CategoryController::class, 'export'])->middleware('throttle:10,1');
        Route::get('/categories/options', [CategoryController::class, 'options']);
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::get('/categories/{id}', [CategoryController::class, 'show'])->whereNumber('id');
        Route::patch('/categories/{id}', [CategoryController::class, 'update'])->whereNumber('id');
        Route::delete('/categories/{id}', [CategoryController::class, 'destroy'])->whereNumber('id');

        Route::get('/courses', [CourseController::class, 'index']);
        Route::get('/courses/statistics', [CourseController::class, 'statistics']);
        Route::get('/courses/export', [CourseController::class, 'export'])->middleware('throttle:10,1');
        Route::get('/courses/{id}', [CourseController::class, 'show'])->whereNumber('id');
        Route::patch('/courses/{id}/unpublish', [CourseController::class, 'unpublish'])->whereNumber('id');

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
