<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $adminToken;

    protected function beforeRefreshingDatabase(): void
    {
        if (
            !app()->environment('testing')
            || DB::connection()->getDriverName() !== 'mysql'
            || config('database.connections.mysql.database')
                !== 'programmer_lms_test'
        ) {
            throw new RuntimeException('Unsafe test database configuration.');
        }

        $connection = DB::selectOne(
            'SELECT DATABASE() AS db, CURRENT_USER() AS account'
        );

        if (
            $connection->db !== 'programmer_lms_test'
            || $connection->account !== 'programmer_lms_tester@localhost'
        ) {
            throw new RuntimeException('Unsafe test database connection.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_guest_cannot_access_user_management(): void
    {
        $this->getJson('/api/admin/users')->assertUnauthorized();

        $this->getJson('/api/admin/users/1')->assertUnauthorized();

        $this->patchJson('/api/admin/users/1/ban')->assertUnauthorized();

        $this->patchJson('/api/admin/users/1/unban')->assertUnauthorized();
    }

    public function test_non_admin_users_cannot_manage_users(): void
    {
        foreach (['student', 'instructor'] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'status' => 'active',
            ]);

            $token = $user->createToken('test')->plainTextToken;

            $headers = ['Authorization' => 'Bearer '.$token];

            Auth::forgetGuards();

            $this->getJson('/api/admin/users', $headers)
                ->assertForbidden();

            Auth::forgetGuards();

            $this->getJson(
                "/api/admin/users/{$user->id}",
                $headers
            )->assertForbidden();

            Auth::forgetGuards();

            $this->patchJson(
                "/api/admin/users/{$user->id}/ban",
                [],
                $headers
            )->assertForbidden();

            Auth::forgetGuards();

            $this->patchJson(
                "/api/admin/users/{$user->id}/unban",
                [],
                $headers
            )->assertForbidden();
        }
    }

    public function test_admin_can_list_all_user_roles(): void
    {
        User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        User::factory()->create([
            'role' => 'instructor',
            'status' => 'pending',
        ]);

        $this->getJson('/api/admin/users', $this->adminHeaders())
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'email',
                        'role',
                        'status',
                        'created_at',
                    ],
                ],
                'links',
                'meta',
            ]);
    }

    public function test_admin_can_search_by_name_email_and_phone(): void
    {
        $user = User::factory()->create([
            'name' => 'Unique Search Student',
            'email' => 'unique-search@example.com',
            'phone' => '0791234567',
            'role' => 'student',
        ]);

        foreach (
            ['Unique Search', 'unique-search@example.com', '0791234567']
            as $search
        ) {
            $this->getJson(
                '/api/admin/users?'.http_build_query(['search' => $search]),
                $this->adminHeaders()
            )
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $user->id);
        }
    }

    public function test_admin_can_combine_filters(): void
    {
        $target = User::factory()->create([
            'name' => 'Filter Target',
            'role' => 'student',
            'status' => 'banned',
            'created_at' => '2026-01-15 10:00:00',
        ]);

        User::factory()->create([
            'name' => 'Filter Target Instructor',
            'role' => 'instructor',
            'status' => 'banned',
            'created_at' => '2026-01-15 10:00:00',
        ]);

        User::factory()->create([
            'name' => 'Filter Target Old',
            'role' => 'student',
            'status' => 'banned',
            'created_at' => '2025-01-15 10:00:00',
        ]);

        $query = http_build_query([
            'search' => 'Filter Target',
            'role' => 'student',
            'status' => 'banned',
            'registered_from' => '2026-01-01',
            'registered_to' => '2026-01-31',
        ]);

        $this->getJson(
            '/api/admin/users?'.$query,
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $target->id);
    }

    public function test_admin_can_paginate_users(): void
    {
        User::factory()->count(20)->create([
            'role' => 'student',
        ]);

        $this->getJson(
            '/api/admin/users?role=student&per_page=5&page=2',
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
            'role' => 'owner',
            'status' => 'unknown',
            'per_page' => 101,
            'page' => 0,
            'registered_from' => '2026-12-31',
            'registered_to' => '2026-01-01',
        ]);

        $this->getJson(
            '/api/admin/users?'.$query,
            $this->adminHeaders()
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'role',
                'status',
                'per_page',
                'page',
                'registered_to',
            ]);
    }

    public function test_admin_can_view_user_without_sensitive_data(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
        ]);

        $response = $this->getJson(
            "/api/admin/users/{$user->id}",
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', $user->email);

        $data = $response->json('data');

        $this->assertArrayNotHasKey('password', $data);
        $this->assertArrayNotHasKey('remember_token', $data);
        $this->assertArrayNotHasKey('tokens', $data);
    }

    public function test_missing_users_return_not_found(): void
    {
        $id = 999999;

        $this->getJson(
            "/api/admin/users/{$id}",
            $this->adminHeaders()
        )->assertNotFound();

        $this->patchJson(
            "/api/admin/users/{$id}/ban",
            [],
            $this->adminHeaders()
        )->assertNotFound();

        $this->patchJson(
            "/api/admin/users/{$id}/unban",
            [],
            $this->adminHeaders()
        )->assertNotFound();
    }

    public function test_admin_cannot_ban_or_unban_admin_accounts(): void
    {
        $otherAdmin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        foreach ([$this->admin, $otherAdmin] as $target) {
            foreach (['ban', 'unban'] as $action) {
                $this->patchJson(
                    "/api/admin/users/{$target->id}/{$action}",
                    [],
                    $this->adminHeaders()
                )->assertForbidden();
            }

            $this->assertSame('active', $target->fresh()->status);
        }
    }

    public function test_banned_admin_cannot_manage_users(): void
    {
        $this->admin->status = 'banned';
        $this->admin->save();

        $this->getJson(
            '/api/admin/users',
            $this->adminHeaders()
        )->assertForbidden();
    }

    public function test_banning_student_revokes_all_tokens(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        $oldToken = $student->createToken('first')->plainTextToken;
        $student->createToken('second');

        $this->patchJson(
            "/api/admin/users/{$student->id}/ban",
            [],
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'banned');

        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'role' => 'student',
            'status' => 'banned',
        ]);

        $this->assertSame(0, $student->tokens()->count());

        Auth::forgetGuards();

        $this->getJson('/api/me', [
            'Authorization' => 'Bearer '.$oldToken,
        ])->assertUnauthorized();

        Auth::forgetGuards();

        $this->postJson('/api/login', [
            'email' => $student->email,
            'password' => 'password',
        ])->assertForbidden();

        $this->patchJson(
            "/api/admin/users/{$student->id}/unban",
            [],
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        Auth::forgetGuards();

        $this->getJson('/api/me', [
            'Authorization' => 'Bearer '.$oldToken,
        ])->assertUnauthorized();

        Auth::forgetGuards();

        $this->postJson('/api/login', [
            'email' => $student->email,
            'password' => 'password',
        ])->assertSuccessful();
    }

    public function test_instructor_unban_depends_on_latest_application(): void
    {
        $cases = [
            'approved' => 'active',
            'pending' => 'pending',
            'rejected' => 'pending',
            'missing' => 'pending',
        ];

        foreach ($cases as $applicationStatus => $expectedStatus) {
            $instructor = User::factory()->create([
                'role' => 'instructor',
                'status' => $applicationStatus === 'approved'
                    ? 'active'
                    : 'pending',
            ]);

            if ($applicationStatus !== 'missing') {
                $instructor->instructorApplications()->create([
                    'specialization' => 'Web Development',
                    'experience_years' => 3,
                    'status' => $applicationStatus,
                ]);
            }

            $instructor->createToken('instructor-test');

            $this->patchJson(
                "/api/admin/users/{$instructor->id}/ban",
                [],
                $this->adminHeaders()
            )
                ->assertOk()
                ->assertJsonPath('data.status', 'banned');

            $this->assertSame(0, $instructor->tokens()->count());

            $this->patchJson(
                "/api/admin/users/{$instructor->id}/unban",
                [],
                $this->adminHeaders()
            )
                ->assertOk()
                ->assertJsonPath('data.status', $expectedStatus)
                ->assertJsonPath('data.role', 'instructor');

            if ($applicationStatus !== 'missing') {
                $this->assertSame(
                    $applicationStatus,
                    $instructor->instructorApplications()->first()->status
                );
            }
        }
    }

    public function test_latest_application_overrides_older_approval(): void
    {
        $instructor = User::factory()->create([
            'role' => 'instructor',
            'status' => 'banned',
        ]);

        foreach (['approved', 'rejected'] as $status) {
            $instructor->instructorApplications()->create([
                'specialization' => 'Web Development',
                'experience_years' => 3,
                'status' => $status,
            ]);
        }

        $this->patchJson(
            "/api/admin/users/{$instructor->id}/unban",
            [],
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_repeated_ban_is_safe(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'banned',
        ]);

        $student->createToken('remaining-token');

        $this->patchJson(
            "/api/admin/users/{$student->id}/ban",
            [],
            $this->adminHeaders()
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'banned');

        $this->assertSame(0, $student->tokens()->count());
    }

    public function test_unban_revokes_remaining_tokens(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'banned',
        ]);

        $student->createToken('remaining-token');

        $this->patchJson(
            "/api/admin/users/{$student->id}/unban",
            [],
            $this->adminHeaders()
        )->assertOk();

        $this->assertSame(0, $student->tokens()->count());
    }

    public function test_unban_rejects_non_banned_users(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        $this->patchJson(
            "/api/admin/users/{$student->id}/unban",
            [],
            $this->adminHeaders()
        )->assertConflict();

        $this->assertSame('active', $student->fresh()->status);
    }
}