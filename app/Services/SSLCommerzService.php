<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SSLCommerzService
{
    protected string $storeId;
    protected string $storePassword;
    protected string $apiDomain;
    protected string $initiateEndpoint;
    protected string $validationEndpoint;

    public function __construct()
    {
        $this->storeId = config('sslcommerz.store_id', 'testbox');
        $this->storePassword = config('sslcommerz.store_password', 'qwerty');
        $this->apiDomain = config('sslcommerz.api_domain', 'https://sandbox.sslcommerz.com');
        $this->initiateEndpoint = config('sslcommerz.initiate_endpoint', '/gwprocess/v4/api.php');
        $this->validationEndpoint = config('sslcommerz.validation_endpoint', '/validator/api/validationserverAPI.php');
    }

    /**
     * Initiate payment session with SSLCommerz gateway.
     */
    public function initiatePayment(Payment $payment, array $customerData = []): array
    {
        $user = $payment->user;
        $food = $payment->food;

        $postData = [
            'store_id' => $this->storeId,
            'store_passwd' => $this->storePassword,
            'total_amount' => number_format($payment->amount, 2, '.', ''),
            'currency' => $payment->currency ?? 'BDT',
            'tran_id' => $payment->tran_id,
            'success_url' => route('payment.success'),
            'fail_url' => route('payment.fail'),
            'cancel_url' => route('payment.cancel'),
            'ipn_url' => route('payment.ipn'),
            'cus_name' => $customerData['name'] ?? ($user ? $user->name : 'Consumer'),
            'cus_email' => $customerData['email'] ?? ($user ? $user->email : 'consumer@example.com'),
            'cus_add1' => $customerData['address'] ?? ($user->address ?? 'Dhaka, Bangladesh'),
            'cus_city' => 'Dhaka',
            'cus_postcode' => '1000',
            'cus_country' => 'Bangladesh',
            'cus_phone' => $customerData['phone'] ?? ($user->phone ?? '01700000000'),
            'shipping_method' => 'NO',
            'product_name' => $food ? $food->food_name : 'LeftoverLink Surplus Food',
            'product_category' => $food ? ($food->category ?? 'Food') : 'Food',
            'product_profile' => 'general',
        ];

        try {
            $url = rtrim($this->apiDomain, '/') . '/' . ltrim($this->initiateEndpoint, '/');

            $response = Http::asForm()
                ->timeout(15)
                ->post($url, $postData);

            if ($response->successful()) {
                $result = $response->json();

                if (isset($result['status']) && strtolower((string) $result['status']) === 'success' && !empty($result['GatewayPageURL'])) {
                    return [
                        'status' => 'SUCCESS',
                        'gateway_url' => $result['GatewayPageURL'],
                        'sessionkey' => $result['sessionkey'] ?? null,
                        'is_mock' => false,
                        'raw' => $result,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::error('SSLCommerz initiation API error: ' . $e->getMessage());
        }

        // Mock gateway is ONLY permitted in non-production environments when explicitly enabled.
        if (config('sslcommerz.mock_enabled', false) && !app()->environment('production')) {
            return [
                'status' => 'SUCCESS',
                'gateway_url' => route('payment.mock_gateway', ['tran_id' => $payment->tran_id]),
                'sessionkey' => 'MOCK_SESS_' . hash_hmac('sha256', $payment->tran_id, (string) config('app.key')),
                'is_mock' => true,
            ];
        }

        return [
            'status' => 'FAILED',
            'gateway_url' => null,
            'is_mock' => false,
            'message' => 'Unable to connect to SSLCommerz payment gateway.',
        ];
    }

    /**
     * Generate a deterministic HMAC token for explicitly-enabled local mock transactions.
     */
    public function generateMockToken(string $tranId): string
    {
        return hash_hmac('sha256', 'mock_sslcommerz:' . $tranId, (string) config('app.key'));
    }

    /**
     * Verify a mock transaction token when mock mode is explicitly enabled in non-production.
     */
    public function verifyMockToken(string $tranId, ?string $token): bool
    {
        if (!config('sslcommerz.mock_enabled', false) || app()->environment('production') || empty($token)) {
            return false;
        }

        return hash_equals($this->generateMockToken($tranId), $token);
    }

    /**
     * Server-to-server payment validation with SSLCommerz.
     * Always fails closed: never treats unreachable, invalid, or mismatched responses as valid.
     */
    public function validatePayment(string $valId, string $tranId, float $amount, string $currency = 'BDT'): array
    {
        if (empty($valId) || empty($tranId)) {
            return [
                'is_valid' => false,
                'reason' => 'Missing payment validation or transaction identifier.',
            ];
        }

        try {
            $url = rtrim($this->apiDomain, '/') . '/' . ltrim($this->validationEndpoint, '/');

            $queryParams = [
                'val_id' => $valId,
                'store_id' => $this->storeId,
                'store_passwd' => $this->storePassword,
                'v' => '1',
                'format' => 'json',
            ];

            $response = Http::timeout(15)
                ->get($url, $queryParams);

            if ($response->successful()) {
                $result = $response->json();

                $statusValid = isset($result['status']) && in_array(strtoupper((string) $result['status']), ['VALID', 'VALIDATED'], true);
                $tranMatches = isset($result['tran_id']) && $result['tran_id'] === $tranId;
                $amountMatches = isset($result['amount']) && abs((float) $result['amount'] - $amount) <= 0.01;
                $currencyMatches = !isset($result['currency']) || strtoupper((string) $result['currency']) === strtoupper($currency);

                if ($statusValid && $tranMatches && $amountMatches && $currencyMatches) {
                    return [
                        'is_valid' => true,
                        'is_mock' => false,
                        'card_type' => $result['card_type'] ?? 'SSLCOMMERZ-PAYMENT',
                        'card_no' => $result['card_no'] ?? null,
                        'bank_tran_id' => $result['bank_tran_id'] ?? null,
                        'tran_date' => $result['tran_date'] ?? now()->toDateTimeString(),
                        'raw' => $result,
                    ];
                }

                return [
                    'is_valid' => false,
                    'reason' => 'SSLCommerz validation failed or returned mismatched transaction details.',
                    'raw' => $result,
                ];
            }

            return [
                'is_valid' => false,
                'reason' => 'SSLCommerz validation endpoint returned HTTP ' . $response->status(),
            ];
        } catch (\Throwable $e) {
            Log::error('SSLCommerz validation API error: ' . $e->getMessage());

            return [
                'is_valid' => false,
                'reason' => 'SSLCommerz validation request failed: ' . $e->getMessage(),
            ];
        }
    }
}
