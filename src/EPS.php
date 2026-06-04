<?php

namespace Sixersoft\Eps;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Sixersoft\Eps\Support\CurrencyConverter;

class EPS
{
    protected array $config;

    protected ?string $token = null;

    protected CurrencyConverter $currencyConverter;

    public function __construct(array $config = [])
    {
        $this->config = array_merge($this->getDefaultConfig(), $config);
        $this->currencyConverter = new CurrencyConverter($this->config['currency_conversion'] ?? []);
    }

    /**
     * Get default configuration.
     */
    protected function getDefaultConfig(): array
    {
        return [
            'is_sandbox' => true,
            'merchant_id' => '',
            'store_id' => '',
            'username' => '',
            'password' => '',
            'hash_key' => '',
            'token_url' => null,
            'init_url' => null,
            'verify_url' => null,
            'currency_conversion' => [
                'enabled' => false,
                'default_to' => 'BDT',
                'rates' => [
                    'USD' => 117.50,
                    'EUR' => 127.00,
                    'GBP' => 150.00,
                    'INR' => 1.40,
                    // Add more as needed. Update manually or via your own source.
                ],
            ],
            'log_channel' => 'daily',
        ];
    }

    /**
     * Set or override config at runtime.
     */
    public function setConfig(array $config): self
    {
        $this->config = array_merge($this->config, $config);
        $this->currencyConverter = new CurrencyConverter($this->config['currency_conversion'] ?? []);
        $this->token = null; // reset token
        return $this;
    }

    /**
     * Get current config.
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    /**
     * Get the Currency Converter instance (for custom use).
     */
    public function currency(): CurrencyConverter
    {
        return $this->currencyConverter;
    }

    /**
     * Convert any amount to BDT (if conversion enabled).
     */
    public function convertToBDT(float $amount, string $fromCurrency = 'USD'): float
    {
        return $this->currencyConverter->convert($amount, $fromCurrency, 'BDT');
    }

    /**
     * Generate x-hash (HMAC SHA512 + Base64) - exactly as per EPS guide.
     */
    public function generateHash(string $data): string
    {
        $key = $this->config['hash_key'] ?? '';
        $hmacDigest = hash_hmac('sha512', $data, $key, true);
        return base64_encode($hmacDigest);
    }

    /**
     * Get Bearer Token from EPS.
     */
    public function getToken(): ?string
    {
        if ($this->token) {
            return $this->token;
        }

        $username = $this->config['username'] ?? '';
        $password = $this->config['password'] ?? '';
        $hashKey = $this->config['hash_key'] ?? '';

        if (empty($username) || empty($password) || empty($hashKey)) {
            $this->log('error', 'EPS credentials missing in config');
            return null;
        }

        $xHash = $this->generateHash($username);
        $url = $this->config['token_url'] ?? ($this->config['is_sandbox'] 
            ? 'https://sandboxpgapi.eps.com.bd/v1/Auth/GetToken' 
            : 'https://pgapi.eps.com.bd/v1/Auth/GetToken');

        try {
            $response = Http::withHeaders([
                'x-hash' => $xHash,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout(15)->post($url, [
                'userName' => $username,
                'password' => $password,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                if (!empty($data['token'])) {
                    $this->token = $data['token'];
                    return $this->token;
                }
            }

            $this->log('error', 'EPS GetToken failed', ['response' => $response->body()]);
        } catch (\Throwable $e) {
            $this->log('error', 'EPS GetToken exception', ['error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * Initialize a payment (main method).
     *
     * @param array $data  See README for full list of supported keys.
     *                     Special keys for currency:
     *                     - 'amount' + 'currency' (e.g. 'USD')
     *                     - totalAmount will be auto-converted to BDT if enabled.
     */
    public function initializePayment(array $data): array
    {
        $token = $this->getToken();
        if (!$token) {
            return [
                'success' => false,
                'message' => 'Failed to get EPS authentication token. Check your credentials.',
            ];
        }

        // Handle amount + currency conversion (the new feature)
        $originalAmount = $data['amount'] ?? $data['total_amount'] ?? 0;
        $fromCurrency = strtoupper($data['currency'] ?? $data['from_currency'] ?? 'BDT');
        $totalAmount = $originalAmount;

        if ($fromCurrency !== 'BDT' && ($this->config['currency_conversion']['enabled'] ?? false)) {
            $totalAmount = $this->convertToBDT((float) $originalAmount, $fromCurrency);
            $this->log('info', 'Currency converted for EPS', [
                'from' => $fromCurrency,
                'original' => $originalAmount,
                'converted_bdt' => $totalAmount,
            ]);
        }

        $merchantTransactionId = $data['merchant_transaction_id'] 
            ?? 'TXN' . date('YmdHis') . substr(uniqid(), -8);

        $xHash = $this->generateHash($merchantTransactionId);

        $body = $this->buildPaymentBody($data, $totalAmount, $merchantTransactionId);

        $url = $this->config['init_url'] ?? ($this->config['is_sandbox']
            ? 'https://sandboxpgapi.eps.com.bd/v1/EPSEngine/InitializeEPS'
            : 'https://pgapi.eps.com.bd/v1/EPSEngine/InitializeEPS');

        try {
            $response = Http::withHeaders([
                'x-hash' => $xHash,
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout(30)->post($url, $body);

            $responseData = $response->json();

            $this->log('info', 'EPS Initialize Payment', [
                'merchant_txn_id' => $merchantTransactionId,
                'status' => $response->status(),
                'converted_amount' => $totalAmount,
            ]);

            if ($response->successful() && empty($responseData['ErrorMessage'])) {
                return [
                    'success' => true,
                    'redirect_url' => $responseData['RedirectURL'] ?? null,
                    'transaction_id' => $responseData['TransactionId'] ?? null,
                    'merchant_transaction_id' => $merchantTransactionId,
                    'converted_amount_bdt' => $totalAmount,
                    'original_amount' => $originalAmount,
                    'currency' => $fromCurrency,
                    'raw' => $responseData,
                ];
            }

            return [
                'success' => false,
                'message' => $responseData['ErrorMessage'] ?? 'EPS initialization failed',
                'error_code' => $responseData['ErrorCode'] ?? null,
                'merchant_transaction_id' => $merchantTransactionId,
                'raw' => $responseData,
            ];

        } catch (\Throwable $e) {
            $this->log('error', 'EPS Initialize exception', ['error' => $e->getMessage()]);
            return [
                'success' => false,
                'message' => 'Connection error: ' . $e->getMessage(),
                'merchant_transaction_id' => $merchantTransactionId,
            ];
        }
    }

    /**
     * Verify a transaction by merchantTransactionId.
     */
    public function verifyTransaction(string $merchantTransactionId): array
    {
        $token = $this->getToken();
        if (!$token) {
            return ['success' => false, 'message' => 'Token fetch failed'];
        }

        $xHash = $this->generateHash($merchantTransactionId);
        $url = ($this->config['verify_url'] ?? ($this->config['is_sandbox']
            ? 'https://sandboxpgapi.eps.com.bd/v1/EPSEngine/CheckMerchantTransactionStatus'
            : 'https://pgapi.eps.com.bd/v1/EPSEngine/CheckMerchantTransactionStatus'))
            . '?merchantTransactionId=' . urlencode($merchantTransactionId);

        try {
            $response = Http::withHeaders([
                'x-hash' => $xHash,
                'Authorization' => 'Bearer ' . $token,
                'Accept' => 'application/json',
            ])->timeout(15)->get($url);

            $data = $response->json();

            if ($response->successful()) {
                $status = strtolower($data['Status'] ?? 'unknown');
                $isSuccess = $status === 'success';

                return [
                    'success' => $isSuccess,
                    'status' => $status,
                    'merchant_transaction_id' => $data['MerchantTransactionId'] ?? $merchantTransactionId,
                    'eps_transaction_id' => $data['EPSTransactionId'] ?? $data['TransactionId'] ?? null,
                    'total_amount' => $data['TotalAmount'] ?? null,
                    'financial_entity' => $data['FinancialEntity'] ?? null,
                    'transaction_date' => $data['TransactionDate'] ?? null,
                    'raw' => $data,
                    'message' => $data['ErrorMessage'] ?? ($isSuccess ? 'Payment successful' : 'Payment not successful'),
                ];
            }

            return ['success' => false, 'message' => 'Verification HTTP error: ' . $response->status(), 'raw' => $response->body()];
        } catch (\Throwable $e) {
            $this->log('error', 'EPS Verify exception', ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Build the full request body for InitializeEPS (follows official guide).
     */
    protected function buildPaymentBody(array $data, float $totalAmount, string $merchantTransactionId): array
    {
        $body = [
            'merchantId' => $data['merchant_id'] ?? $this->config['merchant_id'],
            'storeId' => $data['store_id'] ?? $this->config['store_id'],
            'CustomerOrderId' => $data['customer_order_id'] ?? 'ORD-' . time(),
            'merchantTransactionId' => $merchantTransactionId,
            'transactionTypeId' => $data['transaction_type_id'] ?? 1, // 1 = Web
            'totalAmount' => (float) $totalAmount,
            'successUrl' => $data['success_url'],
            'failUrl' => $data['fail_url'],
            'cancelUrl' => $data['cancel_url'],
            'customerName' => $data['customer_name'],
            'customerEmail' => $data['customer_email'],
            'CustomerAddress' => $data['customer_address'],
            'CustomerAddress2' => $data['customer_address2'] ?? '',
            'CustomerCity' => $data['customer_city'],
            'CustomerState' => $data['customer_state'],
            'CustomerPostcode' => $data['customer_postcode'],
            'CustomerCountry' => $data['customer_country'] ?? 'BD',
            'CustomerPhone' => $data['customer_phone'],
            'productName' => $data['product_name'] ?? 'Product',
            'productProfile' => $data['product_profile'] ?? 'general',
            'productCategory' => $data['product_category'] ?? 'general',
            'ipAddress' => $data['ip_address'] ?? request()->ip(),
            'version' => '1',
            'financialEntityId' => $data['financial_entity_id'] ?? 0,
            'transitionStatusId' => 0,
            'ShippingMethod' => $data['shipping_method'] ?? 'NO',
            'NoOfItem' => (string) ($data['no_of_item'] ?? '1'),
        ];

        // ProductList (recommended by EPS)
        if (!empty($data['products']) && is_array($data['products'])) {
            $body['ProductList'] = $data['products'];
        } else {
            $body['ProductList'] = [[
                'ProductName' => $data['product_name'] ?? 'Product',
                'NoOfItem' => (string) ($data['no_of_item'] ?? '1'),
                'ProductProfile' => $data['product_profile'] ?? 'general',
                'ProductCategory' => $data['product_category'] ?? 'general',
                'ProductPrice' => (string) $totalAmount,
            ]];
        }

        // Optional shipment fields
        $optionalShipment = ['shipment_name', 'shipment_address', 'shipment_city', 'shipment_country'];
        foreach ($optionalShipment as $key) {
            if (!empty($data[$key])) {
                $camel = 'Shipment' . ucfirst(str_replace('shipment_', '', $key));
                $body[$camel] = $data[$key];
            }
        }

        return $body;
    }

    /**
     * Internal logger.
     */
    protected function log(string $level, string $message, array $context = []): void
    {
        $channel = $this->config['log_channel'] ?? 'daily';
        Log::channel($channel)->{$level}('[EPS Package] ' . $message, $context);
    }
}
