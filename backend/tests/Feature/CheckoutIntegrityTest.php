<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\StripeCheckoutGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class CheckoutIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $instructor = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $category = Category::create(['name' => 'Programming', 'slug' => 'programming-'.Str::lower(Str::random(8))]);
        $this->course = Course::create([
            'instructor_id' => $instructor->id,
            'category_id' => $category->id,
            'title' => 'Concurrency in PHP',
            'price' => '19.99',
            'level' => 'intermediate',
            'status' => 'published',
        ]);
        Sanctum::actingAs($this->student);
    }

    public function test_first_paid_checkout_reserves_payment_and_uses_cents_and_idempotency_key(): void
    {
        $otherStudent = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $stripe = Mockery::mock(StripeCheckoutGateway::class);
        $stripe->shouldReceive('createSession')->once()->withArgs(function (array $parameters, string $key) {
            $this->assertNotSame('', $key);
            $this->assertSame(1999, $parameters['line_items'][0]['price_data']['unit_amount']);
            $this->assertSame((string) $this->student->id, (string) $parameters['metadata']['user_id']);
            $this->assertSame((string) $this->course->id, (string) $parameters['metadata']['course_id']);
            $this->assertSame('payment', $parameters['mode']);
            return true;
        })->andReturn((object) ['id' => 'cs_test_first', 'url' => 'https://checkout.stripe.test/first']);
        $this->app->instance(StripeCheckoutGateway::class, $stripe);

        $this->postJson("/api/courses/{$this->course->id}/checkout", ['user_id' => $otherStudent->id])
            ->assertOk()->assertJsonPath('url', 'https://checkout.stripe.test/first');

        $this->assertDatabaseHas('payments', [
            'user_id' => $this->student->id,
            'course_id' => $this->course->id,
            'stripe_session_id' => 'cs_test_first',
            'amount' => '19.99',
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertDatabaseMissing('payments', ['user_id' => $otherStudent->id]);
    }

    public function test_duplicate_request_reuses_open_session_without_creating_another_payment(): void
    {
        $stripe = Mockery::mock(StripeCheckoutGateway::class);
        $stripe->shouldReceive('createSession')->once()->andReturn((object) [
            'id' => 'cs_test_reused', 'url' => 'https://checkout.stripe.test/reused',
        ]);
        $stripe->shouldReceive('retrieveSession')->once()->with('cs_test_reused')->andReturn((object) [
            'id' => 'cs_test_reused', 'status' => 'open', 'url' => 'https://checkout.stripe.test/reused',
        ]);
        $this->app->instance(StripeCheckoutGateway::class, $stripe);

        $this->postJson("/api/courses/{$this->course->id}/checkout")->assertOk();
        $this->postJson("/api/courses/{$this->course->id}/checkout")
            ->assertOk()->assertJsonPath('reused', true);

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_retry_recovers_a_reservation_created_before_a_network_failure(): void
    {
        $key = (string) Str::uuid();
        Payment::create([
            'user_id' => $this->student->id,
            'course_id' => $this->course->id,
            'stripe_session_id' => null,
            'stripe_idempotency_key' => $key,
            'amount' => '19.99',
            'currency' => 'usd',
            'status' => 'pending',
        ]);
        $stripe = Mockery::mock(StripeCheckoutGateway::class);
        $stripe->shouldReceive('createSession')->once()->withArgs(function (array $parameters, string $actualKey) use ($key) {
            $this->assertSame($key, $actualKey);
            return true;
        })->andReturn((object) ['id' => 'cs_test_recovered', 'url' => 'https://checkout.stripe.test/recovered']);
        $this->app->instance(StripeCheckoutGateway::class, $stripe);

        $this->postJson("/api/courses/{$this->course->id}/checkout")
            ->assertOk()->assertJsonPath('url', 'https://checkout.stripe.test/recovered');

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', ['stripe_session_id' => 'cs_test_recovered', 'stripe_idempotency_key' => $key]);
    }

    public function test_old_uncertain_reservation_requires_reconciliation_instead_of_replaying_prunable_key(): void
    {
        $payment = Payment::create([
            'user_id' => $this->student->id,
            'course_id' => $this->course->id,
            'stripe_session_id' => null,
            'stripe_idempotency_key' => (string) Str::uuid(),
            'amount' => '19.99',
            'currency' => 'usd',
            'status' => 'pending',
        ]);
        $payment->forceFill(['created_at' => now()->subHours(24), 'updated_at' => now()->subHours(24)])->save();
        $stripe = Mockery::mock(StripeCheckoutGateway::class);
        $stripe->shouldNotReceive('createSession');
        $stripe->shouldNotReceive('retrieveSession');
        $this->app->instance(StripeCheckoutGateway::class, $stripe);

        $this->postJson("/api/courses/{$this->course->id}/checkout")
            ->assertConflict()->assertJsonPath('code', 'checkout_reconciliation_required');
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_expired_session_is_preserved_as_failed_and_replaced_with_a_new_attempt(): void
    {
        $oldPayment = Payment::create([
            'user_id' => $this->student->id,
            'course_id' => $this->course->id,
            'stripe_session_id' => 'cs_test_expired',
            'stripe_idempotency_key' => (string) Str::uuid(),
            'amount' => '19.99',
            'currency' => 'usd',
            'status' => 'pending',
        ]);
        $stripe = Mockery::mock(StripeCheckoutGateway::class);
        $stripe->shouldReceive('retrieveSession')->once()->with('cs_test_expired')->andReturn((object) [
            'id' => 'cs_test_expired', 'status' => 'expired', 'url' => null,
        ]);
        $stripe->shouldReceive('createSession')->once()->andReturn((object) [
            'id' => 'cs_test_new', 'url' => 'https://checkout.stripe.test/new',
        ]);
        $this->app->instance(StripeCheckoutGateway::class, $stripe);

        $this->postJson("/api/courses/{$this->course->id}/checkout")->assertOk();

        $this->assertDatabaseHas('payments', ['id' => $oldPayment->id, 'status' => 'failed']);
        $this->assertDatabaseHas('payments', ['stripe_session_id' => 'cs_test_new', 'status' => 'pending']);
        $this->assertDatabaseCount('payments', 2);
    }

    public function test_existing_enrollment_blocks_paid_checkout_and_free_enrollment_is_idempotent(): void
    {
        $stripe = Mockery::mock(StripeCheckoutGateway::class);
        $stripe->shouldNotReceive('createSession');
        $stripe->shouldNotReceive('retrieveSession');
        $this->app->instance(StripeCheckoutGateway::class, $stripe);

        Enrollment::create(['user_id' => $this->student->id, 'course_id' => $this->course->id]);
        $this->postJson("/api/courses/{$this->course->id}/checkout")->assertConflict();

        $this->course->update(['price' => '0.00']);
        $studentWithFreeCourse = User::factory()->create(['role' => 'student', 'status' => 'active']);
        Sanctum::actingAs($studentWithFreeCourse);
        $this->postJson("/api/courses/{$this->course->id}/checkout")
            ->assertOk()->assertJsonPath('enrolled', true);
        $this->postJson("/api/courses/{$this->course->id}/checkout")->assertConflict();
        $this->assertDatabaseHas('enrollments', ['user_id' => $studentWithFreeCourse->id, 'course_id' => $this->course->id]);
    }

    public function test_checkout_rejects_unauthenticated_users_and_missing_courses(): void
    {
        $stripe = Mockery::mock(StripeCheckoutGateway::class);
        $stripe->shouldNotReceive('createSession');
        $stripe->shouldNotReceive('retrieveSession');
        $this->app->instance(StripeCheckoutGateway::class, $stripe);

        $this->app['auth']->forgetGuards();
        $this->postJson("/api/courses/{$this->course->id}/checkout")->assertUnauthorized();

        Sanctum::actingAs($this->student);
        $this->postJson('/api/courses/999999/checkout')->assertNotFound();
    }

    public function test_mariadb_row_lock_blocks_a_competing_checkout_reservation(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('MariaDB row-lock behavior is covered by the isolated MySQL suite only.');
        }

        DB::table('users')->where('id', $this->student->id)->lockForUpdate()->first();
        config(['database.connections.checkout_lock_competitor' => config('database.connections.mysql')]);
        $competitor = DB::connection('checkout_lock_competitor');
        $competitor->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $competitor->beginTransaction();

        try {
            $competitor->table('users')->where('id', $this->student->id)->lockForUpdate()->first();
            $this->fail('A competing reservation unexpectedly acquired the locked student row.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('1205', $exception->getMessage());
        } finally {
            if ($competitor->transactionLevel() > 0) {
                $competitor->rollBack();
            }
            $competitor->disconnect();
        }
    }
}
