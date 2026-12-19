<?php

namespace Tests\Feature\Instructor;

use App\Models\Category;
use App\Models\Course;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EarningsTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $otherInstructor;

    private User $student;

    private Course $firstCourse;

    private Course $secondCourse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->instructor = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $this->otherInstructor = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $this->student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $category = Category::create(['name' => 'Programming', 'slug' => 'programming-'.Str::lower(Str::random(8))]);
        $this->firstCourse = $this->makeCourse($this->instructor, $category, 'Laravel API');
        $this->secondCourse = $this->makeCourse($this->instructor, $category, 'React Applications');
        Sanctum::actingAs($this->instructor);
    }

    public function test_empty_earnings_returns_zero_summary_and_empty_lists(): void
    {
        $response = $this->getJson('/api/instructor/earnings')->assertOk();
        $response->assertJsonPath('summary.confirmed_purchase_count', 0)
            ->assertJsonCount(0, 'summary.gross_paid_sales')
            ->assertJsonCount(0, 'course_sales')
            ->assertJsonCount(0, 'transactions.data');
    }

    public function test_paid_totals_are_historical_currency_specific_and_isolated_to_owned_courses(): void
    {
        $this->payment($this->firstCourse, 'cs-paid-a', 'paid', '19.99', 'usd', '2026-12-10 10:00:00');
        $this->payment($this->firstCourse, 'cs-paid-b', 'paid', '20.01', 'usd', '2026-12-11 10:00:00');
        $this->payment($this->secondCourse, 'cs-paid-c', 'paid', '12.50', 'eur', '2026-12-12 10:00:00');
        $this->payment($this->secondCourse, 'cs-pending', 'pending', '99.99', 'usd', '2026-12-12 11:00:00');
        $this->payment($this->firstCourse, 'cs-failed', 'failed', '88.88', 'usd', '2026-12-12 12:00:00');
        $otherCourse = $this->makeCourse($this->otherInstructor, $this->firstCourse->category, 'Private other course');
        $this->payment($otherCourse, 'cs-other', 'paid', '500.00', 'usd', '2026-12-12 13:00:00');

        $response = $this->getJson('/api/instructor/earnings')->assertOk();
        $response->assertJsonPath('summary.confirmed_purchase_count', 3)
            ->assertJsonPath('summary.gross_paid_sales.0.currency', 'EUR')
            ->assertJsonPath('summary.gross_paid_sales.1.currency', 'USD')
            ->assertJsonPath('course_sales.0.course_title', 'Laravel API')
            ->assertJsonPath('course_sales.0.confirmed_purchases', 2)
            ->assertJsonPath('transactions.total', 5)
            ->assertJsonMissing(['course_title' => 'Private other course'])
            ->assertJsonMissing(['student_email' => $this->student->email]);

        $gross = collect($response->json('summary.gross_paid_sales'))->keyBy('currency');
        $this->assertSame('12.50', number_format((float) $gross['EUR']['gross_paid_sales'], 2, '.', ''));
        $this->assertSame('40.00', number_format((float) $gross['USD']['gross_paid_sales'], 2, '.', ''));
        $this->assertSame('40.00', number_format((float) $response->json('course_sales.0.gross_paid_sales'), 2, '.', ''));
    }

    public function test_course_date_and_status_filters_apply_to_summary_and_history(): void
    {
        $this->payment($this->firstCourse, 'cs-paid-old', 'paid', '9.00', 'usd', '2026-12-01 08:00:00');
        $this->payment($this->firstCourse, 'cs-paid-new', 'paid', '15.25', 'usd', '2026-12-15 08:00:00');
        $this->payment($this->secondCourse, 'cs-pending-new', 'pending', '30.00', 'usd', '2026-12-15 09:00:00');

        $response = $this->getJson('/api/instructor/earnings?course_id='.$this->firstCourse->id.'&from_date=2026-12-10&to_date=2026-12-20&status=paid')->assertOk();
        $response->assertJsonPath('summary.confirmed_purchase_count', 1)
            ->assertJsonPath('transactions.total', 1)
            ->assertJsonPath('transactions.data.0.course_id', $this->firstCourse->id)
            ->assertJsonPath('transactions.data.0.status', 'paid');
        $this->assertSame('15.25', (string) $response->json('summary.gross_paid_sales.0.gross_paid_sales'));

        $failedFilter = $this->getJson('/api/instructor/earnings?status=failed')->assertOk();
        $failedFilter->assertJsonPath('summary.confirmed_purchase_count', 0)->assertJsonCount(0, 'summary.gross_paid_sales');
    }

    public function test_pagination_invalid_filters_and_other_instructor_course_are_handled(): void
    {
        for ($index = 1; $index <= 12; $index++) {
            $this->payment($this->firstCourse, 'cs-page-'.$index, 'paid', '1.00', 'usd', '2026-12-'.str_pad((string) min($index, 28), 2, '0').' 10:00:00');
        }

        $firstPage = $this->getJson('/api/instructor/earnings?per_page=5')->assertOk();
        $firstPage->assertJsonPath('transactions.current_page', 1)
            ->assertJsonPath('transactions.per_page', 5)
            ->assertJsonPath('transactions.total', 12)
            ->assertJsonCount(5, 'transactions.data');

        $secondPage = $this->getJson('/api/instructor/earnings?per_page=5&page=2')->assertOk();
        $secondPage->assertJsonPath('transactions.current_page', 2)->assertJsonCount(5, 'transactions.data');

        $foreignCourse = $this->makeCourse($this->otherInstructor, $this->firstCourse->category, 'Foreign');
        $this->getJson('/api/instructor/earnings?course_id='.$foreignCourse->id)->assertUnprocessable();
        $this->getJson('/api/instructor/earnings?from_date=2026-12-20&to_date=2026-12-01')->assertUnprocessable();
        $this->getJson('/api/instructor/earnings?status=refunded')->assertUnprocessable();
    }

    public function test_students_cannot_read_instructor_earnings_and_overview_matches_paid_totals(): void
    {
        $this->payment($this->firstCourse, 'cs-overview-a', 'paid', '10.00', 'usd', '2026-12-10 10:00:00');
        $this->payment($this->firstCourse, 'cs-overview-b', 'pending', '100.00', 'usd', '2026-12-10 11:00:00');

        Sanctum::actingAs(User::factory()->create(['role' => 'student', 'status' => 'active']));
        $this->getJson('/api/instructor/earnings')->assertForbidden();
        $this->getJson('/api/instructor/dashboard')->assertForbidden();

        Sanctum::actingAs($this->instructor);
        $earnings = $this->getJson('/api/instructor/earnings')->assertOk();
        $overview = $this->getJson('/api/instructor/dashboard')->assertOk();
        $this->assertSame((int) $overview->json('sales.0.sales'), $earnings->json('summary.confirmed_purchase_count'));
        $this->assertSame((string) $overview->json('sales.0.gross'), (string) $earnings->json('summary.gross_paid_sales.0.gross_paid_sales'));
    }

    private function makeCourse(User $owner, Category $category, string $title): Course
    {
        return Course::create([
            'instructor_id' => $owner->id,
            'category_id' => $category->id,
            'title' => $title,
            'price' => '99.00',
            'level' => 'beginner',
            'status' => 'published',
        ]);
    }

    private function payment(Course $course, string $sessionId, string $status, string $amount, string $currency, string $createdAt): void
    {
        $payment = Payment::create([
            'user_id' => $this->student->id,
            'course_id' => $course->id,
            'stripe_session_id' => $sessionId,
            'amount' => $amount,
            'currency' => $currency,
            'status' => $status,
        ]);
        $payment->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();
    }
}
