<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Http\Request;
use Stripe\StripeClient;

class PaymentController extends Controller
{
    // POST /api/courses/{course}/checkout  (student only)
    public function checkout(Request $request, Course $course)
    {
        $user = $request->user();

        // 1) the course must be published
        if ($course->status !== 'published') {
            return response()->json(['message' => 'This course is not available.'], 404);
        }

        // 2) already enrolled? don't let them pay twice
        $alreadyEnrolled = Enrollment::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->exists();

        if ($alreadyEnrolled) {
            return response()->json(['message' => 'You are already enrolled in this course.'], 409);
        }

        // 3) free course -> enroll directly, no Stripe
        if (! $course->isPaid()) {
            Enrollment::create([
                'user_id'     => $user->id,
                'course_id'   => $course->id,
                'enrolled_at' => now(),
            ]);

            return response()->json(['enrolled' => true, 'course_id' => $course->id]);
        }

        // 4) paid course -> create a Stripe Checkout Session
        $stripe   = new StripeClient(config('services.stripe.secret'));
        $frontend = config('services.frontend_url');

        $session = $stripe->checkout->sessions->create([
            'mode'                => 'payment',
            'customer_email'      => $user->email,
            'client_reference_id' => $user->id,
            'line_items' => [[
                'quantity'   => 1,
                'price_data' => [
                    'currency'     => 'usd',
                    'unit_amount'  => (int) round($course->price * 100), // Stripe wants cents: 19.99 -> 1999
                    'product_data' => ['name' => $course->title],
                ],
            ]],
            // we read these back in the webhook to know who bought what
            'metadata' => [
                'user_id'   => $user->id,
                'course_id' => $course->id,
            ],
            // {CHECKOUT_SESSION_ID} is replaced by Stripe itself
            'success_url' => $frontend . '/payment/success?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url'  => $frontend . '/payment/failed?course=' . $course->id,
        ]);

        // 5) save it as "pending" -> the webhook will change it to "paid"
        Payment::create([
            'user_id'           => $user->id,
            'course_id'         => $course->id,
            'stripe_session_id' => $session->id,
            'amount'            => $course->price,
            'currency'          => 'usd',
            'status'            => 'pending',
        ]);

        return response()->json(['url' => $session->url]);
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
            'amount'     => (float) $payment->amount,
            'currency'   => $payment->currency,
            'course'     => $payment->course,
            'created_at' => $payment->created_at,
        ]);
    }
}