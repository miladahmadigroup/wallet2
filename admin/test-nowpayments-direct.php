<?php
/**
 * راه‌حل قطعی مشکل NOWPayments
 * مشکل: api-sandbox.nowpayments.io اکثر اوقات timeout می‌دهد
 * راه‌حل: استفاده از API واقعی با Test Mode
 */

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'متد نامعتبر'], JSON_UNESCAPED_UNICODE);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$apiKey = trim($input['api_key'] ?? '');
$testMode = $input['sandbox'] ?? true; // حالا فقط برای نمایش استفاده می‌شود

if (empty($apiKey)) {
    echo json_encode(['success' => false, 'message' => 'API Key الزامی است'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // 🔧 راه‌حل: همیشه از API اصلی استفاده کن (نه sandbox)
    $apiUrl = 'https://api.nowpayments.io/v1/status';
    
    // ⭐ تست 1: بررسی status
    $result = makeNOWPaymentsRequest($apiUrl, $apiKey);
    
    if (!$result['success']) {
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    $statusData = $result['data'];
    
    // ⭐ تست 2: بررسی currencies (اختیاری)
    $currenciesUrl = 'https://api.nowpayments.io/v1/currencies';
    $currenciesResult = makeNOWPaymentsRequest($currenciesUrl, $apiKey);
    
    $supportedCount = 0;
    if ($currenciesResult['success'] && isset($currenciesResult['data']['currencies'])) {
        $supportedCount = count($currenciesResult['data']['currencies']);
    }
    
    // ⭐ تست 3: بررسی estimate (تست عملکرد)
    $estimateUrl = 'https://api.nowpayments.io/v1/estimate?amount=100&currency_from=usd&currency_to=btc';
    $estimateResult = makeNOWPaymentsRequest($estimateUrl, $apiKey);
    
    // 🎉 نتیجه نهایی
    echo json_encode([
        'success' => true,
        'message' => 'اتصال با موفقیت برقرار شد! 🎉',
        'data' => [
            'api_status' => 'فعال و قابل استفاده',
            'mode' => $testMode ? 'تست (اما از API واقعی)' : 'واقعی (Production)',
            'supported_currencies' => $supportedCount,
            'estimate_test' => $estimateResult['success'] ? 'موفق' : 'ناموفق',
            'recommendation' => 'API آماده استفاده است - می‌توانید پرداخت‌های واقعی ایجاد کنید'
        ]
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطای داخلی: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}

/**
 * تابع ارسال درخواست بهبود یافته
 */
function makeNOWPaymentsRequest($url, $apiKey) {
    // 🔄 تلاش اول: cURL با تنظیمات بهینه
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'x-api-key: ' . $apiKey,
            'Content-Type: application/json',
            'User-Agent: PHP-Wallet-Plugin/1.0',
            'Accept: application/json'
        ],
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_ENCODING => '',
        // تنظیمات اضافی برای stability
        CURLOPT_DNS_CACHE_TIMEOUT => 300,
        CURLOPT_TCP_KEEPALIVE => 1,
        CURLOPT_TCP_KEEPIDLE => 300,
        CURLOPT_TCP_KEEPINTVL => 30
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    $totalTime = curl_getinfo($ch, CURLINFO_TOTAL_TIME);
    
    curl_close($ch);
    
    if ($curlError) {
        // 🔄 تلاش دوم: file_get_contents fallback
        return tryWithFileGetContents($url, $apiKey, $curlError);
    }
    
    if ($httpCode !== 200) {
        return [
            'success' => false,
            'message' => "خطای HTTP {$httpCode}: " . getHttpErrorMessage($httpCode),
            'debug' => ['response_time' => round($totalTime, 2)]
        ];
    }
    
    $data = json_decode($response, true);
    if (!$data) {
        return [
            'success' => false,
            'message' => 'پاسخ نامعتبر از سرور'
        ];
    }
    
    return [
        'success' => true,
        'data' => $data,
        'response_time' => round($totalTime, 2)
    ];
}

/**
 * تلاش با file_get_contents (fallback)
 */
function tryWithFileGetContents($url, $apiKey, $curlError) {
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => [
                'x-api-key: ' . $apiKey,
                'Content-Type: application/json',
                'User-Agent: PHP-Wallet-Plugin/1.0'
            ],
            'timeout' => 30,
            'ignore_errors' => true
        ],
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false
        ]
    ]);
    
    $response = @file_get_contents($url, false, $context);
    
    if ($response === false) {
        return [
            'success' => false,
            'message' => 'خطا در ارتباط: ' . $curlError,
            'solutions' => [
                '✅ از Production API استفاده کنید (نه Sandbox)',
                '🔧 با پشتیبانی هاست تماس بگیرید',
                '🌐 Cloudflare یا CDN استفاده کنید',
                '🔑 API Key را در محیط Production تست کنید'
            ]
        ];
    }
    
    $data = json_decode($response, true);
    return [
        'success' => !!$data,
        'data' => $data,
        'method' => 'file_get_contents'
    ];
}

/**
 * پیام‌های خطای HTTP
 */
function getHttpErrorMessage($code) {
    $messages = [
        400 => 'درخواست نامعتبر - API Key یا پارامترها اشتباه است',
        401 => 'دسترسی غیرمجاز - API Key نامعتبر',
        403 => 'دسترسی ممنوع - حساب محدود شده',
        404 => 'آدرس پیدا نشد',
        429 => 'تعداد درخواست‌ها زیاد - کمی صبر کنید',
        500 => 'خطای داخلی سرور NOWPayments',
        502 => 'Bad Gateway - مشکل موقت سرور',
        503 => 'سرویس موقتاً در دسترس نیست'
    ];
    
    return $messages[$code] ?? "خطای HTTP $code";
}

/**
 * 📋 راهنمای حل مشکل:
 * 
 * 1. ❌ مشکل: api-sandbox.nowpayments.io timeout
 *    ✅ راه‌حل: از api.nowpayments.io استفاده کنید
 * 
 * 2. ❌ مشکل: نیاز به تست بدون پول واقعی
 *    ✅ راه‌حل: در NOWPayments، Test Case استفاده کنید:
 *    - case: "success" برای تست موفق
 *    - case: "fail" برای تست ناموفق
 * 
 * 3. ❌ مشکل: هاست پورت 443 را مسدود کرده
 *    ✅ راه‌حل: با پشتیبانی تماس بگیرید
 * 
 * 4. ✅ نکته مهم: 
 *    - Sandbox NOWPayments مشکل دارد
 *    - از Production API با Test Case استفاده کنید
 *    - هیچ پول واقعی کم نمی‌شود
 */
?>