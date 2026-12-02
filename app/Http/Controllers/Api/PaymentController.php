<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BookingConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CreatePaymentRequest;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Show;
use App\Services\PaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PaymentController extends Controller
{
    public function options(Request $request, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'show_id' => ['sometimes', 'integer', 'exists:shows,show_id'],
        ]);
        $show = isset($data['show_id']) ? Show::query()->find($data['show_id']) : null;

        return ApiResponse::success(
            [
                'card_enabled' => in_array(config('app.env'), ['local', 'testing'], true),
                'cash_enabled' => $show && $show->isBookable() && $payments->cashPickupDeadline($show) !== null,
            ],
            'Payment options retrieved.',
        );
    }

    public function store(
        CreatePaymentRequest $request,
        Booking $booking,
        PaymentService $payments,
    ): JsonResponse {
        $data = $request->validated();

        try {
            if ($data['method'] === 'wallet') {
                Gate::authorize('view', $booking);
                $result = $payments->payWithWallet(
                    $request->user(),
                    $booking,
                    $data['idempotency_key'],
                );

                return ApiResponse::success(
                    [
                        'payment' => $result['payment'],
                        'booking' => $result['booking'],
                        'wallet_balance' => $result['wallet_balance'],
                    ],
                    $result['created'] ? 'Wallet payment completed.' : 'Existing wallet payment returned.',
                    $result['created'] ? 201 : 200,
                );
            }

            if ($data['method'] === 'card') {
                Gate::authorize('view', $booking);
                $result = $payments->payWithSimulatedCard(
                    $request->user(),
                    $booking,
                    $data['idempotency_key'],
                );

                return ApiResponse::success(
                    [
                        'payment' => $result['payment'],
                        'booking' => $result['booking'],
                    ],
                    'Simulated card payment approved. No real money was charged.',
                    $result['created'] ? 201 : 200,
                );
            }

            if ($data['method'] === 'cash') {
                Gate::authorize('view', $booking);
                $result = $payments->reserveForCashPickup(
                    $request->user(),
                    $booking,
                    $data['idempotency_key'],
                );

                return ApiResponse::success(
                    [
                        'payment' => $result['payment'],
                        'booking' => $result['booking'],
                    ],
                    'Cash pickup reservation created.',
                    $result['created'] ? 201 : 200,
                );
            }
        } catch (BookingConflictException $exception) {
            return ApiResponse::error($exception->getMessage(), 409);
        }

        return ApiResponse::error('Unsupported payment method.', 422);
    }

    public function show(Payment $payment): JsonResponse
    {
        Gate::authorize('view', $payment->booking);
        if (! in_array($payment->method, ['wallet', 'card', 'cash'], true)) {
            return ApiResponse::error('This payment method is no longer supported.', 422);
        }

        return ApiResponse::success($payment, 'Payment status retrieved.');
    }
}
