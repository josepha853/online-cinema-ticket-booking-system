<?php

namespace App\Services;

use App\Exceptions\MobileMoneyGatewayException;
use App\Models\Payment;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class RwandaMobileMoneyService
{
    public function __construct(private readonly PaymentService $payments) {}

    public function start(Payment $payment): Payment
    {
        if ($payment->status !== 'pending') {
            return $payment;
        }

        $status = $this->fetchStatus($payment);
        if ($status !== null) {
            return $this->applyStatus($payment, $status);
        }

        $this->initiate($payment);

        return $payment->fresh();
    }

    public function refresh(Payment $payment): Payment
    {
        if ($payment->status !== 'pending') {
            return $payment;
        }

        $status = $this->fetchStatus($payment);

        return $status === null ? $payment : $this->applyStatus($payment, $status);
    }

    private function initiate(Payment $payment): void
    {
        if (!$payment->payment_reference || !$payment->payer_phone) {
            throw new MobileMoneyGatewayException('The mobile-money payment is missing required payment details.', 422);
        }

        if ($payment->method === 'mtn_momo') {
            $config = $this->mtnConfig();
            $token = $this->mtnToken($config);
            $response = Http::acceptJson()
                ->withToken($token)
                ->withHeaders([
                    'X-Target-Environment' => $config['target_environment'],
                    'Ocp-Apim-Subscription-Key' => $config['subscription_key'],
                    'X-Reference-Id' => $payment->payment_reference,
                ])
                ->timeout(15)
                ->post(rtrim($config['base_url'], '/').'/collection/v1_0/requesttopay', [
                    'amount' => (string) $payment->amount,
                    'currency' => $payment->currency,
                    'externalId' => $payment->payment_reference,
                    'payer' => [
                        'partyIdType' => 'MSISDN',
                        'partyId' => $payment->payer_phone,
                    ],
                    'payerMessage' => 'Cinema booking '.$payment->booking_id,
                    'payeeNote' => 'Cinema ticket booking',
                ]);
        } elseif ($payment->method === 'airtel_money') {
            $config = $this->airtelConfig();
            $token = $this->airtelToken($config);
            $response = Http::acceptJson()
                ->withToken($token)
                ->withHeaders(['X-Country' => 'RW', 'X-Currency' => $payment->currency])
                ->timeout(15)
                ->post(rtrim($config['base_url'], '/').'/merchant/v1/payments/', [
                    'reference' => $payment->payment_reference,
                    'subscriber' => [
                        'country' => 'RW',
                        'currency' => $payment->currency,
                        'msisdn' => substr($payment->payer_phone, 3),
                    ],
                    'transaction' => [
                        'amount' => (float) $payment->amount,
                        'country' => 'RW',
                        'currency' => $payment->currency,
                        'id' => $payment->payment_reference,
                    ],
                ]);
        } else {
            throw new MobileMoneyGatewayException('Unsupported mobile-money provider.', 422);
        }

        if ($response->status() === 409) {
            return;
        }

        if ($response->status() >= 400 && $response->status() < 500) {
            $this->failPayment($payment);
            throw new MobileMoneyGatewayException('The mobile-money provider rejected this payment request.', 422);
        }

        if (!$response->successful()) {
            throw new MobileMoneyGatewayException('The mobile-money provider is temporarily unavailable. Check payment status before retrying.', 503);
        }
    }

    private function fetchStatus(Payment $payment): ?array
    {
        if (!$payment->payment_reference) {
            throw new MobileMoneyGatewayException('The mobile-money payment reference is missing.', 422);
        }

        if ($payment->method === 'mtn_momo') {
            $config = $this->mtnConfig();
            $response = Http::acceptJson()
                ->withToken($this->mtnToken($config))
                ->withHeaders([
                    'X-Target-Environment' => $config['target_environment'],
                    'Ocp-Apim-Subscription-Key' => $config['subscription_key'],
                ])
                ->timeout(15)
                ->get(rtrim($config['base_url'], '/').'/collection/v1_0/requesttopay/'.rawurlencode($payment->payment_reference));
        } elseif ($payment->method === 'airtel_money') {
            $config = $this->airtelConfig();
            $response = Http::acceptJson()
                ->withToken($this->airtelToken($config))
                ->withHeaders(['X-Country' => 'RW'])
                ->timeout(15)
                ->get(rtrim($config['base_url'], '/').'/standard/v1/payments/'.rawurlencode($payment->payment_reference));
        } else {
            throw new MobileMoneyGatewayException('Unsupported mobile-money provider.', 422);
        }

        if ($response->status() === 404) {
            return null;
        }

        if (!$response->successful()) {
            throw new MobileMoneyGatewayException('Could not verify the mobile-money payment status.', 503);
        }

        return $this->parseStatus($payment->method, $response);
    }

    private function parseStatus(string $method, Response $response): array
    {
        $data = $response->json();
        if (!is_array($data)) {
            throw new MobileMoneyGatewayException('The mobile-money provider returned an invalid status response.', 502);
        }

        if ($method === 'mtn_momo') {
            $source = $data;
        } else {
            $source = $data['data']['transaction'] ?? $data['data'] ?? $data['transaction'] ?? $data;
            if (!is_array($source)) {
                throw new MobileMoneyGatewayException('The mobile-money provider returned an invalid status response.', 502);
            }
        }

        $providerStatus = strtoupper((string) ($source['status'] ?? $data['status'] ?? ''));
        $result = match ($providerStatus) {
            'SUCCESSFUL', 'TS', 'COMPLETED', 'SUCCESS' => 'success',
            'FAILED', 'REJECTED', 'TF', 'ERROR' => 'failed',
            default => 'pending',
        };

        return [
            'result' => $result,
            'amount' => $source['amount'] ?? $data['amount'] ?? null,
            'currency' => $source['currency'] ?? $data['currency'] ?? null,
        ];
    }

    private function applyStatus(Payment $payment, array $status): Payment
    {
        if ($status['result'] === 'failed') {
            $this->failPayment($payment);

            return $payment->fresh();
        }

        if ($status['result'] !== 'success') {
            return $payment;
        }

        if ($status['amount'] === null || $status['currency'] === null) {
            throw new MobileMoneyGatewayException('The provider did not return verifiable payment amount and currency.', 502);
        }

        $this->payments->confirmVerifiedPayment(
            $payment,
            $payment->payment_reference,
            (string) $status['amount'],
            (string) $status['currency'],
        );

        return $payment->fresh();
    }

    private function failPayment(Payment $payment): void
    {
        $this->payments->recordVerifiedFailure($payment);
        $payment->forceFill(['payer_phone' => null])->save();
    }

    private function mtnToken(array $config): string
    {
        $cacheKey = 'mobile_money.mtn.token.'.hash('sha256', $config['api_user']);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = Http::acceptJson()
            ->withBasicAuth($config['api_user'], $config['api_key'])
            ->withHeaders(['Ocp-Apim-Subscription-Key' => $config['subscription_key']])
            ->timeout(15)
            ->post(rtrim($config['base_url'], '/').'/collection/token/');

        if (!$response->successful() || !is_string($response->json('access_token'))) {
            throw new MobileMoneyGatewayException('Could not authenticate with MTN MoMo.', 503);
        }

        $token = $response->json('access_token');
        Cache::put($cacheKey, $token, max(1, (int) $response->json('expires_in', 3600) - 60));

        return $token;
    }

    private function airtelToken(array $config): string
    {
        $cacheKey = 'mobile_money.airtel.token.'.hash('sha256', $config['client_id']);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = Http::acceptJson()
            ->asJson()
            ->timeout(15)
            ->post(rtrim($config['base_url'], '/').'/auth/oauth2/token', [
                'client_id' => $config['client_id'],
                'client_secret' => $config['client_secret'],
                'grant_type' => 'client_credentials',
            ]);

        if (!$response->successful() || !is_string($response->json('access_token'))) {
            throw new MobileMoneyGatewayException('Could not authenticate with Airtel Money.', 503);
        }

        $token = $response->json('access_token');
        Cache::put($cacheKey, $token, max(1, (int) $response->json('expires_in', 3600) - 60));

        return $token;
    }

    private function mtnConfig(): array
    {
        $config = [
            'base_url' => config('services.mtn_momo.base_url'),
            'target_environment' => config('services.mtn_momo.target_environment'),
            'subscription_key' => config('services.mtn_momo.subscription_key'),
            'api_user' => config('services.mtn_momo.api_user'),
            'api_key' => config('services.mtn_momo.api_key'),
        ];

        foreach ($config as $key => $value) {
            if (!is_string($value) || $value === '') {
                throw new MobileMoneyGatewayException('MTN MoMo is not configured. Set its server-side credentials.', 503);
            }
        }

        return $config;
    }

    private function airtelConfig(): array
    {
        $config = [
            'base_url' => config('services.airtel_money.base_url'),
            'client_id' => config('services.airtel_money.client_id'),
            'client_secret' => config('services.airtel_money.client_secret'),
        ];

        foreach ($config as $value) {
            if (!is_string($value) || $value === '') {
                throw new MobileMoneyGatewayException('Airtel Money is not configured. Set its server-side credentials.', 503);
            }
        }

        return $config;
    }
}
