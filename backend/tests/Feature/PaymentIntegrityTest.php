<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Course $course;

    private Payment $payment;

    private string $webhookSecret = 'whsec_test_integrity_secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.webhook_secret' => $this->webhookSecret]);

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
        $this->payment = Payment::create([
            'user_id' => $this->student->id,
            'course_id' => $this->course->id,
            'stripe_session_id' => 'cs_test_'.Str::random(20),
            'stripe_idempotency_key' => (string) Str::uuid(),
            'amount' => '19.99',
            'currency' => 'usd',
            'status' => 'pending',
        ]);
    }

    public function test_signed_success_webhook_is_idempotent_and_creates_one_enrollment(): void
    {
        $this->sendWebhook('checkout.session.completed', $this->sessionPayload());
        $this->sendWebhook('checkout.session.completed', $this->sessionPayload());

        $this->assertDatabaseHas('payments', ['id' => $this->payment->id, 'status' => 'paid']);
        $this->assertDatabaseHas('payments', ['id' => $this->payment->id, 'stripe_payment_intent_id' => 'pi_test_123']);
        $this->assertDatabaseCount('enrollments', 1);
        $this->assertDatabaseHas('enrollments', ['user_id' => $this->student->id, 'course_id' => $this->course->id]);
    }

    public function test_late_failure_event_cannot_revert_verified_payment(): void
    {
        $this->sendWebhook('checkout.session.completed', $this->sessionPayload());
        $this->sendWebhook('checkout.session.expired', $this->sessionPayload());

        $this->assertDatabaseHas('payments', ['id' => $this->payment->id, 'status' => 'paid']);
        $this->assertDatabaseCount('enrollments', 1);
    }

    public function test_success_after_an_earlier_failed_event_restores_verified_purchase_atomically(): void
    {
        $this->sendWebhook('checkout.session.async_payment_failed', $this->sessionPayload());
        $this->assertDatabaseHas('payments', ['id' => $this->payment->id, 'status' => 'failed']);
        $this->assertDatabaseCount('enrollments', 0);

        $this->sendWebhook('checkout.session.async_payment_succeeded', $this->sessionPayload());
        $this->assertDatabaseHas('payments', ['id' => $this->payment->id, 'status' => 'paid']);
        $this->assertDatabaseCount('enrollments', 1);
    }

    public function test_unknown_session_is_not_acknowledged_as_success(): void
    {
        $session = $this->sessionPayload();
        $session['id'] = 'cs_test_unknown';

        $this->sendWebhook('checkout.session.completed', $session, 500);

        $this->assertDatabaseHas('payments', ['id' => $this->payment->id, 'status' => 'pending']);
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_mismatched_stripe_amount_cannot_mark_payment_paid_or_grant_access(): void
    {
        $session = $this->sessionPayload();
        $session['amount_total'] = 1998;

        $this->sendWebhook('checkout.session.completed', $session, 500);

        $this->assertDatabaseHas('payments', ['id' => $this->payment->id, 'status' => 'pending']);
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_invalid_webhook_signature_does_not_change_payment_or_enrollment(): void
    {
        $payload = json_encode(['id' => 'evt_invalid', 'type' => 'checkout.session.completed', 'data' => ['object' => $this->sessionPayload()]], JSON_THROW_ON_ERROR);
        $response = $this->call('POST', '/api/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't=1,v1=invalid',
        ], $payload);

        $response->assertBadRequest();
        $this->assertDatabaseHas('payments', ['id' => $this->payment->id, 'status' => 'pending']);
        $this->assertDatabaseCount('enrollments', 0);
    }

    private function sendWebhook(string $type, array $session, int $expectedStatus = 200): void
    {
        $payload = json_encode([
            'id' => 'evt_'.Str::random(20),
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => $session],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $this->webhookSecret);

        $this->call('POST', '/api/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload)->assertStatus($expectedStatus);
    }

    private function sessionPayload(): array
    {
        return [
            'id' => $this->payment->stripe_session_id,
            'object' => 'checkout.session',
            'mode' => 'payment',
            'payment_status' => 'paid',
            'status' => 'complete',
            'amount_total' => 1999,
            'currency' => 'usd',
            'payment_intent' => 'pi_test_123',
            'metadata' => [
                'user_id' => (string) $this->student->id,
                'course_id' => (string) $this->course->id,
            ],
        ];
    }
}
