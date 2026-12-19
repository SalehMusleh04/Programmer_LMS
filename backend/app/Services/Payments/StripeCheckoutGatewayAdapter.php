<?php

namespace App\Services\Payments;

use Stripe\StripeClient;

class StripeCheckoutGatewayAdapter implements StripeCheckoutGateway
{
    public function createSession(array $parameters, string $idempotencyKey): object
    {
        return (new StripeClient(config('services.stripe.secret')))
            ->checkout->sessions->create($parameters, ['idempotency_key' => $idempotencyKey]);
    }

    public function retrieveSession(string $sessionId): object
    {
        return (new StripeClient(config('services.stripe.secret')))
            ->checkout->sessions->retrieve($sessionId);
    }
}
