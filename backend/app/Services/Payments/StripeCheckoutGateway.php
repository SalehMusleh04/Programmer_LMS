<?php

namespace App\Services\Payments;

interface StripeCheckoutGateway
{
    public function createSession(array $parameters, string $idempotencyKey): object;

    public function retrieveSession(string $sessionId): object;
}
