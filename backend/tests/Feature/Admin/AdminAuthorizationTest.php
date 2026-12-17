<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AdminAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $database = DB::connection();

        if (! app()->environment('testing')
            || $database->getDriverName() !== 'mysql'
            || $database->getDatabaseName() !== 'programmer_lms_test'
            || $database->getPdo()->query('SELECT DATABASE()')->fetchColumn() !== 'programmer_lms_test') {
            throw new RuntimeException('RefreshDatabase requires the programmer_lms_test MySQL database.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/api/admin/test-authorization', static fn () => response()->noContent())
            ->middleware(['api', 'auth:sanctum', 'not.banned', 'role:admin']);
    }

    public function test_admin_route_requires_authentication(): void
    {
        $this->getJson('/api/admin/test-authorization')->assertUnauthorized();
    }

    #[DataProvider('accountPermissions')]
    public function test_admin_route_checks_role_and_status(
        string $role,
        string $status,
        int $expectedStatus,
        ?string $message,
    ): void {
        $user = User::factory()->create(['role' => $role, 'status' => $status]);
        $token = $user->createToken('authorization-test')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/admin/test-authorization')
            ->assertStatus($expectedStatus);

        if ($message !== null) {
            $response->assertJsonPath('message', $message);
        }
    }

    public static function accountPermissions(): array
    {
        return [
            'active admin' => ['admin', 'active', 204, null],
            'active student' => ['student', 'active', 403, 'Forbidden'],
            'active instructor' => ['instructor', 'active', 403, 'Forbidden'],
            'pending admin' => ['admin', 'pending', 403, 'Account not active'],
            'banned admin' => ['admin', 'banned', 403, 'Account banned'],
        ];
    }
}
