<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_authorization_safe_updates_and_email_confirmation(): void
    {
        $this->getJson('/api/admin/profile')->assertUnauthorized();
        $student = User::factory()->create(['role' => 'student']);
        Sanctum::actingAs($student);
        $this->getJson('/api/admin/profile')->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/profile')->assertOk()->assertJsonPath('data.role', 'admin')->assertJsonMissingPath('data.password');
        $this->postJson('/api/admin/profile', ['name' => 'Updated Name'])->assertOk()->assertJsonPath('data.name', 'Updated Name');
        $this->postJson('/api/admin/profile', ['role' => 'student', 'created_at' => '2026-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors(['role', 'created_at']);
        $this->postJson('/api/admin/profile', ['email' => $student->email, 'current_password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/admin/profile', ['email' => $admin->email])->assertOk();
        $this->postJson('/api/admin/profile', ['email' => 'updated@example.test', 'current_password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson('/api/admin/profile', ['email' => 'updated@example.test', 'current_password' => 'password'])
            ->assertOk()->assertJsonPath('data.email_verified_at', null);
        $this->assertSame('updated@example.test', $admin->fresh()->email);
    }

    public function test_password_confirmation_and_avatar_replacement(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        Sanctum::actingAs($admin);
        $this->putJson('/api/admin/profile/password', ['current_password' => 'password', 'password' => 'new-password',
            'password_confirmation' => 'different'])->assertUnprocessable();
        $this->putJson('/api/admin/profile/password', ['current_password' => 'password', 'password' => 'new-password',
            'password_confirmation' => 'new-password'])->assertOk();
        $this->assertTrue(Hash::check('new-password', $admin->fresh()->password));

        $original = $this->post('/api/admin/profile', ['avatar' => UploadedFile::fake()->image('one.png')], ['Accept' => 'application/json'])
            ->assertOk()->json('data.avatar');
        $this->post('/api/admin/profile', ['avatar' => UploadedFile::fake()->create('script.svg', 5, 'image/svg+xml')], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $this->post('/api/admin/profile', ['avatar' => UploadedFile::fake()->image('large.png')->size(2049)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('avatar');
        Storage::disk('public')->assertExists($original);
        $replacement = $this->post('/api/admin/profile', ['avatar' => UploadedFile::fake()->image('two.jpg')], ['Accept' => 'application/json'])
            ->assertOk()->json('data.avatar');
        Storage::disk('public')->assertExists($replacement);
        Storage::disk('public')->assertMissing($original);
    }
}
