<?php

namespace Tests\Feature\Admin;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class RoleAccountManagementTest extends TestCase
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

    public function test_instructors_are_scoped_filterable_and_report_only_paid_sales_by_currency(): void
    {
        [$instructor, $student, $course] = $this->accountsAndCourse();
        $instructor->courses()->create(['title' => 'Draft', 'status' => 'draft']);
        $instructor->reviews()->create(['user_id' => $student->id, 'rating' => 5]);
        $course->enrollments()->create(['user_id' => $student->id, 'enrolled_at' => now()]);
        $instructor->instructorApplications()->create(['specialization' => 'PHP', 'status' => 'approved']);

        foreach ([['usd', 'paid', 20], ['USD', 'paid', 10], ['eur', 'paid', 12], ['eur', 'failed', 50], ['usd', 'pending', 50]] as $index => [$currency, $status, $amount]) {
            $student->payments()->create([
                'course_id' => $course->id, 'stripe_session_id' => 'sale-'.$index,
                'currency' => $currency, 'status' => $status, 'amount' => $amount,
            ]);
        }

        User::factory()->create(['role' => 'instructor', 'status' => 'banned']);
        $path = '/api/admin/instructors';
        $this->getJson($path)->assertUnauthorized();
        Sanctum::actingAs($student);
        $this->getJson($path)->assertForbidden();
        $this->signInAdmin();

        $this->getJson($path.'?per_page=1&page=2')->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');
        $this->getJson($path.'?'.http_build_query([
            'search' => $instructor->phone, 'min_rating' => 4, 'status' => 'active',
            'registered_from' => $instructor->created_at->toDateString(),
            'registered_to' => $instructor->created_at->toDateString(),
        ]))->assertOk()->assertJsonPath('data.0.id', $instructor->id)->assertJsonPath('meta.total', 1);
        $this->getJson($path.'?min_rating=6&role=student')->assertUnprocessable()
            ->assertJsonValidationErrors(['min_rating', 'role']);
        $this->getJson($path.'/statistics')->assertOk()
            ->assertJsonPath('data.total', 2)->assertJsonPath('data.banned', 1)
            ->assertJsonCount(30, 'data.registrations');
        $this->getJson($path.'/'.$instructor->id)->assertOk()
            ->assertJsonPath('profile.professional.specialization', 'PHP')
            ->assertJsonPath('profile.average_rating', 5)
            ->assertJsonPath('profile.published_courses.data.0.id', $course->id)
            ->assertJsonPath('profile.draft_courses.data.0.title', 'Draft')
            ->assertJsonPath('profile.enrollments.data.0.user.id', $student->id)
            ->assertJsonPath('profile.applications.data.0.status', 'approved')
            ->assertJsonPath('profile.sales.0.currency', 'EUR')
            ->assertJsonPath('profile.sales.0.amount', '12.00')
            ->assertJsonPath('profile.sales.1.currency', 'USD')
            ->assertJsonPath('profile.sales.1.amount', '30.00');
        $this->getJson($path.'/'.$student->id)->assertNotFound();
        $this->patchJson($path.'/'.$student->id.'/ban')->assertNotFound();
    }

    public function test_instructors_unban_uses_latest_application_and_revokes_tokens(): void
    {
        [$instructor] = $this->accountsAndCourse();
        $instructor->instructorApplications()->create(['specialization' => 'Web', 'status' => 'approved']);
        $latest = $instructor->instructorApplications()->create(['specialization' => 'PHP', 'status' => 'rejected']);
        $instructor->createToken('existing');
        $this->signInAdmin();
        $path = '/api/admin/instructors/'.$instructor->id;

        $this->patchJson($path.'/ban')->assertOk()->assertJsonPath('data.status', 'banned');
        $this->assertSame(0, $instructor->tokens()->count());
        $this->patchJson($path.'/unban')->assertOk()->assertJsonPath('data.status', 'pending');
        $this->patchJson($path.'/unban')->assertConflict();
        $latest->update(['status' => 'approved']);
        $this->patchJson($path.'/ban')->assertOk();
        $this->patchJson($path.'/unban')->assertOk()->assertJsonPath('data.status', 'active');
        $instructor->instructorApplications()->delete();
        $this->patchJson($path.'/ban')->assertOk();
        $this->patchJson($path.'/unban')->assertOk()->assertJsonPath('data.status', 'pending');
    }

    public function test_students_are_scoped_filterable_and_expose_learning_and_account_history(): void
    {
        [$instructor, $student, $course] = $this->accountsAndCourse();
        $course->enrollments()->create(['user_id' => $student->id, 'progress_percent' => 75, 'enrolled_at' => now()]);
        $quiz = $course->quizzes()->create(['title' => 'Final quiz']);
        $student->quizAttempts()->create([
            'quiz_id' => $quiz->id, 'status' => 'completed', 'score' => 90, 'passed' => true, 'submitted_at' => now(),
        ]);
        $course->reviews()->create(['user_id' => $student->id, 'rating' => 4, 'comment' => 'Good course']);
        Certificate::create([
            'user_id' => $student->id, 'course_id' => $course->id,
            'certificate_code' => 'CERT-TEST', 'final_score' => 90, 'issued_at' => now(),
        ]);
        foreach (range(1, 11) as $number) {
            $student->payments()->create([
                'course_id' => $course->id, 'stripe_session_id' => 'payment-'.$number,
                'amount' => 20, 'status' => 'pending',
            ]);
        }

        User::factory()->create(['role' => 'student', 'status' => 'banned']);
        $path = '/api/admin/students';
        $this->getJson($path)->assertUnauthorized();
        Sanctum::actingAs($instructor);
        $this->getJson($path)->assertForbidden();
        $this->signInAdmin();

        foreach ([$student->name, $student->email, $student->phone] as $search) {
            $this->getJson($path.'?'.http_build_query(['search' => $search, 'status' => 'active']))
                ->assertOk()->assertJsonPath('data.0.id', $student->id)->assertJsonPath('meta.total', 1);
        }
        $this->getJson($path.'?per_page=1&page=2')->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');
        $this->getJson($path.'?min_rating=4&registered_from=2026-12-02&registered_to=2026-12-01')
            ->assertUnprocessable()->assertJsonValidationErrors(['min_rating', 'registered_to']);
        $this->getJson($path.'/statistics')->assertOk()->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.active', 1)->assertJsonPath('data.banned', 1);
        $this->getJson($path.'/'.$student->id.'?pages[payments]=2')->assertOk()
            ->assertJsonPath('profile.enrollments.data.0.progress_percent', 75)
            ->assertJsonPath('profile.quiz_results.data.0.quiz.title', 'Final quiz')
            ->assertJsonPath('profile.quiz_results.data.0.score', 90)
            ->assertJsonPath('profile.payments.data.0.status', 'pending')
            ->assertJsonCount(1, 'profile.payments.data')
            ->assertJsonPath('profile.payments.meta.total', 11)
            ->assertJsonPath('profile.reviews.data.0.subject', $course->title)
            ->assertJsonPath('profile.certificates.data.0.certificate_code', 'CERT-TEST')
            ->assertJsonMissingPath('profile.payments.data.0.stripe_session_id');
        $this->getJson($path.'/'.$instructor->id)->assertNotFound();
        $this->patchJson($path.'/'.$instructor->id.'/unban')->assertNotFound();
    }

    public function test_students_ban_and_unban_update_status_and_revoke_tokens(): void
    {
        [, $student] = $this->accountsAndCourse();
        $student->createToken('existing');
        $this->signInAdmin();
        $path = '/api/admin/students/'.$student->id;

        $this->patchJson($path.'/ban')->assertOk()->assertJsonPath('data.status', 'banned');
        $this->assertSame(0, $student->tokens()->count());
        $this->patchJson($path.'/unban')->assertOk()->assertJsonPath('data.status', 'active');
    }

    public function test_instructors_export_is_role_scoped_and_applies_rating_and_other_filters(): void
    {
        $this->assertRoleExport('instructor', 'instructors');
    }

    public function test_students_export_is_role_scoped_and_applies_current_filters(): void
    {
        $this->assertRoleExport('student', 'students');
    }

    private function assertRoleExport(string $role, string $scope): void
    {
        $otherRole = $role === 'student' ? 'instructor' : 'student';
        $defaults = ['role' => $role, 'status' => 'active', 'created_at' => '2026-10-01 12:00:00'];
        $matches = User::factory()->count(2)->create(['name' => '=Export Match'] + $defaults);
        $other = User::factory()->create(['name' => 'Export Wrong Role', 'role' => $otherRole] + $defaults);
        $wrongStatus = User::factory()->create(['name' => 'Export Banned', 'status' => 'banned'] + $defaults);
        $wrongDate = User::factory()->create(['name' => 'Export Old', 'created_at' => '2026-09-30 23:59:59'] + $defaults);
        $wrongSearch = User::factory()->create(['name' => 'Different name'] + $defaults);
        $filters = [
            'search' => 'Export', 'status' => 'active', 'registered_from' => '2026-10-01',
            'registered_to' => '2026-10-01', 'per_page' => 1, 'page' => 9,
        ];

        if ($role === 'instructor') {
            $lowRated = User::factory()->create(['name' => 'Export Low Rating'] + $defaults);
            foreach ([[$matches[0], 5], [$matches[1], 4], [$wrongStatus, 5], [$wrongDate, 5], [$wrongSearch, 5], [$other, 5], [$lowRated, 2]] as [$user, $rating]) {
                $user->reviews()->create(['user_id' => $other->id, 'rating' => $rating]);
            }
            $filters['min_rating'] = 4;
        }

        $path = '/api/admin/'.$scope.'/export';
        $this->getJson($path)->assertUnauthorized();
        Sanctum::actingAs($other);
        $this->getJson($path)->assertForbidden();
        $this->signInAdmin();
        $this->getJson($path.'?role='.$otherRole)->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->getJson($path.'?min_rating=6')->assertUnprocessable()->assertJsonValidationErrors('min_rating');

        $response = $this->getJson($path.'?'.http_build_query($filters))->assertOk()
            ->assertDownload('athar-'.$scope.'.csv')
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = explode("\n", trim(substr($csv, 3)));
        $rows = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), $lines);
        $this->assertSame([
            ['ID', 'Name', 'Role', 'Status', 'Joined Date (UTC)'],
            [(string) $matches[1]->id, "'=Export Match", $role, 'active', '2026-10-01'],
            [(string) $matches[0]->id, "'=Export Match", $role, 'active', '2026-10-01'],
        ], $rows);
    }

    private function accountsAndCourse(): array
    {
        $instructor = User::factory()->create(['role' => 'instructor', 'phone' => '5551000200']);
        $student = User::factory()->create(['role' => 'student', 'phone' => '5551000300']);
        $category = DB::table('categories')->insertGetId(['name' => 'PHP', 'slug' => 'php-test']);
        $course = Course::create([
            'instructor_id' => $instructor->id, 'category_id' => $category,
            'title' => 'Programming', 'level' => 'beginner', 'status' => 'published',
        ]);

        return [$instructor, $student, $course];
    }

    private function signInAdmin(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
    }
}
