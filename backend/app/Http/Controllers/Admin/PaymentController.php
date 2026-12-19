<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\PaymentIndexRequest;
use App\Http\Resources\Admin\PaymentResource;
use App\Models\Payment;
use App\Services\Admin\CsvDownload;
use App\Services\Admin\PaymentReporting;

class PaymentController
{
    public function __construct(private readonly PaymentReporting $reporting) {}

    public function index(PaymentIndexRequest $request)
    {
        return PaymentResource::collection($this->reporting->transactions($request->validated())
            ->paginate($request->integer('per_page', 15)));
    }

    public function statistics(PaymentIndexRequest $request)
    {
        return response()->json(['data' => $this->reporting->statistics($request->validated())]);
    }

    public function courseOptions(PaymentIndexRequest $request)
    {
        return response()->json(['data' => $this->reporting->courseOptions($request->validated('search'), $request->validated('course_id'))]);
    }

    public function show(int $id)
    {
        return new PaymentResource(Payment::with(['user', 'course'])->findOrFail($id));
    }

    public function export(PaymentIndexRequest $request)
    {
        return CsvDownload::stream('athar-payments.csv', ['Transaction ID', 'Student', 'Course', 'Amount', 'Currency', 'Status', 'Created (UTC)'],
            $this->reporting->transactions($request->validated())->lazy(250),
            fn (Payment $payment) => [$payment->id, $payment->user?->name, $payment->course?->title,
                $payment->amount, strtoupper($payment->currency), $payment->status, $payment->created_at?->toIso8601String()]);
    }
}
