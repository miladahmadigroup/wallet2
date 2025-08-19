<?php
header('Content-Type: application/json; charset=utf-8');

// فقط POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'متد نامعتبر'], JSON_UNESCAPED_UNICODE);
    exit;
}

// دریافت داده‌ها
$input = json_decode(file_get_contents('php://input'), true);
$merchantId = trim($input['merchant_id'] ?? '');
$sandbox = $input['sandbox'] ?? true;

if (empty($merchantId)) {
    echo json_encode(['success' => false, 'message' => 'Merchant ID الزامی است'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // API جدید زرین‌پال
    if ($sandbox) {
        $apiUrl = 'https://sandbox.zarinpal.com/pg/v4/payment/request.json';
    } else {
        $apiUrl = 'https://api.zarinpal.com/pg/v4/payment/request.json';
    }
    
    // داده‌های تست با فرمت جدید
    $testData = [
        'merchant_id' => $merchantId,
        'amount' => 1000,
        'callback_url' => 'https://example.com/callback',
        'description' => 'تست اتصال افزونه کیف پول'
    ];
    
    // ارسال درخواست
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $apiUrl);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($testData));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Content-Length: ' . strlen(json_encode($testData))
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    
    if ($curlError) {
        curl_close($ch);
        echo json_encode([
            'success' => false,
            'message' => 'خطا در ارتباط: ' . $curlError
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    curl_close($ch);
    
    if ($httpCode !== 200) {
        echo json_encode([
            'success' => false,
            'message' => 'خطای HTTP: ' . $httpCode
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    $result = json_decode($response, true);
    
    if (!$result) {
        echo json_encode([
            'success' => false,
            'message' => 'پاسخ نامعتبر از زرین‌پال'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // بررسی نتیجه - API جدید
    if (isset($result['data']) && isset($result['data']['code']) && $result['data']['code'] == 100) {
        echo json_encode([
            'success' => true,
            'message' => 'اتصال با موفقیت برقرار شد! Merchant ID معتبر است.',
            'data' => [
                'authority' => $result['data']['authority'] ?? null,
                'mode' => $sandbox ? 'تست (Sandbox)' : 'واقعی (Production)'
            ]
        ], JSON_UNESCAPED_UNICODE);
    } elseif (isset($result['errors'])) {
        // خطاهای API جدید
        $errorMessage = 'خطا در زرین‌پال: ';
        if (is_array($result['errors']) && !empty($result['errors'])) {
            $errorMessage .= $result['errors'][0]['message'] ?? 'خطای نامشخص';
        } else {
            $errorMessage .= 'خطای نامشخص';
        }
        
        echo json_encode([
            'success' => false,
            'message' => $errorMessage
        ], JSON_UNESCAPED_UNICODE);
    } else {
        // فرمت قدیمی
        $status = $result['Status'] ?? -1;
        
        switch ($status) {
            case 100:
                echo json_encode([
                    'success' => true,
                    'message' => 'اتصال با موفقیت برقرار شد! Merchant ID معتبر است.',
                    'data' => [
                        'status' => $status,
                        'authority' => $result['Authority'] ?? null,
                        'mode' => $sandbox ? 'تست (Sandbox)' : 'واقعی (Production)'
                    ]
                ], JSON_UNESCAPED_UNICODE);
                break;
                
            case -1:
                echo json_encode([
                    'success' => false,
                    'message' => 'اطلاعات ارسال شده ناقص است'
                ], JSON_UNESCAPED_UNICODE);
                break;
                
            case -2:
                echo json_encode([
                    'success' => false,
                    'message' => 'IP یا Merchant ID پذیرنده صحیح نیست'
                ], JSON_UNESCAPED_UNICODE);
                break;
                
            case -3:
                echo json_encode([
                    'success' => false,
                    'message' => 'با توجه به محدودیت‌های شاپرک امکان پرداخت با رقم درخواست شده میسر نمی‌باشد'
                ], JSON_UNESCAPED_UNICODE);
                break;
                
            case -4:
                echo json_encode([
                    'success' => false,
                    'message' => 'سطح تایید پذیرنده پایین‌تر از سطح نقره‌ای است'
                ], JSON_UNESCAPED_UNICODE);
                break;
                
            case -40:
                echo json_encode([
                    'success' => false,
                    'message' => 'اجازه دسترسی به متد مربوطه وجود ندارد'
                ], JSON_UNESCAPED_UNICODE);
                break;
                
            default:
                echo json_encode([
                    'success' => false,
                    'message' => 'خطای ناشناخته - کد: ' . $status . ' - پاسخ کامل: ' . json_encode($result)
                ], JSON_UNESCAPED_UNICODE);
        }
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطای داخلی: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>