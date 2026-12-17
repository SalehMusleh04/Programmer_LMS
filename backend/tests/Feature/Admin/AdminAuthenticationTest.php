<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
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

    public function test_admin_can_log_in_and_use_the_issued_token(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $response = $this->postJson('/api/admin/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('user.id', $admin->id)
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonStructure(['token']);

        $this->withToken($response->json('token'))->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('id', $admin->id)
            ->assertJsonPath('role', 'admin');
    }

    public function test_admin_login_rejects_incorrect_credentials(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->postJson('/api/admin/login', [
            'email' => $admin->email,
            'password' => 'incorrect-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_cannot_use_admin_login(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'status' => 'active']);

        $this->postJson('/api/admin/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public static function nonAdminRoles(): array
    {
        return [
            'student' => ['student'],
            'instructor' => ['instructor'],
        ];
    }

    public function test_admin_cannot_use_shared_login(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->postJson('/api/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_public_registration_cannot_create_an_admin(): void
    {
        $email = 'admin-registration@example.test';

        $this->postJson('/api/register', [
            'name' => 'Admin registration test',
            'email' => $email,
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'admin',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');

        $this->assertDatabaseMissing('users', ['email' => $email]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_me_rejects_a_missing_token(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_me_rejects_an_invalid_token(): void
    {
        $this->withToken('invalid-token')->getJson('/api/me')->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $current = $admin->createToken('current');
        $other = $admin->createToken('other');

        $this->withToken($current->plainTextToken)->postJson('/api/logout')->assertOk();
        $this->assertModelMissing($current->accessToken);

        // Force Sanctum to resolve the Bearer token again for each request.
        Auth::forgetGuards();
        $this->getJson('/api/me')->assertUnauthorized();

        Auth::forgetGuards();
        $this->withToken($other->plainTextToken)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('id', $admin->id);
    }

    public function test_token_issued_before_a_ban_is_rejected_without_revocation(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $token = $admin->createToken('before-ban');

        $this->withToken($token->plainTextToken)->getJson('/api/me')->assertOk();

        $admin->forceFill(['status' => 'banned'])->save();
        Auth::forgetGuards();

        $this->getJson('/api/me')->assertForbidden()->assertJsonPath('message', 'Account banned');
        $this->assertModelExists($token->accessToken);
    }

    public function test_banned_admin_can_log_out_with_an_existing_token(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $token = $admin->createToken('before-ban');
        $admin->forceFill(['status' => 'banned'])->save();

        $this->withToken($token->plainTextToken)->postJson('/api/logout')->assertOk();
        $this->assertModelMissing($token->accessToken);

        Auth::forgetGuards();
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_admin_login_is_rate_limited_after_five_requests(): void
    {
        // Use a separate client identity so other login cases do not consume this limit.
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $credentials = ['email' => 'rate-limit@example.test', 'password' => 'password'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/admin/login', $credentials)->assertUnprocessable();
        }

        $this->postJson('/api/admin/login', $credentials)->assertStatus(429);
    }
}
