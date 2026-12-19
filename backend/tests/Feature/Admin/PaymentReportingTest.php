<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentReportingTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_decimals_scope_and_read_only_details(): void
    {
        $this->getJson('/api/admin/payments')->assertUnauthorized();
        $student = User::factory()->create(['name' => '=Spreadsheet', 'role' => 'student', 'status' => 'active']);
        Sanctum::actingAs($student);
        $this->getJson('/api/admin/payments')->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));

        $teacher = User::factory()->create(['role' => 'instructor']);
        $course = Course::create(['title' => 'Payment course', 'instructor_id' => $teacher->id, 'status' => 'draft']);
        foreach ([['0.10', 'usd', 'paid'], ['0.20', 'usd', 'paid'], ['5.00', 'usd', 'pending'], ['9.00', 'eur', 'paid']] as $index => [$amount, $currency, $status]) {
            Payment::create(['user_id' => $student->id, 'course_id' => $course->id,
                'stripe_session_id' => "cs_phase_test_{$index}", 'amount' => $amount, 'currency' => $currency, 'status' => $status])
                ->forceFill(['created_at' => '2026-12-19 10:00:00'])->save();
        }

        $this->getJson('/api/admin/payments/statistics?currency=usd&from=2026-12-19&to=2026-12-19&status=pending')
            ->assertOk()->assertJsonPath('data.total', 3)->assertJsonPath('data.paid', 2)->assertJsonPath('data.pending', 1)
            ->assertJsonPath('data.courses.0.paid_count', 2)->assertJsonCount(1, 'data.trend')
            ->assertJsonPath('data.revenue', '0.30');
        $this->getJson('/api/admin/payments/statistics?currency=eur')->assertJsonPath('data.total', 1)->assertJsonPath('data.revenue', '9.00');
        $this->getJson('/api/admin/payments/statistics?from=2026-12-20')->assertJsonPath('data.total', 0);

        $params = "currency=usd&status=paid&course_id={$course->id}&search=Spreadsheet&sort=amount_desc&per_page=1";
        $row = $this->getJson('/api/admin/payments?'.$params)->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.amount', '0.20')
            ->assertJsonMissingPath('data.0.stripe_session_id')->json('data.0.id');
        $this->getJson('/api/admin/payments/'.$row)->assertOk()->assertJsonPath('data.stripe_session_id', 'cs_phase_test_1');
        $this->getJson('/api/admin/payments/course-options?search=Payment')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/admin/payments?sort=unsupported')->assertUnprocessable();
        $response = $this->get('/api/admin/payments/export?'.$params)->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=Spreadsheet", $csv);
        $this->assertStringContainsString('0.10', $csv);
        $this->assertStringContainsString('0.20', $csv);
        $this->assertStringNotContainsString('9.00', $csv);
    }
}
