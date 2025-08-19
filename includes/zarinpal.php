<?php
/**
 * کلاس درگاه پرداخت زرین‌پال
 */

class ZarinpalGateway {
    private $merchantId;
    private $sandbox;
    private $apiUrl;
    private $paymentUrl;
    
    public function __construct() {
        global $walletPlugin;
        
        // دریافت تنظیمات درگاه از دیتابیس
        $config = $this->getGatewayConfig();
        
        $this->merchantId = $config['merchant_id'] ?? '';
        $this->sandbox = $config['sandbox'] ?? true;
        
        if ($this->sandbox) {
            $this->apiUrl = 'https://sandbox.zarinpal.com/pg/rest/WebGate/';
            $this->paymentUrl = 'https://sandbox.zarinpal.com/pg/StartPay/';
        } else {
            $this->apiUrl = 'https://api.zarinpal.com/pg/rest/WebGate/';
            $this->paymentUrl = 'https://www.zarinpal.com/pg/StartPay/';
        }
    }
    
    /**
     * دریافت تنظیمات درگاه زرین‌پال
     */
    private function getGatewayConfig() {
        try {
            global $pdo;
            $stmt = $pdo->prepare("SELECT config FROM payment_gateways WHERE name = 'zarinpal'");
            $stmt->execute();
            $config = $stmt->fetchColumn();
            
            return $config ? json_decode($config, true) : [];
        } catch (Exception $e) {
            error_log("Zarinpal Config Error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * ایجاد پرداخت
     */
    public function createPayment($amount, $callbackUrl, $description = '') {
        if (empty($this->merchantId)) {
            return [
                'success' => false,
                'message' => 'درگاه زرین‌پال پیکربندی نشده است'
            ];
        }
        
        $data = [
            'MerchantID' => $this->merchantId,
            'Amount' => $amount,
            'CallbackURL' => $callbackUrl,
            'Description' => $description ?: 'شارژ کیف پول'
        ];
        
        $result = $this->makeRequest('PaymentRequest.json', $data);
        
        if ($result && $result['Status'] == 100) {
            return [
                'success' => true,
                'authority' => $result['Authority'],
                'payment_url' => $this->paymentUrl . $result['Authority']
            ];
        } else {
            return [
                'success' => false,
                'message' => $this->getErrorMessage($result['Status'] ?? -1)
            ];
        }
    }
    
    /**
     * تایید پرداخت
     */
    public function verifyPayment($authority, $amount) {
        if (empty($this->merchantId)) {
            return [
                'success' => false,
                'message' => 'درگاه زرین‌پال پیکربندی نشده است'
            ];
        }
        
        $data = [
            'MerchantID' => $this->merchantId,
            'Authority' => $authority,
            'Amount' => $amount
        ];
        
        $result = $this->makeRequest('PaymentVerification.json', $data);
        
        if ($result && $result['Status'] == 100) {
            return [
                'success' => true,
                'ref_id' => $result['RefID'],
                'message' => 'پرداخت با موفقیت تایید شد'
            ];
        } else {
            return [
                'success' => false,
                'message' => $this->getErrorMessage($result['Status'] ?? -1)
            ];
        }
    }
    
    /**
     * ارسال درخواست به API زرین‌پال
     */
    private function makeRequest($endpoint, $data) {
        $url = $this->apiUrl . $endpoint;
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Content-Length: ' . strlen(json_encode($data))
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        
        if (curl_errno($ch)) {
            error_log("Zarinpal cURL Error: " . curl_error($ch));
            curl_close($ch);
            return false;
        }
        
        curl_close($ch);
        
        if ($httpCode !== 200) {
            error_log("Zarinpal HTTP Error: " . $httpCode);
            return false;
        }
        
        $result = json_decode($response, true);
        
        if (!$result) {
            error_log("Zarinpal JSON Decode Error: " . $response);
            return false;
        }
        
        return $result;
    }
    
    /**
     * ترجمه کدهای خطای زرین‌پال
     */
    private function getErrorMessage($status) {
        $errors = [
            -1 => 'اطلاعات ارسال شده ناقص است',
            -2 => 'IP یا مرچنت کد پذیرنده صحیح نیست',
            -3 => 'با توجه به محدودیت‌های شاپرک امکان پرداخت با رقم درخواست شده میسر نمی‌باشد',
            -4 => 'سطح تایید پذیرنده پایین‌تر از سطح نقره‌ای است',
            -11 => 'درخواست مورد نظر یافت نشد',
            -12 => 'امکان ویرایش درخواست میسر نمی‌باشد',
            -21 => 'هیچ نوع عملیات مالی برای این تراکنش یافت نشد',
            -22 => 'تراکنش ناموفق بوده است',
            -33 => 'رقم تراکنش با رقم پرداخت شده مطابقت ندارد',
            -34 => 'سقف تقسیم تراکنش از لحاظ تعداد یا رقم عبور نموده است',
            -40 => 'اجازه دسترسی به متد مربوطه وجود ندارد',
            -41 => 'اطلاعات ارسال شده مربوط به AdditionalData غیرمعتبر می‌باشد',
            -42 => 'مدت زمان معتبر طول عمر شناسه پرداخت باید بین 30 دقیقه تا 45 روز می‌باشد',
            -54 => 'درخواست مورد نظر آرشیو شده است',
            100 => 'عملیات با موفقیت انجام گردیده است',
            101 => 'عملیات پرداخت موفق بوده و قبلا PaymentVerification تراکنش انجام شده است'
        ];
        
        return $errors[$status] ?? 'خطای نامشخص در درگاه پرداخت';
    }
}