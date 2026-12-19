<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class CatalogManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (!app()->environment('testing') || DB::connection()->getDriverName() !== 'mysql'
            || config('database.connections.mysql.database') !== 'programmer_lms_test') {
            throw new RuntimeException('Unsafe test database configuration.');
        }

        $connection = DB::selectOne('SELECT DATABASE() AS db, CURRENT_USER() AS account');
        if ($connection->db !== 'programmer_lms_test' || $connection->account !== 'programmer_lms_tester@localhost') {
            throw new RuntimeException('Unsafe test database connection.');
        }
    }

    public function test_categories_require_admin_and_generate_unique_slugs_on_create_and_rename(): void
    {
        $path = '/api/admin/categories';
        $this->postJson($path, ['name' => 'Web Development'])->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create(['role' => 'instructor']));
        $this->postJson($path, ['name' => 'Web Development'])->assertForbidden();
        $this->signInAdmin();

        $first = $this->postJson($path, ['name' => ' Web Development ', 'slug' => 'client-supplied'])
            ->assertCreated()->assertJsonPath('data.name', 'Web Development')
            ->assertJsonPath('data.slug', 'web-development')
            ->assertJsonPath('data.courses_count', 0)->json('data.id');

        $this->postJson($path, ['name' => 'web development'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $second = $this->postJson($path, ['name' => 'Web-Development'])
            ->assertCreated()->assertJsonPath('data.slug', 'web-development-2')->json('data.id');

        $this->patchJson($path.'/'.$second, ['name' => 'Web Development'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson($path.'/'.$first, ['name' => 'Frontend'])
            ->assertOk()->assertJsonPath('data.slug', 'frontend');
        $this->getJson($path.'/options')->assertOk()->assertJsonPath('data.0.name', 'Frontend');
    }

    public function test_categories_count_all_courses_filter_and_only_delete_unused_categories(): void
    {
        $this->signInAdmin();
        $used = Category::create(['name' => 'Backend', 'slug' => 'backend']);
        $unused = Category::create(['name' => 'Backend Tools', 'slug' => 'backend-tools']);
        $this->course(['category_id' => $used->id, 'status' => 'draft']);
        $path = '/api/admin/categories';

        $this->getJson($path.'?search=Backend&usage=used&per_page=1')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $used->id)
            ->assertJsonPath('data.0.courses_count', 1);
        $this->getJson($path.'?usage=unused')->assertOk()->assertJsonPath('data.0.id', $unused->id);
        $this->getJson($path.'?per_page=1&page=2')->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.id', $unused->id);
        $this->getJson($path.'/statistics')->assertOk()->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.used', 1)->assertJsonPath('data.unused', 1)->assertJsonCount(30, 'data.created');
        $this->getJson($path.'/'.$used->id)->assertOk()->assertJsonPath('data.courses_count', 1);
        $this->deleteJson($path.'/'.$used->id)->assertConflict();
        $this->deleteJson($path.'/'.$unused->id)->assertNoContent();
        $this->assertDatabaseHas('categories', ['id' => $used->id]);
        $this->assertDatabaseMissing('categories', ['id' => $unused->id]);
    }

    public function test_courses_apply_filters_and_show_safe_content_and_paid_sales(): void
    {
        $path = '/api/admin/courses';
        $this->getJson($path)->assertUnauthorized();
        $student = User::factory()->create(['role' => 'student']);
        Sanctum::actingAs($student);
        $this->getJson($path)->assertForbidden();
        $this->signInAdmin();

        $instructor = User::factory()->create(['role' => 'instructor', 'name' => 'Ada Instructor']);
        $category = Category::create(['name' => 'Programming', 'slug' => 'programming']);
        $course = $this->course(['instructor_id' => $instructor->id, 'category_id' => $category->id, 'price' => 30]);
        $course->forceFill(['created_at' => '2026-10-01 12:00:00'])->save();
        $this->course(['title' => 'Other draft', 'status' => 'draft']);
        $this->course(['title' => 'Other archived', 'status' => 'archived']);
        $section = $course->sections()->create(['title' => 'First section', 'order' => 1]);
        $lesson = $section->lessons()->create(['title' => 'Reading', 'type' => 'reading', 'content' => 'Lesson text', 'order' => 1]);
        $course->quizzes()->create(['title' => 'Course quiz']);
        $section->quizzes()->create(['title' => 'Section quiz']);
        $lessonQuiz = $lesson->quizzes()->create(['title' => 'Lesson quiz']);
        $lessonQuiz->questions()->create(['question_text' => 'What did you learn?', 'type' => 'mcq', 'explanation' => 'Grading explanation']);
        $course->enrollments()->create(['user_id' => $student->id, 'enrolled_at' => now()]);
        $course->reviews()->create(['user_id' => $student->id, 'rating' => 5]);
        foreach ([['usd', 'paid', 30], ['USD', 'paid', 10], ['eur', 'paid', 15], ['usd', 'failed', 100], ['usd', 'pending', 50]] as $index => [$currency, $status, $amount]) {
            $course->payments()->create(['user_id' => $student->id, 'stripe_session_id' => 'sales-'.$index,
                'amount' => $amount, 'currency' => $currency, 'status' => $status]);
        }

        $filters = ['search' => 'Ada Instructor', 'category_id' => $category->id, 'status' => 'published',
            'level' => 'beginner', 'min_price' => 0, 'max_price' => 30, 'min_rating' => 4,
            'created_from' => '2026-10-01', 'created_to' => '2026-10-01', 'per_page' => 1];
        $this->getJson($path.'?'.http_build_query($filters))->assertOk()
            ->assertJsonPath('data.0.id', $course->id)->assertJsonPath('meta.total', 1);
        $this->getJson($path.'?'.http_build_query(['search' => $course->title, 'max_price' => 29]))
            ->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($path.'?'.http_build_query(['search' => $course->title]))
            ->assertOk()->assertJsonPath('data.0.id', $course->id);
        $this->getJson($path.'?min_price=50&max_price=20&min_rating=6')
            ->assertUnprocessable()->assertJsonValidationErrors(['max_price', 'min_rating']);
        $this->getJson($path.'?per_page=1&page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 3);
        $this->getJson($path.'/statistics')->assertOk()->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.published', 1)->assertJsonPath('data.draft', 1)
            ->assertJsonPath('data.archived', 1)->assertJsonCount(30, 'data.created');
        $this->getJson($path.'/'.$course->id)->assertOk()
            ->assertJsonPath('data.instructor.name', 'Ada Instructor')->assertJsonMissingPath('data.instructor.email')
            ->assertJsonPath('data.category.name', 'Programming')->assertJsonPath('data.enrollments_count', 1)
            ->assertJsonPath('data.reviews_count', 1)->assertJsonPath('data.unpublish_blocked', true)
            ->assertJsonPath('data.sections.0.lessons.0.content', 'Lesson text')
            ->assertJsonPath('data.quizzes.0.title', 'Course quiz')
            ->assertJsonPath('data.sections.0.quizzes.0.title', 'Section quiz')
            ->assertJsonPath('data.sections.0.lessons.0.quizzes.0.title', 'Lesson quiz')
            ->assertJsonPath('data.sections.0.lessons.0.quizzes.0.questions.0.question_text', 'What did you learn?')
            ->assertJsonMissingPath('data.sections.0.lessons.0.quizzes.0.questions.0.explanation')
            ->assertJsonPath('data.sales.0.currency', 'EUR')->assertJsonPath('data.sales.0.amount', '15.00')
            ->assertJsonPath('data.sales.1.currency', 'USD')->assertJsonPath('data.sales.1.amount', '40.00');
    }

    public function test_courses_unpublish_only_published_courses_without_students_or_active_payments(): void
    {
        $this->signInAdmin();
        $student = User::factory()->create(['role' => 'student']);
        $path = '/api/admin/courses';
        $open = $this->course();
        $enrolled = $this->course();
        $pending = $this->course();
        $archived = $this->course(['status' => 'archived']);
        $enrollment = $enrolled->enrollments()->create(['user_id' => $student->id, 'enrolled_at' => now()]);
        $pending->payments()->create(['user_id' => $student->id, 'stripe_session_id' => 'pending-checkout',
            'amount' => 10, 'status' => 'pending']);

        Sanctum::actingAs($student);
        $this->patchJson($path.'/'.$open->id.'/unpublish')->assertForbidden();
        $this->signInAdmin();
        $this->patchJson($path.'/'.$open->id.'/unpublish', ['status' => 'archived'])->assertOk()->assertJsonPath('data.status', 'draft');
        $this->patchJson($path.'/'.$open->id.'/unpublish')->assertConflict();
        $this->patchJson($path.'/'.$enrolled->id.'/unpublish')->assertConflict();
        $this->patchJson($path.'/'.$pending->id.'/unpublish')->assertConflict();
        $this->patchJson($path.'/'.$archived->id.'/unpublish')->assertConflict();
        $this->assertDatabaseHas('courses', ['id' => $enrolled->id, 'status' => 'published']);
        $this->assertDatabaseHas('enrollments', ['id' => $enrollment->id, 'course_id' => $enrolled->id]);
        $this->postJson($path)->assertMethodNotAllowed();
        $this->deleteJson($path.'/'.$open->id)->assertMethodNotAllowed();
    }

    public function test_course_with_active_version_cannot_be_unpublished_without_enrollments_or_payments(): void
    {
        $this->signInAdmin();
        $course = $this->course();
        $version = $course->versions()->create([
            'version_course_id' => $course->id,
            'version_number' => 1,
            'status' => 'approved',
            'author_id' => $course->instructor_id,
        ]);
        $course->update(['active_version_id' => $version->id]);
        $path = '/api/admin/courses/'.$course->id;
        $reason = 'This course has an active version and cannot be unpublished.';

        $this->getJson($path)->assertOk()
            ->assertJsonPath('data.unpublish_blocked', true)
            ->assertJsonPath('data.unpublish_block_reason', $reason);
        $this->patchJson($path.'/unpublish')->assertConflict()->assertJsonPath('message', $reason);
        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'status' => 'published',
            'active_version_id' => $version->id,
        ]);
        $this->assertDatabaseHas('course_versions', ['id' => $version->id, 'status' => 'approved']);
    }
    public function test_categories_export_uses_same_filters_as_list_and_ignores_pagination(): void
    {
        $path = '/api/admin/categories';
        $this->getJson($path.'/export')->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $this->getJson($path.'/export')->assertForbidden();
        $this->signInAdmin();

        $make = function ($name, $slug, $date) {
            $category = new Category(compact('name', 'slug'));
            $category->forceFill(['created_at' => $date])->save();

            return $category;
        };
        $first = $make('=Backend', 'backend', '2026-10-01 00:00:00');
        $second = $make('Backend Tools', 'backend-tools', '2026-10-01 23:59:59');
        $make('Backend Old', 'backend-old', '2026-09-30 23:59:59');
        $make('Backend Future', 'backend-future', '2026-10-02 00:00:00');
        $make('Frontend', 'frontend', '2026-10-01 12:00:00');
        $used = $make('Backend Used', 'backend-used', '2026-10-01 12:00:00');
        $this->course(['category_id' => $used->id]);
        $filters = ['search' => 'Backend', 'usage' => 'unused', 'created_from' => '2026-10-01', 'created_to' => '2026-10-01', 'per_page' => 1];
        $this->getJson($path.'?'.http_build_query($filters))->assertOk()->assertJsonPath('meta.total', 2);
        foreach ([$path, $path.'/export'] as $endpoint) {
            $this->getJson($endpoint.'?created_from=2026-10-02&created_to=2026-10-01')
                ->assertUnprocessable()->assertJsonValidationErrors('created_to');
        }

        $rows = $this->exportRows($path, $filters + ['page' => 9], 'athar-categories.csv');
        $this->assertSame([
            ['ID', 'Name', 'Slug', 'Courses', 'Created Date (UTC)'],
            [(string) $second->id, 'Backend Tools', 'backend-tools', '0', '2026-10-01'],
            [(string) $first->id, "'=Backend", 'backend', '0', '2026-10-01'],
        ], $rows);
    }

    public function test_courses_export_uses_list_filters_and_only_exports_allowlisted_fields(): void
    {
        $path = '/api/admin/courses';
        $this->getJson($path.'/export')->assertUnauthorized();
        $student = User::factory()->create(['role' => 'student']);
        Sanctum::actingAs($student);
        $this->getJson($path.'/export')->assertForbidden();
        $this->signInAdmin();

        $instructor = User::factory()->create(['role' => 'instructor', 'name' => '+Ada']);
        $category = Category::create(['name' => 'Backend', 'slug' => 'backend']);
        $attrs = ['title' => 'Course', 'description' => 'Private content', 'instructor_id' => $instructor->id,
            'category_id' => $category->id, 'price' => 30];
        $cases = [
            [[], 5, '2026-10-01'],
            [[], 4, '2026-10-02'],
            [[], 2, '2026-10-01'],
            [['status' => 'draft'], 5, '2026-10-01'],
            [['price' => 50], 5, '2026-10-01'],
            [[], 5, '2026-09-30'],
        ];
        $ids = [];
        foreach ($cases as [$overrides, $rating, $date]) {
            $course = $this->course($overrides + $attrs);
            $course->forceFill(['created_at' => $date.' 12:00:00'])->save();
            $course->reviews()->create(['rating' => $rating, 'user_id' => $student->id]);
            $ids[] = $course->id;
        }
        $filters = ['search' => 'Ada', 'category_id' => $category->id, 'status' => 'published',
            'level' => 'beginner', 'min_price' => 0, 'max_price' => 30, 'min_rating' => 4,
            'created_from' => '2026-10-01', 'created_to' => '2026-10-02', 'per_page' => 1];
        $this->getJson($path.'?'.http_build_query($filters))->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson($path.'/export?min_rating=6')->assertUnprocessable()->assertJsonValidationErrors('min_rating');
        $rows = $this->exportRows($path, $filters + ['page' => 9], 'athar-courses.csv');
        $this->assertSame([
            'ID', 'Title', 'Instructor', 'Category', 'Status', 'Level', 'Price (USD)', 'Average Rating',
            'Enrollments', 'Created Date (UTC)',
        ], $rows[0]);
        $this->assertCount(3, $rows);
        $this->assertSame([(string) $ids[1], (string) $ids[0]], [$rows[1][0], $rows[2][0]]);
        $this->assertSame(['Course', "'+Ada", 'Backend', 'published', 'beginner', '30.00'], array_slice($rows[1], 1, 6));
        $this->assertSame(4.0, (float) $rows[1][7]);
        $this->assertSame(['0', '2026-10-02'], array_slice($rows[1], 8));
    }

    private function exportRows(string $path, array $filters, string $filename): array
    {
        $response = $this->getJson($path.'/export?'.http_build_query($filters))->assertOk()
            ->assertDownload($filename)->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('Cache-Control', 'no-store, private');
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        return array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\n", trim(substr($csv, 3))));
    }

    private function signInAdmin(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
    }

    private function course(array $attributes = []): Course
    {
        return Course::create($attributes + [
            'instructor_id' => User::factory()->create(['role' => 'instructor'])->id,
            'title' => 'Example course', 'level' => 'beginner', 'status' => 'published',
        ]);
    }
}
