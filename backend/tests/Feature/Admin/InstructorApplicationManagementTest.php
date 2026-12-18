<?php

namespace Tests\Feature\Admin;

use App\Models\InstructorApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class InstructorApplicationManagementTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/admin/instructor-applications';

    private User $admin;

    private string $adminToken;

    protected function beforeRefreshingDatabase(): void
    {
        if (
            ! app()->environment('testing')
            || DB::connection()->getDriverName() !== 'mysql'
            || config('database.connections.mysql.database')
                !== 'programmer_lms_test'
        ) {
            throw new RuntimeException(
                'Unsafe test database configuration.'
            );
        }

        $connection = DB::selectOne(
            'SELECT DATABASE() AS db, CURRENT_USER() AS account'
        );

        if (
            $connection->db !== 'programmer_lms_test'
            || $connection->account !== 'programmer_lms_tester@localhost'
        ) {
            throw new RuntimeException(
                'Unsafe test database connection.'
            );
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Temporary registration for this test class only.
        if (! Route::has('admin.applications.test-registration')) {
            if (! collect(Route::getRoutes()->getRoutes())->contains(
                fn ($route) => $route->uri() === 'api/admin/instructor-applications'
                    && in_array('GET', $route->methods(), true)
            )) {
                Route::middleware('api')
                    ->prefix('api')
                    ->group(base_path('routes/admin.php'));
            }
        }

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->adminToken = $this->admin
            ->createToken('admin-test')
            ->plainTextToken;
    }

    private function adminHeaders(): array
    {
        Auth::forgetGuards();

        return [
            'Authorization' => 'Bearer '.$this->adminToken,
        ];
    }

    private function headersFor(User $user): array
    {
        Auth::forgetGuards();

        return [
            'Authorization' => 'Bearer '.
                $user->createToken('test')->plainTextToken,
        ];
    }

    private function instructor(
        string $status = 'pending'
    ): User {
        return User::factory()->create([
            'role' => 'instructor',
            'status' => $status,
        ]);
    }

    private function application(
        ?User $user = null,
        array $attributes = []
    ): InstructorApplication {
        $user ??= $this->instructor();

        $application = $user->instructorApplications()->make([
            'specialization' => 'Web Development',
            'experience_years' => 3,
            'status' => 'pending',
        ]);

        $application->forceFill($attributes);

        $application->save();

        return $application;
    }

    public function test_guest_cannot_access_applications(): void
    {
        $application = $this->application();

        $this->getJson(self::URL)
            ->assertUnauthorized();

        $this->getJson(self::URL."/{$application->id}")
            ->assertUnauthorized();

        $this->patchJson(
            self::URL."/{$application->id}/approve"
        )->assertUnauthorized();

        $this->patchJson(
            self::URL."/{$application->id}/reject",
            ['admin_note' => 'Rejected']
        )->assertUnauthorized();
    }

    public function test_only_active_admins_can_manage_applications(): void
    {
        $application = $this->application();

        $cases = [
            ['student', 'active'],
            ['instructor', 'active'],
            ['instructor', 'pending'],
            ['admin', 'pending'],
            ['admin', 'banned'],
        ];

        foreach ($cases as [$role, $status]) {
            $user = User::factory()->create([
                'role' => $role,
                'status' => $status,
            ]);

            $this->getJson(
                self::URL,
                $this->headersFor($user)
            )->assertForbidden();

            $this->getJson(
                self::URL."/{$application->id}",
                $this->headersFor($user)
            )->assertForbidden();

            $this->patchJson(
                self::URL."/{$application->id}/approve",
                [],
                $this->headersFor($user)
            )->assertForbidden();

            $this->patchJson(
                self::URL."/{$application->id}/reject",
                ['admin_note' => 'Rejected'],
                $this->headersFor($user)
            )->assertForbidden();
        }

        $this->assertSame(
            'pending',
            $application->fresh()->status
        );
    }

    public function test_admin_can_list_all_application_statuses(): void
    {
        foreach (['pending', 'approved', 'rejected'] as $status) {
            $this->application(null, [
                'status' => $status,
            ]);
        }

        $this->getJson(
            self::URL,
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'status',
                        'specialization',
                        'experience_years',
                        'user',
                        'reviewer',
                        'has_cv',
                        'cv_url',
                    ],
                ],
                'links',
                'meta',
            ]);
    }

    public function test_admin_can_search_by_name_and_email(): void
    {
        $user = $this->instructor();

        $user->update([
            'name' => 'Unique Instructor',
            'email' => 'unique-instructor@example.test',
        ]);

        $application = $this->application($user);

        $this->application();

        foreach ([
            'Unique Instructor',
            'unique-instructor@example.test',
        ] as $search) {
            $this->getJson(
                self::URL.'?'.http_build_query([
                    'search' => $search,
                ]),
                $this->adminHeaders()
            )
                ->assertOk()
                ->assertJsonPath('meta.total', 1)
                ->assertJsonPath(
                    'data.0.id',
                    $application->id
                );
        }
    }

    public function test_search_treats_wildcards_as_literal_characters(): void
    {
        $user = $this->instructor();

        $user->update([
            'name' => 'Instructor 100%',
        ]);

        $application = $this->application($user);

        $this->application();

        $this->getJson(
            self::URL.'?search=%25',
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $application->id);
    }

    public function test_admin_can_combine_filters(): void
    {
        $target = $this->application(null, [
            'specialization' => 'Laravel',
            'status' => 'pending',
            'created_at' => '2026-01-15 10:00:00',
        ]);

        $this->application(null, [
            'specialization' => 'React',
            'status' => 'pending',
            'created_at' => '2026-01-15 10:00:00',
        ]);

        $this->application(null, [
            'specialization' => 'Laravel',
            'status' => 'approved',
            'created_at' => '2026-01-15 10:00:00',
        ]);

        $this->application(null, [
            'specialization' => 'Laravel',
            'status' => 'pending',
            'created_at' => '2025-01-15 10:00:00',
        ]);

        $query = http_build_query([
            'specialization' => 'Laravel',
            'status' => 'pending',
            'submitted_from' => '2026-01-01',
            'submitted_to' => '2026-01-31',
        ]);

        $this->getJson(
            self::URL.'?'.$query,
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $target->id);
    }

    public function test_admin_can_paginate_applications(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->application();
        }

        $this->getJson(
            self::URL.'?per_page=5&page=2',
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonPath('meta.total', 20)
            ->assertJsonPath('meta.last_page', 4);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $query = http_build_query([
            'status' => 'invalid',
            'page' => 0,
            'per_page' => 101,
            'submitted_from' => '2026-12-31',
            'submitted_to' => '2026-01-01',
        ]);

        $this->getJson(
            self::URL.'?'.$query,
            $this->adminHeaders()
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'status',
                'page',
                'per_page',
                'submitted_to',
            ]);
    }

    public function test_admin_can_view_details_and_history(): void
    {
        $user = $this->instructor();

        $old = $this->application($user, [
            'status' => 'rejected',
            'admin_note' => 'Previous rejection.',
        ]);

        $current = $this->application($user);

        $this->application();

        $this->getJson(
            self::URL."/{$current->id}",
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.id', $current->id)
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('history.total', 1)
            ->assertJsonPath('history.data.0.id', $old->id)
            ->assertJsonPath(
                'history.data.0.admin_note',
                'Previous rejection.'
            );
    }

    public function test_sensitive_data_is_not_exposed(): void
    {
        $application = $this->application(null, [
            'cv_file' => 'cvs/private-document.pdf',
        ]);

        $this->getJson(
            self::URL."/{$application->id}",
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.has_cv', true)
            ->assertJsonMissingPath('data.cv_file')
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token')
            ->assertJsonMissingPath('data.user.tokens');
    }

    public function test_missing_applications_return_not_found(): void
    {
        $url = self::URL.'/999999';

        $this->getJson(
            $url,
            $this->adminHeaders()
        )->assertNotFound();

        $this->patchJson(
            $url.'/approve',
            [],
            $this->adminHeaders()
        )->assertNotFound();

        $this->patchJson(
            $url.'/reject',
            ['admin_note' => 'Rejected'],
            $this->adminHeaders()
        )->assertNotFound();
    }

    public function test_approval_activates_the_instructor(): void
    {
        $user = $this->instructor();

        $application = $this->application($user);

        $this->patchJson(
            self::URL."/{$application->id}/approve",
            [],
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.user.status', 'active')
            ->assertJsonPath('data.user.role', 'instructor')
            ->assertJsonPath('data.reviewed_by', $this->admin->id)
            ->assertJsonPath('data.admin_note', null);

        $this->assertNotNull(
            $application->fresh()->reviewed_at
        );

        $this->assertSame(
            'active',
            $user->fresh()->status
        );
    }

    public function test_rejection_keeps_instructor_pending(): void
    {
        $user = $this->instructor();

        $application = $this->application($user);

        $this->patchJson(
            self::URL."/{$application->id}/reject",
            ['admin_note' => 'Insufficient experience.'],
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.user.status', 'pending')
            ->assertJsonPath(
                'data.admin_note',
                'Insufficient experience.'
            )
            ->assertJsonPath('data.reviewed_by', $this->admin->id);

        $this->assertNotNull(
            $application->fresh()->reviewed_at
        );
    }

    public function test_rejection_requires_a_valid_reason(): void
    {
        $application = $this->application();

        foreach ([
            [],
            ['admin_note' => '   '],
            ['admin_note' => null],
            ['admin_note' => ['invalid']],
            ['admin_note' => str_repeat('a', 2001)],
        ] as $payload) {
            $this->patchJson(
                self::URL."/{$application->id}/reject",
                $payload,
                $this->adminHeaders()
            )
                ->assertUnprocessable()
                ->assertJsonValidationErrors('admin_note');
        }

        $this->assertSame(
            'pending',
            $application->fresh()->status
        );
    }

    public function test_approval_preserves_banned_account(): void
    {
        $user = $this->instructor('banned');

        $application = $this->application($user);

        $this->patchJson(
            self::URL."/{$application->id}/approve",
            [],
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.user.status', 'banned');

        $this->assertSame(
            'banned',
            $user->fresh()->status
        );
    }

    public function test_rejection_preserves_banned_account(): void
    {
        $user = $this->instructor('banned');

        $application = $this->application($user);

        $this->patchJson(
            self::URL."/{$application->id}/reject",
            ['admin_note' => 'Rejected'],
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.user.status', 'banned');
    }

    public function test_reviewed_application_cannot_be_reviewed_again(): void
    {
        $application = $this->application();

        $url = self::URL."/{$application->id}";

        $this->patchJson(
            $url.'/approve',
            [],
            $this->adminHeaders()
        )->assertOk();

        $this->patchJson(
            $url.'/approve',
            [],
            $this->adminHeaders()
        )->assertConflict();

        $this->patchJson(
            $url.'/reject',
            ['admin_note' => 'Changed decision'],
            $this->adminHeaders()
        )->assertConflict();

        $this->assertSame(
            'approved',
            $application->fresh()->status
        );

        $this->assertNull(
            $application->fresh()->admin_note
        );
    }

    public function test_older_pending_application_can_be_reviewed(): void
    {
        $user = $this->instructor();

        $older = $this->application($user);

        $latest = $this->application($user);

        $this->patchJson(
            self::URL."/{$older->id}/approve",
            [],
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.user.status', 'pending');

        $this->assertSame(
            'pending',
            $latest->fresh()->status
        );

        $this->patchJson(
            self::URL."/{$latest->id}/approve",
            [],
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.user.status', 'active');
    }

    public function test_rejecting_older_application_preserves_latest_approval(): void
    {
        $user = $this->instructor('active');

        $older = $this->application($user);

        $this->application($user, [
            'status' => 'approved',
        ]);

        $this->patchJson(
            self::URL."/{$older->id}/reject",
            ['admin_note' => 'Old application rejected'],
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.user.status', 'active');
    }

    public function test_administrative_fields_cannot_be_injected(): void
    {
        $user = $this->instructor();

        $application = $this->application($user);

        $this->patchJson(
            self::URL."/{$application->id}/approve",
            [
                'status' => 'rejected',
                'role' => 'admin',
                'user_id' => $this->admin->id,
                'reviewed_by' => $user->id,
                'reviewed_at' => '2000-01-01',
                'admin_note' => 'Injected note',
            ],
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.user.role', 'instructor')
            ->assertJsonPath('data.reviewed_by', $this->admin->id)
            ->assertJsonPath('data.admin_note', null);

        $this->assertNotSame(
            '2000-01-01',
            $application->fresh()->reviewed_at->toDateString()
        );
    }

    public function test_non_instructor_application_cannot_be_approved(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        $application = $this->application($student);

        $this->patchJson(
            self::URL."/{$application->id}/approve",
            [],
            $this->adminHeaders()
        )->assertConflict();

        $this->assertSame(
            'pending',
            $application->fresh()->status
        );

        $this->assertSame(
            'student',
            $student->fresh()->role
        );
    }

    public function test_review_is_rolled_back_when_user_update_fails(): void
    {
        $user = $this->instructor();

        $application = $this->application($user);

        User::updating(function (User $model) use ($user) {
            if (
                $model->id === $user->id
                && $model->isDirty('status')
            ) {
                throw new RuntimeException(
                    'Simulated account update failure.'
                );
            }
        });

        $this->patchJson(
            self::URL."/{$application->id}/approve",
            [],
            $this->adminHeaders()
        )->assertStatus(500);

        $this->assertSame(
            'pending',
            $application->fresh()->status
        );

        $this->assertNull(
            $application->fresh()->reviewed_by
        );

        $this->assertNull(
            $application->fresh()->reviewed_at
        );

        $this->assertSame(
            'pending',
            $user->fresh()->status
        );
    }

    public function test_admin_can_access_existing_private_cv(): void
    {
        Storage::fake('local');

        $path = 'cvs/test-cv.pdf';

        Storage::disk('local')->put(
            $path,
            '%PDF-1.4 test document'
        );

        $application = $this->application(null, [
            'cv_file' => $path,
        ]);

        $this->get(
            "/api/instructor-applications/{$application->id}/cv",
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_cv_is_accessible_to_the_applicant_only_or_admin(): void
    {
        Storage::fake('local');

        $path = 'cvs/owner-cv.pdf';

        Storage::disk('local')->put(
            $path,
            '%PDF-1.4 test document'
        );

        $owner = $this->instructor();

        $application = $this->application($owner, [
            'cv_file' => $path,
        ]);

        $url = "/api/instructor-applications/{$application->id}/cv";

        $this->getJson($url)
            ->assertUnauthorized();

        $this->get(
            $url,
            $this->headersFor($owner)
        )->assertOk();

        $other = $this->instructor('active');

        $this->getJson(
            $url,
            $this->headersFor($other)
        )->assertForbidden();

        $owner->status = 'banned';
        $owner->save();

        $this->getJson(
            $url,
            $this->headersFor($owner)
        )->assertForbidden();
    }

    public function test_missing_cv_returns_not_found(): void
    {
        Storage::fake('local');

        $application = $this->application(null, [
            'cv_file' => 'cvs/missing.pdf',
        ]);

        $this->getJson(
            "/api/instructor-applications/{$application->id}/cv",
            $this->adminHeaders()
        )->assertNotFound();
    }
}
