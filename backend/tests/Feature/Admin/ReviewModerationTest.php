<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Review;
use App\Models\User;
use App\Services\Instructor\CurriculumDeletionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReviewModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_hidden_review_alone_preserves_the_curriculum_deletion_guard(): void
    {
        $teacher = User::factory()->create(['role' => 'instructor']);
        $student = User::factory()->create(['role' => 'student']);
        $course = Course::create(['title' => 'Protected course', 'instructor_id' => $teacher->id, 'status' => 'draft']);
        $course->reviews()->create(['user_id' => $student->id, 'rating' => 4])->forceFill(['is_hidden' => true])->save();

        $this->assertFalse($course->reviews()->exists());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->expectExceptionMessage('This course has student reviews');
        app(CurriculumDeletionGuard::class)->assertCourseCanBeDeleted($course, collect(), collect());
    }

    public function test_hidden_reviews_are_excluded_from_public_data_but_remain_editable_by_the_owner(): void
    {
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $teacher = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $course = Course::create(['title' => 'Moderation course', 'instructor_id' => $teacher->id, 'status' => 'published']);
        Enrollment::create(['user_id' => $student->id, 'course_id' => $course->id, 'completed_at' => now()]);
        $hidden = $course->reviews()->create(['user_id' => $student->id, 'rating' => 1, 'comment' => 'My original review']);
        $other = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $course->reviews()->create(['user_id' => $other->id, 'rating' => 5, 'comment' => 'Good course']);

        $this->getJson('/api/admin/reviews')->assertUnauthorized();
        Sanctum::actingAs($student);
        $this->getJson('/api/admin/reviews')->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $this->patchJson("/api/admin/reviews/{$hidden->id}/visibility", ['is_hidden' => true, 'reason' => 'Test override', 'override' => true])
            ->assertOk()->assertJsonPath('data.is_hidden', true)->assertJsonPath('data.history.0.action', 'override');
        $this->getJson('/api/admin/reviews/statistics?target=course')->assertOk()
            ->assertJsonPath('data.total', 2)->assertJsonPath('data.hidden', 1)->assertJsonPath('data.average', 5)
            ->assertJsonPath('data.awaiting', 2);
        $this->getJson('/api/admin/reviews?target=course&queue=awaiting')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/admin/reviews?target=course&rating=5&visibility=visible&search=Good')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/ai/review-moderation/usage')->assertOk()->assertJsonPath('data.overrides', 1);

        Sanctum::actingAs($other);
        $this->deleteJson("/api/reviews/{$hidden->id}")->assertForbidden();
        Sanctum::actingAs($student);
        $public = "/api/courses/{$course->id}/reviews";
        $this->getJson($public)->assertOk()->assertJsonPath('summary.average', 5)
            ->assertJsonPath('reviews.total', 1)->assertJsonPath('my_review.id', $hidden->id);
        $this->postJson($public, ['rating' => 3, 'comment' => 'Edited review'])->assertOk()->assertJsonPath('id', $hidden->id);
        $row = Review::withoutGlobalScope(Review::VISIBILITY_SCOPE)->findOrFail($hidden->id);
        $this->assertTrue($row->is_hidden);
        $this->assertSame(2, $row->moderation_data['revision']);
        $this->assertSame('override', $row->moderation_data['admin_decision']['action']);
        $this->assertDatabaseCount('reviews', 2);
        $this->getJson('/api/profile')->assertOk()->assertJsonPath('stats.reviews', 0);
        $this->deleteJson("/api/reviews/{$hidden->id}")->assertOk();
        $this->assertDatabaseMissing('reviews', ['id' => $hidden->id]);
    }
}
