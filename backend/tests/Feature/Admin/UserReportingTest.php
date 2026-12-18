<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class UserReportingTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (
            ! app()->environment('testing')
            || DB::connection()->getDriverName() !== 'mysql'
            || config('database.connections.mysql.database') !== 'programmer_lms_test'
        ) {
            throw new RuntimeException('Unsafe test database configuration.');
        }

        $connection = DB::selectOne('SELECT DATABASE() AS db, CURRENT_USER() AS account');

        if ($connection->db !== 'programmer_lms_test'
            || $connection->account !== 'programmer_lms_tester@localhost') {
            throw new RuntimeException('Unsafe test database connection.');
        }
    }

    private function headers(User $user): array
    {
        Auth::forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('report-test')->plainTextToken];
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'status' => 'active']);
    }

    public function test_reporting_endpoints_require_authentication_and_admin_role(): void
    {
        foreach (['statistics', 'export'] as $endpoint) {
            $this->getJson('/api/admin/users/'.$endpoint)->assertUnauthorized();
        }

        foreach (['student', 'instructor'] as $role) {
            $user = User::factory()->create(['role' => $role, 'status' => 'active']);
            foreach (['statistics', 'export'] as $endpoint) {
                $this->getJson('/api/admin/users/'.$endpoint, $this->headers($user))->assertForbidden();
            }
        }

        $banned = User::factory()->create(['role' => 'admin', 'status' => 'banned']);
        foreach (['statistics', 'export'] as $endpoint) {
            $this->getJson('/api/admin/users/'.$endpoint, $this->headers($banned))->assertForbidden();
        }

        $pending = User::factory()->create(['role' => 'admin', 'status' => 'pending']);
        foreach (['statistics', 'export'] as $endpoint) {
            $this->getJson('/api/admin/users/'.$endpoint, $this->headers($pending))->assertForbidden();
        }
    }

    public function test_statistics_return_real_counts_and_zero_filled_thirty_day_utc_trend(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-18 12:00:00', 'UTC'));

        $admin = $this->admin();

        User::factory()->create(['role' => 'student', 'status' => 'active', 'created_at' => '2026-12-10 15:00:00']);
        User::factory()->create(['role' => 'instructor', 'status' => 'pending', 'created_at' => '2026-11-19 00:00:00']);
        User::factory()->create(['role' => 'student', 'status' => 'banned', 'created_at' => '2026-11-18 23:59:59']);

        $response = $this->getJson('/api/admin/users/statistics', $this->headers($admin))
            ->assertOk()
            ->assertJsonPath('data.total', 4)
            ->assertJsonPath('data.active', 2)
            ->assertJsonPath('data.pending', 1)
            ->assertJsonPath('data.banned', 1)
            ->assertJsonCount(30, 'data.registrations')
            ->assertJsonPath('data.registrations.0.date', '2026-11-19')
            ->assertJsonPath('data.registrations.0.count', 1)
            ->assertJsonPath('data.registrations.1.count', 0)
            ->assertJsonPath('data.registrations.29.date', '2026-12-18')
            ->assertJsonPath('data.registrations.29.count', 1);

        $this->assertSame(3, array_sum(array_column($response->json('data.registrations'), 'count')));
        $this->travelBack();
    }

    public function test_export_uses_list_filters_ignores_pagination_and_excludes_contact_and_secret_fields(): void
    {
        $admin = $this->admin();

        $target = User::factory()->create([
            'name' => '=1+2',
            'email' => 'private@example.com',
            'phone' => '0791234567',
            'bio' => 'Private biography',
            'role' => 'student',
            'status' => 'active',
            'created_at' => '2026-12-10 09:00:00',
        ]);

        $other = User::factory()->create([
            'name' => 'Second target',
            'role' => 'student',
            'status' => 'active',
            'created_at' => '2026-12-10 10:00:00',
        ]);

        User::factory()->create(['role' => 'instructor', 'status' => 'active', 'created_at' => '2026-12-10 10:00:00']);
        User::factory()->create(['role' => 'student', 'status' => 'banned', 'created_at' => '2026-12-10 10:00:00']);

        $filters = [
            'role' => 'student',
            'status' => 'active',
            'registered_from' => '2026-12-10',
            'registered_to' => '2026-12-10',
            'page' => 1,
            'per_page' => 1,
        ];

        $query = http_build_query($filters);
        $this->getJson('/api/admin/users?'.$query, $this->headers($admin))
            ->assertOk()->assertJsonPath('meta.total', 2);

        $response = $this->getJson('/api/admin/users/export?'.$query, $this->headers($admin))
            ->assertOk()->assertDownload('athar-users.csv');
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));

        $csv = $response->streamedContent();
        $this->assertStringContainsString('ID,Name,Role,Status,"Joined Date (UTC)"', $csv);
        $this->assertStringContainsString($target->id.",'=1+2,student,active,2026-12-10", $csv);
        $this->assertStringContainsString($other->id.',"Second target",student,active,2026-12-10', $csv);
        $this->assertStringNotContainsString('private@example.com', $csv);
        $this->assertStringNotContainsString('0791234567', $csv);
        $this->assertStringNotContainsString('Private biography', $csv);
        $this->assertStringNotContainsString('password', $csv);
        $this->assertCount(3, explode("\n", rtrim($csv)));
    }

    public function test_export_handles_empty_results_and_invalid_filters(): void
    {
        $admin = $this->admin();
        $response = $this->getJson('/api/admin/users/export?search=NothingMatches12345', $this->headers($admin))
            ->assertOk();
        $this->assertCount(1, explode("\n", rtrim($response->streamedContent())));

        $this->getJson('/api/admin/users/export?role=invalid', $this->headers($admin))
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->getJson('/api/admin/users/export?registered_from=2026-12-18&registered_to=2026-12-01', $this->headers($admin))
            ->assertUnprocessable()->assertJsonValidationErrors('registered_to');
    }
}
