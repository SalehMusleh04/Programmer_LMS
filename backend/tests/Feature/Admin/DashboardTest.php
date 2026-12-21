<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_permissions_empty_results_and_date_validation(): void
    {
        $this->getJson('/api/admin/dashboard')->assertUnauthorized();

        foreach (['student', 'instructor'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/api/admin/dashboard')->assertForbidden();
        }

        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $this->getJson('/api/admin/dashboard?from=2026-12-01&to=2026-11-30')->assertUnprocessable();
        $this->getJson('/api/admin/dashboard?from=2025-01-01&to=2026-12-01')->assertUnprocessable();
        $this->getJson('/api/admin/dashboard?from=2026-12-01&to=2026-12-01')
            ->assertOk()
            ->assertJsonPath('data.kpis.completion_rate', null)
            ->assertJsonCount(0, 'data.learning_performance')
            ->assertJsonCount(0, 'data.top_courses');
    }

    public function test_period_metrics_preserve_current_snapshots_and_separate_paid_currencies(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $student = User::factory()->create(['role' => 'student', 'status' => 'banned', 'created_at' => '2026-12-01 23:59:59']);
        $teacher = User::factory()->create(['role' => 'instructor', 'created_at' => '2026-12-02 00:00:00']);
        $course = Course::create(['instructor_id' => $teacher->id, 'title' => 'Course', 'status' => 'published']);
        Enrollment::create(['user_id' => $student->id, 'course_id' => $course->id,
            'enrolled_at' => '2026-12-02 00:00:00', 'completed_at' => '2026-12-03 00:00:00']);
        foreach ([['usd', 'paid', '0.30'], ['usd', 'pending', '12.00'], ['eur', 'paid', '20.00']] as $i => [$currency, $status, $amount]) {
            Payment::create(['user_id' => $student->id, 'course_id' => $course->id, 'stripe_session_id' => "dashboard-{$i}",
                'currency' => $currency, 'status' => $status, 'amount' => $amount])
                ->forceFill(['created_at' => '2026-12-01 10:00:00'])->save();
        }

        $this->getJson('/api/admin/dashboard?from=2026-12-01&to=2026-12-01&currency=usd')
            ->assertOk()
            ->assertJsonPath('data.kpis.students', 1)
            ->assertJsonPath('data.kpis.instructors', 1)
            ->assertJsonPath('data.kpis.published_courses', 1)
            ->assertJsonPath('data.kpis.enrollments', 1)
            ->assertJsonPath('data.kpis.completion_rate', 100)
            ->assertJsonPath('data.kpis.revenue', '0.30')
            ->assertJsonPath('data.user_growth.0.students', 1)
            ->assertJsonPath('data.user_growth.0.instructors', 0)
            ->assertJsonCount(0, 'data.top_courses');
    }

    public function test_latest_released_quiz_and_hidden_activity_are_counted_once(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $teacher = User::factory()->create(['role' => 'instructor']);
        $student = User::factory()->create(['role' => 'student']);
        $other = User::factory()->create(['role' => 'student']);
        $course = Course::create(['instructor_id' => $teacher->id, 'title' => 'Testing']);
        $quiz = Quiz::create(['quizzable_type' => $course->getMorphClass(), 'quizzable_id' => $course->id,
            'title' => 'Test', 'is_ai_generated' => true, 'pass_score' => 60]);
        foreach ([[1, 35, 'completed'], [2, 85, 'completed'], [3, 60, 'pending_review']] as [$number, $score, $status]) {
            QuizAttempt::create(['user_id' => $student->id, 'quiz_id' => $quiz->id, 'attempt_number' => $number,
                'score' => $score, 'passed' => $score >= 60, 'status' => $status,
                'submitted_at' => '2026-12-01 1'.$number.':00:00',
                'published_at' => $status === 'completed' ? '2026-12-01 1'.$number.':30:00' : null]);
        }
        $at = now('UTC')->addSecond()->toIso8601String();
        foreach ([[$student, 'ai', 'failed'], [$other, 'admin', 'flagged']] as [$writer, $source, $status]) {
            Review::create(['user_id' => $writer->id, 'reviewable_id' => $course->id, 'reviewable_type' => $course->getMorphClass(), 'rating' => 3])
                ->forceFill(['is_hidden' => true, 'moderation_status' => $status, 'moderation_data' => ['history' => [
                    ['source' => $source, 'at' => $at, 'previous_hidden' => false, 'is_hidden' => true],
                ]]])->save();
        }

        $this->getJson('/api/admin/dashboard?from=2026-12-01&to=2026-12-01')
            ->assertOk()->assertJsonPath('data.learning_performance.0.average_score', 85)
            ->assertJsonPath('data.learning_performance.0.attempts', 1)
            ->assertJsonPath('data.kpis.ai_hidden_reviews', 1)
            ->assertJsonPath('data.action_center.hidden_needing_review', 0)
            ->assertJsonPath('data.action_center.failed_moderation', 1)
            ->assertJsonPath('data.recent_activity.0.type', 'review_hidden');

        $candidate = Review::withoutGlobalScope(Review::VISIBILITY_SCOPE)->where('user_id', $student->id)->firstOrFail();
        $candidate->forceFill(['moderation_status' => 'flagged'])->save();
        $this->getJson('/api/admin/dashboard')
            ->assertOk()->assertJsonPath('data.action_center.hidden_needing_review', 1)->assertJsonPath('data.action_center.failed_moderation', 0);
        $this->getJson('/api/admin/reviews?queue=hidden_human')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $candidate->id);
    }
}
