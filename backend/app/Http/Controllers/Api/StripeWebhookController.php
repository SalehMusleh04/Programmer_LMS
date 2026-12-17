<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    // POST /api/stripe/webhook  (called by Stripe, NOT by our frontend)
    public function handle(Request $request)
    {
        // 1) make sure the request really comes from Stripe (signature check)
        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                $request->header('Stripe-Signature'),
                config('services.stripe.webhook_secret')
            );
        } catch (UnexpectedValueException | SignatureVerificationException $e) {
            Log::warning('Stripe webhook rejected: ' . $e->getMessage());
            return response()->json(['message' => 'Invalid webhook'], 400);
        }

        $session = $event->data->object;

        // 2) act on the events we care about
        switch ($event->type) {
            case 'checkout.session.completed':
                // cards are "paid" immediately; some methods pay later (async)
                if ($session->payment_status === 'paid') {
                    $this->markPaid($session);
                }
                break;

            case 'checkout.session.async_payment_succeeded':
                $this->markPaid($session);
                break;

            case 'checkout.session.async_payment_failed':
            case 'checkout.session.expired':
                Payment::where('stripe_session_id', $session->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'failed']);
                break;
        }

        // 3) always answer 200 quickly, otherwise Stripe keeps retrying
        return response()->json(['received' => true]);
    }

    private function markPaid($session): void
    {
        $payment = Payment::where('stripe_session_id', $session->id)->first();

        // unknown session, or Stripe sent the same event twice -> do nothing
        if (! $payment || $payment->status === 'paid') {
            return;
        }

        // both updates succeed together, or neither does
        DB::transaction(function () use ($payment, $session) {
            $payment->update([
                'status'                   => 'paid',
                'stripe_payment_intent_id' => $session->payment_intent,
            ]);

            Enrollment::firstOrCreate(
                ['user_id' => $payment->user_id, 'course_id' => $payment->course_id],
                ['enrolled_at' => now()]
            );
        });
    }
}