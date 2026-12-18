<?php

namespace Tests\Feature\Instructor;

use App\Models\Course;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\QuizTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentsReviewsTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $teacher;

    private User $student;

    private Course $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(QuizTestSeeder::class);
        $this->course = Course::where('title', 'Python Basics - Quiz Lab')->firstOrFail();
        $this->teacher = $this->course->instructor;
        $this->student = $this->course->students()->firstOrFail();
        $this->other = $this->course->replicate();
        $this->other->title = 'Private course';
        $this->other->instructor()->associate(User::factory()->create(['role' => 'instructor']));
        $this->other->save();
        $this->other->students()->attach($this->student, ['progress_percent' => 100]);
    }

    public function test_only_active_instructors_have_access(): void
    {
        foreach (['students', 'reviews'] as $page) {
            $this->getJson('/api/instructor/'.$page)->assertUnauthorized();
        }
        foreach ([$this->student, User::factory()->create(['role' => 'instructor', 'status' => 'banned'])] as $user) {
            Sanctum::actingAs($user);
            foreach (['students', 'reviews'] as $page) {
                $this->getJson('/api/instructor/'.$page)->assertForbidden();
            }
        }
    }

    public function test_enrollment_scope_progress_and_pagination(): void
    {
        Sanctum::actingAs($this->teacher);
        $url = '/api/instructor/students?';
        $this->course->students()->updateExistingPivot($this->student, ['progress_percent' => 65]);
        $this->getJson($url.'sort=progress_high')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('summary.average_progress', 32.5)->assertJsonPath('data.0.id', $this->student->id)
            ->assertJsonCount(1, 'data.0.enrolled_courses')->assertJsonCount(1, 'courses')
            ->assertJsonMissingPath('data.0.phone')->assertJsonMissingPath('data.0.enrolled_courses.0.description');
        $this->getJson($url.'course_id='.$this->other->id)->assertJsonPath('total', 0);
        $this->getJson($url.'progress=completed')->assertJsonPath('total', 0);
        $this->getJson($url.'progress=in_progress&search='.urlencode($this->student->email).'&course_id='.$this->course->id)
            ->assertJsonPath('summary.enrollments', 1)->assertJsonPath('total', 1);
        $this->getJson($url.'progress=not_started')->assertJsonPath('total', 1);
        $this->getJson($url.'progress=bogus&page=-1')->assertUnprocessable();
        $this->course->students()->attach(User::factory(14)->create(['role' => 'student']));
        $this->getJson($url.'page=2')->assertJsonPath('total', 16)->assertJsonCount(1, 'data');
    }

    public function test_reviews_summary_tracks_filters_and_never_includes_another_teacher(): void
    {
        Sanctum::actingAs($this->teacher);
        foreach ([[$this->teacher, 3], [$this->course, 5], [$this->other, 1], [$this->other->instructor, 2]] as [$target, $rating]) {
            Review::create(['user_id' => $this->student->id, 'reviewable_type' => $target->getMorphClass(),
                'reviewable_id' => $target->id, 'rating' => $rating, 'comment' => "Sample $rating"]);
        }
        $url = '/api/instructor/reviews?';
        $this->getJson($url.'sort=highest')->assertOk()->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.average_rating', 4)->assertJsonPath('reviews.data.0.rating', 5)->assertJsonCount(1, 'courses');
        $this->getJson($url.'type=instructor&search=Sample%203')->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.distribution.3', 1)->assertJsonPath('reviews.data.0.target.type', 'instructor');
        $this->getJson($url.'type=course&search=student&rating=5&course_id='.$this->course->id)
            ->assertJsonPath('summary.average_rating', 5)->assertJsonPath('reviews.total', 1);
        $this->getJson($url.'search=student&course_id='.$this->other->id)->assertJsonPath('reviews.total', 0);
        $this->getJson($url.'rating=6&sort=bad')->assertUnprocessable();
    }
}
