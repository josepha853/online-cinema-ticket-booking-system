<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BookingConflictException;
use App\Exceptions\MobileMoneyGatewayException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CreatePaymentRequest;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\RwandaMobileMoneyService;
use App\Support\ApiResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class PaymentController extends Controller
{
    public function options(): JsonResponse
    {
        return ApiResponse::success(
            ['demo_enabled' => in_array(config('app.env'), ['local', 'testing'], true)],
            'Payment options retrieved.',
        );
    }

    public function store(
        CreatePaymentRequest $request,
        Booking $booking,
        PaymentService $payments,
        RwandaMobileMoneyService $mobileMoney,
    ): JsonResponse {
        $data = $request->validated();

        try {
            if ($data['method'] === 'demo') {
                Gate::authorize('view', $booking);
                $result = $payments->payWithDemo(
                    $request->user(),
                    $booking,
                    $data['idempotency_key'],
                );

                return ApiResponse::success(
                    [
                        'payment' => $result['payment'],
                        'booking' => $result['booking'],
                    ],
                    'Demo payment completed. No real money was charged.',
                    $result['created'] ? 201 : 200,
                );
            }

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

            Gate::authorize('pay', $booking);
            $result = $payments->createPending(
                $request->user(),
                $booking,
                $data['method'],
                $data['idempotency_key'],
                $data['payer_phone'] ?? null,
            );

            if (in_array($data['method'], ['mtn_momo', 'airtel_money'], true)) {
                $result['payment'] = $mobileMoney->start($result['payment']);
            }
        } catch (BookingConflictException $exception) {
            return ApiResponse::error($exception->getMessage(), 409);
        } catch (MobileMoneyGatewayException $exception) {
            return ApiResponse::error($exception->getMessage(), $exception->httpStatus);
        } catch (ConnectionException) {
            return ApiResponse::error('The mobile-money provider could not be reached. Retry the same payment request to check its status.', 503);
        }

        $message = match ($result['payment']->status) {
            'paid' => 'Payment confirmed.',
            'failed' => 'The payment failed.',
            default => $result['created']
                ? 'Payment request sent. Approve it on your phone.'
                : 'Existing payment status returned.',
        };

        return ApiResponse::success($result['payment'], $message, $result['created'] ? 201 : 200);
    }

    public function show(
        Payment $payment,
        RwandaMobileMoneyService $mobileMoney,
    ): JsonResponse {
        Gate::authorize('view', $payment->booking);

        if (!in_array($payment->method, ['mtn_momo', 'airtel_money'], true)) {
            return ApiResponse::error('This payment does not use mobile money.', 422);
        }

        try {
            $payment = $mobileMoney->refresh($payment);
        } catch (BookingConflictException $exception) {
            return ApiResponse::error($exception->getMessage(), 409);
        } catch (MobileMoneyGatewayException $exception) {
            return ApiResponse::error($exception->getMessage(), $exception->httpStatus);
        } catch (ConnectionException) {
            return ApiResponse::error('The mobile-money provider could not be reached. Please check the payment status again.', 503);
        }

        return ApiResponse::success($payment, 'Payment status retrieved.');
    }
}
