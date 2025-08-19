<?php
/**
 * کلاس درگاه پرداخت NOWPayments
 */

class NOWPaymentsGateway {
    private $apiKey;
    private $sandbox;
    private $apiUrl;
    
    public function __construct() {
        // دریافت تنظیمات درگاه از دیتابیس
        $config = $this->getGatewayConfig();
        
        $this->apiKey = $config['api_key'] ?? '';
        $this->sandbox = $config['sandbox'] ?? true;
        
        if ($this->sandbox) {
            $this->apiUrl = 'https://api-sandbox.nowpayments.io/v1/';
        } else {
            $this->apiUrl = 'https://api.nowpayments.io/v1/';
        }
    }
    
    /**
     * دریافت تنظیمات درگاه NOWPayments
     */
    private function getGatewayConfig() {
        try {
            global $db;
            $stmt = $db->prepare("SELECT config FROM payment_gateways WHERE name = 'nowpayments'");
            $stmt->execute();
            $config = $stmt->fetchColumn();
            
            return $config ? json_decode($config, true) : [];
        } catch (Exception $e) {
            error_log("NOWPayments Config Error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * دریافت لیست ارزهای پشتیبانی شده
     */
    public function getSupportedCurrencies() {
        if (empty($this->apiKey)) {
            return [];
        }
        
        $result = $this->makeRequest('currencies');
        
        if ($result && isset($result['currencies'])) {
            return $result['currencies'];
        }
        
        return [];
    }
    
    /**
     * دریافت نرخ تبدیل
     */
    public function getEstimate($amount, $fromCurrency = 'usd', $toCurrency = 'btc') {
        if (empty($this->apiKey)) {
            return false;
        }
        
        $params = [
            'amount' => $amount,
            'currency_from' => strtolower($fromCurrency),
            'currency_to' => strtolower($toCurrency)
        ];
        
        return $this->makeRequest('estimate?' . http_build_query($params));
    }
    
    /**
     * ایجاد پرداخت
     */
    public function createPayment($amount, $currency = 'usdt', $orderId = null, $description = '') {
        if (empty($this->apiKey)) {
            return [
                'success' => false,
                'message' => 'درگاه NOWPayments پیکربندی نشده است'
            ];
        }
        
        $data = [
            'price_amount' => floatval($amount),
            'price_currency' => 'usd', // مبلغ پایه (دلار)
            'pay_currency' => strtolower($currency),
            'order_id' => $orderId ?: 'wallet_' . time(),
            'order_description' => $description ?: 'شارژ کیف پول',
            'ipn_callback_url' => $this->getCallbackUrl(),
            'success_url' => $this->getSuccessUrl(),
            'cancel_url' => $this->getCancelUrl()
        ];
        
        $result = $this->makeRequest('payment', $data, 'POST');
        
        if ($result && isset($result['payment_id'])) {
            return [
                'success' => true,
                'payment_id' => $result['payment_id'],
                'payment_url' => $result['invoice_url'] ?? null,
                'pay_address' => $result['pay_address'] ?? null,
                'pay_amount' => $result['pay_amount'] ?? null,
                'pay_currency' => $result['pay_currency'] ?? null,
                'qr_code' => $this->generateQRCode($result['pay_address'], $result['pay_amount'], $result['pay_currency'])
            ];
        } else {
            return [
                'success' => false,
                'message' => $result['message'] ?? 'خطا در ایجاد پرداخت'
            ];
        }
    }
    
    /**
     * بررسی وضعیت پرداخت
     */
    public function getPaymentStatus($paymentId) {
        if (empty($this->apiKey)) {
            return false;
        }
        
        return $this->makeRequest("payment/{$paymentId}");
    }
    
    /**
     * تایید پرداخت
     */
    public function verifyPayment($paymentId) {
        $status = $this->getPaymentStatus($paymentId);
        
        if (!$status) {
            return [
                'success' => false,
                'message' => 'خطا در دریافت وضعیت پرداخت'
            ];
        }
        
        $paymentStatus = strtolower($status['payment_status'] ?? '');
        
        switch ($paymentStatus) {
            case 'finished':
            case 'confirmed':
                return [
                    'success' => true,
                    'message' => 'پرداخت با موفقیت تایید شد',
                    'tx_hash' => $status['outcome_hash'] ?? null,
                    'amount' => $status['pay_amount'] ?? null,
                    'currency' => $status['pay_currency'] ?? null
                ];
                
            case 'partially_paid':
                return [
                    'success' => false,
                    'message' => 'پرداخت ناقص - مبلغ کامل پرداخت نشده'
                ];
                
            case 'failed':
            case 'expired':
                return [
                    'success' => false,
                    'message' => 'پرداخت ناموفق یا منقضی شده'
                ];
                
            case 'waiting':
            case 'confirming':
            case 'sending':
                return [
                    'success' => false,
                    'message' => 'پرداخت در حال پردازش'
                ];
                
            default:
                return [
                    'success' => false,
                    'message' => 'وضعیت نامشخص: ' . $paymentStatus
                ];
        }
    }
    
    /**
     * تولید QR Code برای آدرس پرداخت
     */
    private function generateQRCode($address, $amount, $currency) {
        if (!$address) return null;
        
        // ساخت URL برای QR code
        $qrData = '';
        
        switch (strtolower($currency)) {
            case 'btc':
            case 'bitcoin':
                $qrData = "bitcoin:{$address}?amount={$amount}";
                break;
            case 'eth':
            case 'ethereum':
                $qrData = "ethereum:{$address}?value={$amount}";
                break;
            default:
                $qrData = $address;
        }
        
        // استفاده از سرویس QR code رایگان
        return "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($qrData);
    }
    
    /**
     * ارسال درخواست به API
     */
    private function makeRequest($endpoint, $data = null, $method = 'GET') {
        $url = $this->apiUrl . $endpoint;
        
        $headers = [
            'x-api-key: ' . $this->apiKey,
            'Content-Type: application/json'
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        
        if ($method === 'POST' && $data) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        
        if ($curlError) {
            error_log("NOWPayments cURL Error: " . $curlError);
            curl_close($ch);
            return false;
        }
        
        curl_close($ch);
        
        if ($httpCode !== 200) {
            error_log("NOWPayments HTTP Error: " . $httpCode . " - " . $response);
            return false;
        }
        
        $result = json_decode($response, true);
        
        if (!$result) {
            error_log("NOWPayments JSON Decode Error: " . $response);
            return false;
        }
        
        return $result;
    }
    
    /**
     * URL های callback
     */
    private function getCallbackUrl() {
        return BASE_URL . '/api/plugins/wallet/nowpayments-callback';
    }
    
    private function getSuccessUrl() {
        return BASE_URL . '/wallet/payment-success';
    }
    
    private function getCancelUrl() {
        return BASE_URL . '/wallet/payment-cancel';
    }
    
    /**
     * تست اتصال
     */
    public function testConnection() {
        if (empty($this->apiKey)) {
            return [
                'success' => false,
                'message' => 'API Key تنظیم نشده است'
            ];
        }
        
        // دریافت وضعیت API
        $result = $this->makeRequest('status');
        
        if ($result && isset($result['message']) && $result['message'] === 'OK') {
            return [
                'success' => true,
                'message' => 'اتصال با موفقیت برقرار شد',
                'mode' => $this->sandbox ? 'تست (Sandbox)' : 'واقعی (Production)'
            ];
        } else {
            return [
                'success' => false,
                'message' => 'خطا در اتصال به NOWPayments'
            ];
        }
    }
}