<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Models\Order;
use App\Services\Payment\StripePaymentService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\JsonResponse;

class PaymentController extends Controller
{
    public function __construct(private readonly StripePaymentService $paymentService) {}

    public function checkout(Request $request, Order $order): JsonResponse
    {
        $payment = $this->paymentService->createCheckout($request->user(), $order);

        return ResponseHelper::success(
            message: 'Checkout session created successfully',
            data: new PaymentResource($payment),
        );
    }
}
