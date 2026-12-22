<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\RequestRefundRequest;
use App\Http\Resources\RefundResource;
use App\Models\Payment;
use App\Services\Payment\RefundService;
use Symfony\Component\HttpFoundation\JsonResponse;

class RefundController extends Controller
{
    public function __construct(private readonly RefundService $refundService) {}

    public function store(RequestRefundRequest $request, Payment $payment): JsonResponse
    {
        $refund = $this->refundService->requestRefund(
            $payment->id,
            $request->user()->id,
            array_map('intval', $request->validated('ticket_ids')),
            $request->validated('idempotency_key'),
            $request->validated('reason') ?? 'requested_by_customer',
        );

        return ResponseHelper::success(
            message: 'Refund requested successfully',
            data: new RefundResource($refund),
            status: 202,
        );
    }
}
