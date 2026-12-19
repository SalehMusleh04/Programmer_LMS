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

        // 2) process only Checkout Session events; Stripe retries non-2xx responses.
        switch ($event->type) {
            case 'checkout.session.completed':
                if ($session->payment_status === 'paid') {
                    $this->markPaid($session);
                }
                break;

            case 'checkout.session.async_payment_succeeded':
                if ($session->payment_status !== 'paid') {
                    return response()->json(['message' => 'Stripe has not confirmed payment.'], 409);
                }
                $this->markPaid($session);
                break;

            case 'checkout.session.async_payment_failed':
            case 'checkout.session.expired':
                $updated = DB::transaction(function () use ($session) {
                    $payment = Payment::where('stripe_session_id', $session->id)->lockForUpdate()->first();
                    if (! $payment) {
                        return false;
                    }

                    // Never let a delayed failure/expiry event undo a paid sale.
                    if ($payment->status === 'pending') {
                        $payment->update(['status' => 'failed']);
                    }

                    return true;
                });
                if (! $updated) {
                    return response()->json(['message' => 'Payment record not found.'], 500);
                }
                break;
        }

        return response()->json(['received' => true]);
    }

    private function markPaid($session): void
    {
        DB::transaction(function () use ($session) {
            $payment = Payment::where('stripe_session_id', $session->id)->lockForUpdate()->first();
            if (! $payment) {
                throw new \RuntimeException('Stripe Checkout session has no local payment reservation.');
            }

            $metadataUserId = (int) ($session->metadata->user_id ?? 0);
            $metadataCourseId = (int) ($session->metadata->course_id ?? 0);
            $expectedMinorUnits = self::toMinorUnits((string) $payment->amount);

            if ($session->mode !== 'payment'
                || $metadataUserId !== (int) $payment->user_id
                || $metadataCourseId !== (int) $payment->course_id
                || (int) $session->amount_total !== $expectedMinorUnits
                || strtolower((string) $session->currency) !== strtolower($payment->currency)) {
                throw new \UnexpectedValueException('Stripe Checkout data does not match the payment reservation.');
            }

            if ($payment->status === 'paid') {
                return;
            }

            $payment->update([
                'status'                   => 'paid',
                'stripe_payment_intent_id' => is_string($session->payment_intent) ? $session->payment_intent : $session->payment_intent?->id,
            ]);

            Enrollment::firstOrCreate(
                ['user_id' => $payment->user_id, 'course_id' => $payment->course_id],
                ['course_version_id' => $payment->course_version_id, 'enrolled_at' => now()]
            );
        });
    }

    private static function toMinorUnits(string $amount): int
    {
        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $amount, $parts)) {
            throw new \UnexpectedValueException('Payment amount must have at most two decimal places.');
        }

        return ((int) $parts[1] * 100) + (int) str_pad($parts[2] ?? '', 2, '0');
    }
}
