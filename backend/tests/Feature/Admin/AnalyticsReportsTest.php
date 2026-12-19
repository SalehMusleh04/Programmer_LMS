<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AnalyticsReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_and_exports_use_admin_authorization_and_real_filters(): void
    {
        $this->getJson('/api/admin/reports/users')->assertUnauthorized();
        $student = User::factory()->create(['role' => 'student', 'created_at' => '2026-12-01']);
        Sanctum::actingAs($student);
        $this->getJson('/api/admin/reports/financial')->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $teacher = User::factory()->create(['role' => 'instructor', 'created_at' => '2026-12-01']);
        $course = Course::create(['title' => '=Course', 'status' => 'published', 'instructor_id' => $teacher->id])
            ->forceFill(['created_at' => '2026-12-01']);
        $course->save();
        Enrollment::create(['user_id' => $student->id, 'course_id' => $course->id,
            'enrolled_at' => '2026-12-01 10:00:00', 'completed_at' => '2026-12-03 10:00:00']);
        Payment::create(['user_id' => $student->id, 'course_id' => $course->id, 'stripe_session_id' => 'reports-paid',
            'status' => 'paid', 'currency' => 'usd', 'amount' => '19.99'])
            ->forceFill(['created_at' => '2026-12-01 10:00:00'])->save();

        $range = '?from=2026-12-01&to=2026-12-02';
        $this->getJson('/api/admin/reports/users'.$range.'&role=student')
            ->assertOk()->assertJsonPath('data.kpis.total', 1)->assertJsonPath('data.kpis.instructors', 0);
        $this->getJson('/api/admin/reports/instructors'.$range)
            ->assertOk()->assertJsonPath('data.kpis.instructors', 1);
        $this->getJson('/api/admin/reports/courses'.$range)
            ->assertOk()->assertJsonPath('data.kpis.courses', 1)->assertJsonPath('data.kpis.completion', 0);
        $this->getJson('/api/admin/reports/financial'.$range.'&currency=usd')
            ->assertOk()->assertJsonPath('data.kpis.revenue', '19.99')->assertJsonPath('data.meta.total', 1);
        $this->getJson('/api/admin/reports/financial'.$range.'&currency=eur')
            ->assertOk()->assertJsonPath('data.meta.total', 0);
        $this->getJson('/api/admin/reports/learning'.$range)
            ->assertOk()->assertJsonPath('data.kpis.completed', 0)->assertJsonPath('data.kpis.average_score', null);
        $this->getJson('/api/admin/reports/ai'.$range.'&feature=dashboard_insights')
            ->assertOk()->assertJsonStructure(['data' => ['kpis', 'rows', 'meta']]);
        foreach (['users', 'instructors', 'courses', 'learning', 'ai'] as $report) {
            $this->get('/api/admin/reports/'.$report.'/export'.$range)->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        }
        $response = $this->get('/api/admin/reports/financial/export'.$range.'&currency=usd')->assertOk();
        $this->assertStringContainsString("'=Course", $response->streamedContent());
        $this->assertStringContainsString('19.99', $response->streamedContent());
    }

    public function test_revision_workspaces_are_not_catalog_courses_and_their_results_belong_to_the_canonical_course(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $teacher = User::factory()->create(['role' => 'instructor']);
        $student = User::factory()->create(['role' => 'student']);
        $course = Course::create(['title' => 'Canonical', 'status' => 'published', 'instructor_id' => $teacher->id]);
        $copy = Course::create(['title' => 'Workspace', 'status' => 'draft', 'instructor_id' => $teacher->id, 'canonical_course_id' => $course->id]);
        $quiz = Quiz::create(['title' => 'Revision quiz', 'quizzable_type' => $copy->getMorphClass(), 'quizzable_id' => $copy->id]);
        QuizAttempt::create(['user_id' => $student->id, 'quiz_id' => $quiz->id, 'score' => 78,
            'passed' => true, 'status' => 'completed', 'submitted_at' => now()->subMinute(), 'published_at' => now()->subMinute()]);

        $this->getJson('/api/admin/courses')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/courses/'.$copy->id)->assertNotFound();
        $this->getJson('/api/admin/reports/learning?course_id='.$course->id)
            ->assertOk()->assertJsonPath('data.kpis.average_score', 78)->assertJsonPath('data.rows.0.id', $course->id);
    }
}
