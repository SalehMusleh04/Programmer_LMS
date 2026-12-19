<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student' => ['id' => $this->user?->id, 'name' => $this->user?->name, 'email' => $this->user?->email, 'avatar_url' => $this->user?->avatar_url],
            'course' => ['id' => $this->course?->id, 'title' => $this->course?->title, 'thumbnail' => $this->course?->thumbnail],
            'amount' => $this->amount,
            'currency' => strtoupper($this->currency),
            'status' => $this->status,
            'created_at' => $this->created_at,
            'updated_at' => $this->when($request->route('id') !== null, $this->updated_at),
            'stripe_session_id' => $this->when($request->route('id') !== null, $this->stripe_session_id),
            'stripe_payment_intent_id' => $this->when($request->route('id') !== null, $this->stripe_payment_intent_id),
        ];
    }
}
