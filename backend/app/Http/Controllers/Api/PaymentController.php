<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Services\Payments\StripeCheckoutGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    // POST /api/courses/{course}/checkout  (student only)
    public function checkout(Request $request, Course $course, StripeCheckoutGateway $stripe)
    {
        $user = $request->user();

        // 1) the course must be published
        if ($course->status !== 'published') {
            return response()->json(['message' => 'This course is not available.'], 404);
        }

        $reservation = DB::transaction(function () use ($user, $course) {
            // Serialize checkout reservations even when there is no payment row yet.
            $lockedUser = $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $lockedCourse = Course::query()->whereKey($course->id)->lockForUpdate()->firstOrFail();

            if ($lockedCourse->status !== 'published') {
                return ['error' => response()->json(['message' => 'This course is not available.'], 404)];
            }

            if (Enrollment::where('user_id', $lockedUser->id)->where('course_id', $lockedCourse->id)->exists()) {
                return ['error' => response()->json(['message' => 'You are already enrolled in this course.'], 409)];
            }

            if (! $lockedCourse->isPaid()) {
                Enrollment::firstOrCreate(
                    ['user_id' => $lockedUser->id, 'course_id' => $lockedCourse->id],
                    ['course_version_id' => $lockedCourse->active_version_id, 'enrolled_at' => now()]
                );

                return ['free' => true];
            }

            $pending = Payment::where('user_id', $lockedUser->id)
                ->where('course_id', $lockedCourse->id)
                ->where('status', 'pending')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($pending) {
                return ['payment' => $pending, 'course' => $lockedCourse, 'existing' => true];
            }

            $payment = Payment::create([
                'user_id' => $lockedUser->id,
                'course_id' => $lockedCourse->id,
                'course_version_id' => $lockedCourse->active_version_id,
                'stripe_session_id' => null,
                'stripe_idempotency_key' => (string) Str::uuid(),
                'amount' => $lockedCourse->price,
                'currency' => 'usd',
                'status' => 'pending',
            ]);

            return ['payment' => $payment, 'course' => $lockedCourse, 'existing' => false];
        });

        if (isset($reservation['error'])) {
            return $reservation['error'];
        }
        if (! empty($reservation['free'])) {
            return response()->json(['enrolled' => true, 'course_id' => $course->id]);
        }

        /** @var Payment $payment */
        $payment = $reservation['payment'];
        /** @var Course $checkoutCourse */
        $checkoutCourse = $reservation['course'];
        // Stripe may prune idempotency keys after 24 hours. If no session ID
        // was saved, replaying an old uncertain call could create another session.
        if (! $payment->stripe_session_id
            && ! empty($reservation['existing'])
            && $payment->created_at->lt(now()->subHours(23))) {
            return response()->json([
                'message' => 'This checkout needs payment reconciliation before it can be retried.',
                'code' => 'checkout_reconciliation_required',
                'status' => 'pending',
            ], 409);
        }

        if ($payment->stripe_session_id) {
            // Do not silently replace a session Stripe cannot confirm.
            $existingSession = $stripe->retrieveSession($payment->stripe_session_id);

            if ($existingSession->status === 'open' && $existingSession->url) {
                return response()->json(['url' => $existingSession->url, 'reused' => true]);
            }
            if ($existingSession->status === 'open') {
                return response()->json(['message' => 'Checkout is available but its redirect link is missing. Please retry shortly.'], 502);
            }
            if ($existingSession->status === 'complete') {
                return response()->json(['message' => 'Payment confirmation is processing.', 'status' => 'pending'], 409);
            }

            DB::transaction(function () use ($payment) {
                $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if ($lockedPayment->status === 'pending') {
                    $lockedPayment->update(['status' => 'failed']);
                }
            });

            return $this->checkout($request, $course, $stripe);
        }

        $frontend = config('services.frontend_url');

        $session = $stripe->createSession([
            'mode'                => 'payment',
            'customer_email'      => $user->email,
            'client_reference_id' => $user->id,
            'line_items' => [[
                'quantity'   => 1,
                'price_data' => [
                    'currency'     => 'usd',
                    'unit_amount'  => self::toMinorUnits((string) $payment->amount),
                    'product_data' => ['name' => $checkoutCourse->title],
                ],
            ]],
            // we read these back in the webhook to know who bought what
            'metadata' => [
                'user_id'   => $user->id,
                'course_id' => $checkoutCourse->id,
            ],
            // {CHECKOUT_SESSION_ID} is replaced by Stripe itself
            'success_url' => $frontend . '/payment/success?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url'  => $frontend . '/payment/failed?course=' . $checkoutCourse->id,
        ], $payment->stripe_idempotency_key);

        DB::transaction(function () use ($payment, $session) {
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($lockedPayment->stripe_session_id && $lockedPayment->stripe_session_id !== $session->id) {
                throw new \RuntimeException('Stripe returned a session different from the reserved checkout.');
            }
            $lockedPayment->update(['stripe_session_id' => $session->id]);
        });

        return response()->json(['url' => $session->url]);
    }

    private static function toMinorUnits(string $amount): int
    {
        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $amount, $parts)) {
            throw new \UnexpectedValueException('Course price must have at most two decimal places.');
        }

        return ((int) $parts[1] * 100) + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    // GET /api/payments/{sessionId}  -> the success page asks "did the webhook mark it paid yet?"
    public function status(Request $request, string $sessionId)
    {
        $payment = Payment::where('stripe_session_id', $sessionId)
            ->where('user_id', $request->user()->id) // only your own payment
            ->with('course:id,title,thumbnail')
            ->firstOrFail();

        return response()->json([
            'status'     => $payment->status,
            'amount'     => (string) $payment->amount,
            'currency'   => $payment->currency,
            'course'     => $payment->course,
            'created_at' => $payment->created_at,
        ]);
    }
}
