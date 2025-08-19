<?php
/**
 * API های افزونه کیف پول - نسخه کامل و تصحیح شده
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/main.php';
require_once __DIR__ . '/includes/zarinpal.php';

// شروع session در صورت نیاز
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بارگذاری کلاس‌ها
spl_autoload_register(function ($className) {
    $file = __DIR__ . '/../../core/' . $className . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// تعریف اتصال دیتابیس
global $pdo;
if (!isset($pdo)) {
    try {
        $pdo = Database::getInstance()->getConnection();
    } catch (Exception $e) {
        error_log("Database connection error: " . $e->getMessage());
        jsonResponse([
            'success' => false,
            'message' => 'خطا در اتصال به دیتابیس'
        ], 500);
        exit;
    }
}

/**
 * دریافت شناسه کاربر فعلی از JWT Token
 */
function getCurrentUserId() {
    // بررسی Authorization header
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    
    if (strpos($authHeader, 'Bearer ') !== 0) {
        return null;
    }
    
    $token = substr($authHeader, 7);
    
    try {
        $auth = new Auth();
        $payload = $auth->validateJWT($token);
        
        if ($payload && isset($payload['user_id'])) {
            return $payload['user_id'];
        }
        
        return null;
    } catch (Exception $e) {
        error_log("getCurrentUserId Error: " . $e->getMessage());
        return null;
    }
}

/**
 * بررسی اینکه کاربر احراز هویت شده است
 */
function isUserAuthenticated() {
    return getCurrentUserId() !== null;
}

/**
 * دریافت اطلاعات کامل کاربر فعلی
 */
function getCurrentUser() {
    $userId = getCurrentUserId();
    
    if (!$userId) {
        return null;
    }
    
    try {
        global $pdo;
        $stmt = $pdo->prepare("SELECT id, name, email, mobile, role FROM um_users WHERE id = ? AND status = 'active'");
        $stmt->execute([$userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("getCurrentUser Error: " . $e->getMessage());
        return null;
    }
}

/**
 * دریافت موجودی کاربر
 */
function handleGetBalance() {
    global $walletPlugin;
    
    // بررسی احراز هویت
    $userId = getCurrentUserId();
    
    if (!$userId) {
        jsonResponse([
            'success' => false,
            'message' => 'کاربر احراز هویت نشده است'
        ], 401);
        return;
    }
    
    try {
        $balance = $walletPlugin->getUserBalance($userId);
        $currencySymbol = $walletPlugin->getSetting('currency_symbol', 'تومان');
        
        jsonResponse([
            'success' => true,
            'data' => [
                'balance' => $balance,
                'formatted_balance' => number_format($balance) . ' ' . $currencySymbol,
                'currency_symbol' => $currencySymbol,
                'user_id' => $userId
            ]
        ]);
    } catch (Exception $e) {
        error_log("Get Balance Error: " . $e->getMessage());
        jsonResponse([
            'success' => false,
            'message' => 'خطا در دریافت موجودی'
        ], 500);
    }
}

/**
 * دریافت تاریخچه تراکنش‌های کاربر
 */
function handleGetTransactions() {
    global $walletPlugin;
    
    $userId = getCurrentUserId();
    
    if (!$userId) {
        jsonResponse([
            'success' => false,
            'message' => 'کاربر احراز هویت نشده است'
        ], 401);
        return;
    }
    
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $limit = intval($input['limit'] ?? 20);
    $offset = intval($input['offset'] ?? 0);
    
    // محدود کردن limit برای امنیت
    $limit = min(max($limit, 1), 100);
    
    try {
        $transactions = $walletPlugin->getUserTransactions($userId, $limit, $offset);
        $currencySymbol = $walletPlugin->getSetting('currency_symbol', 'تومان');
        
        // فرمت کردن تراکنش‌ها
        $formattedTransactions = array_map(function($transaction) use ($currencySymbol) {
            return [
                'id' => $transaction['id'],
                'type' => $transaction['type'],
                'amount' => $transaction['amount'],
                'formatted_amount' => number_format($transaction['amount']) . ' ' . $currencySymbol,
                'balance_before' => $transaction['balance_before'],
                'balance_after' => $transaction['balance_after'],
                'description' => $transaction['description'],
                'status' => $transaction['status'],
                'status_label' => getStatusLabel($transaction['status']),
                'gateway' => $transaction['gateway'],
                'created_at' => $transaction['created_at'],
                'formatted_date' => date('Y/m/d H:i', strtotime($transaction['created_at']))
            ];
        }, $transactions);
        
        jsonResponse([
            'success' => true,
            'data' => $formattedTransactions,
            'pagination' => [
                'limit' => $limit,
                'offset' => $offset,
                'has_more' => count($transactions) === $limit
            ]
        ]);
        
    } catch (Exception $e) {
        error_log("Get Transactions Error: " . $e->getMessage());
        jsonResponse([
            'success' => false,
            'message' => 'خطا در دریافت تراکنش‌ها'
        ], 500);
    }
}

/**
 * ایجاد پرداخت جدید برای شارژ کیف پول
 */
function handleCreatePayment() {
    global $walletPlugin, $pdo;
    
    $userId = getCurrentUserId();
    
    if (!$userId) {
        jsonResponse([
            'success' => false,
            'message' => 'کاربر احراز هویت نشده است'
        ], 401);
        return;
    }
    
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $amount = floatval($input['amount'] ?? 0);
    $gateway = $input['gateway'] ?? 'zarinpal';
    $callback = $input['callback'] ?? '';
    
    // اعتبارسنجی مبلغ
    $minAmount = floatval($walletPlugin->getSetting('min_charge_amount', 10000));
    $maxAmount = floatval($walletPlugin->getSetting('max_charge_amount', 10000000));
    
    if ($amount < $minAmount || $amount > $maxAmount) {
        jsonResponse([
            'success' => false,
            'message' => "مبلغ باید بین " . number_format($minAmount) . " تا " . number_format($maxAmount) . " تومان باشد"
        ], 400);
        return;
    }
    
    // بررسی درگاه فعال
    $activeGateways = $walletPlugin->getActiveGateways();
    $gatewayExists = false;
    foreach ($activeGateways as $gw) {
        if ($gw['name'] === $gateway) {
            $gatewayExists = true;
            break;
        }
    }
    
    if (!$gatewayExists) {
        jsonResponse([
            'success' => false,
            'message' => 'درگاه پرداخت انتخابی فعال نیست'
        ], 400);
        return;
    }
    
    try {
        $currentBalance = $walletPlugin->getUserBalance($userId);
        
        // ایجاد تراکنش در دیتابیس
        $stmt = $pdo->prepare("
            INSERT INTO transactions (user_id, type, amount, balance_before, balance_after, description, gateway, status) 
            VALUES (?, 'charge', ?, ?, ?, ?, ?, 'pending')
        ");
        $stmt->execute([$userId, $amount, $currentBalance, $currentBalance, 'شارژ کیف پول', $gateway]);
        $transactionId = $pdo->lastInsertId();
        
        // ارسال به درگاه پرداخت
        if ($gateway === 'zarinpal') {
            $zarinpal = new ZarinpalGateway();
            $result = $zarinpal->createPayment($amount, $callback, $transactionId);
            
            if ($result['success']) {
                // بروزرسانی شناسه تراکنش درگاه
                $stmt = $pdo->prepare("UPDATE transactions SET gateway_transaction_id = ? WHERE id = ?");
                $stmt->execute([$result['authority'], $transactionId]);
                
                jsonResponse([
                    'success' => true,
                    'data' => [
                        'transaction_id' => $transactionId,
                        'payment_url' => $result['payment_url'],
                        'authority' => $result['authority']
                    ]
                ]);
            } else {
                // بروزرسانی وضعیت تراکنش به failed
                $stmt = $pdo->prepare("UPDATE transactions SET status = 'failed' WHERE id = ?");
                $stmt->execute([$transactionId]);
                
                jsonResponse([
                    'success' => false,
                    'message' => $result['message']
                ], 400);
            }
        } else {
            jsonResponse([
                'success' => false,
                'message' => 'درگاه پرداخت پشتیبانی نمی‌شود'
            ], 400);
        }
        
    } catch (Exception $e) {
        error_log("Payment Creation Error: " . $e->getMessage());
        jsonResponse([
            'success' => false,
            'message' => 'خطا در ایجاد پرداخت'
        ], 500);
    }
}

/**
 * تایید پرداخت پس از بازگشت از درگاه
 */
function handleVerifyPayment() {
    global $walletPlugin, $pdo;
    
    $authority = $_POST['Authority'] ?? $_GET['Authority'] ?? '';
    $status = $_POST['Status'] ?? $_GET['Status'] ?? '';
    
    if (empty($authority)) {
        jsonResponse([
            'success' => false,
            'message' => 'شناسه پرداخت یافت نشد'
        ], 400);
        return;
    }
    
    try {
        // یافتن تراکنش
        $stmt = $pdo->prepare("SELECT * FROM transactions WHERE gateway_transaction_id = ? AND status = 'pending'");
        $stmt->execute([$authority]);
        $transaction = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$transaction) {
            jsonResponse([
                'success' => false,
                'message' => 'تراکنش یافت نشد'
            ], 404);
            return;
        }
        
        if ($status === 'OK') {
            // تایید پرداخت با درگاه
            $zarinpal = new ZarinpalGateway();
            $verifyResult = $zarinpal->verifyPayment($authority, $transaction['amount']);
            
            if ($verifyResult['success']) {
                // تراکنش موفق - اضافه کردن به کیف پول
                $walletPlugin->addToWallet(
                    $transaction['user_id'],
                    $transaction['amount'],
                    'شارژ کیف پول - کد پیگیری: ' . $verifyResult['ref_id'],
                    'zarinpal',
                    $authority
                );
                
                // بروزرسانی وضعیت تراکنش
                $stmt = $pdo->prepare("UPDATE transactions SET status = 'completed' WHERE id = ?");
                $stmt->execute([$transaction['id']]);
                
                // اجرای hook
                if (function_exists('do_action')) {
                    do_action('payment_verified', $transaction['user_id'], $transaction['amount'], $verifyResult['ref_id']);
                }
                
                jsonResponse([
                    'success' => true,
                    'message' => 'پرداخت با موفقیت انجام شد',
                    'data' => [
                        'ref_id' => $verifyResult['ref_id'],
                        'amount' => $transaction['amount']
                    ]
                ]);
            } else {
                // تراکنش ناموفق
                $stmt = $pdo->prepare("UPDATE transactions SET status = 'failed' WHERE id = ?");
                $stmt->execute([$transaction['id']]);
                
                jsonResponse([
                    'success' => false,
                    'message' => $verifyResult['message']
                ], 400);
            }
        } else {
            // کاربر پرداخت را لغو کرده
            $stmt = $pdo->prepare("UPDATE transactions SET status = 'cancelled' WHERE id = ?");
            $stmt->execute([$transaction['id']]);
            
            jsonResponse([
                'success' => false,
                'message' => 'پرداخت توسط کاربر لغو شد'
            ], 400);
        }
        
    } catch (Exception $e) {
        error_log("Payment Verification Error: " . $e->getMessage());
        jsonResponse([
            'success' => false,
            'message' => 'خطا در تایید پرداخت'
        ], 500);
    }
}

/**
 * شارژ مستقیم کیف پول (فقط برای ادمین‌ها)
 */
function handleChargeWallet() {
    global $walletPlugin;
    
    $userId = getCurrentUserId();
    
    if (!$userId) {
        jsonResponse([
            'success' => false,
            'message' => 'کاربر احراز هویت نشده است'
        ], 401);
        return;
    }
    
    // بررسی دسترسی ادمین
    $currentUser = getCurrentUser();
    if (!$currentUser || $currentUser['role'] !== 'admin') {
        jsonResponse([
            'success' => false,
            'message' => 'فقط ادمین‌ها می‌توانند مستقیماً کیف پول را شارژ کنند'
        ], 403);
        return;
    }
    
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $targetUserId = intval($input['target_user_id'] ?? $userId);
    $amount = floatval($input['amount'] ?? 0);
    $description = $input['description'] ?? 'شارژ مستقیم توسط ادمین';
    
    if ($amount <= 0) {
        jsonResponse([
            'success' => false,
            'message' => 'مبلغ باید بیشتر از صفر باشد'
        ], 400);
        return;
    }
    
    try {
        $result = $walletPlugin->addToWallet($targetUserId, $amount, $description);
        
        if ($result) {
            $newBalance = $walletPlugin->getUserBalance($targetUserId);
            
            jsonResponse([
                'success' => true,
                'message' => 'کیف پول با موفقیت شارژ شد',
                'data' => [
                    'new_balance' => $newBalance,
                    'amount' => $amount
                ]
            ]);
        } else {
            jsonResponse([
                'success' => false,
                'message' => 'خطا در شارژ کیف پول'
            ], 500);
        }
        
    } catch (Exception $e) {
        error_log("Charge Wallet Error: " . $e->getMessage());
        jsonResponse([
            'success' => false,
            'message' => 'خطا در شارژ کیف پول'
        ], 500);
    }
}

/**
 * تست اتصال درگاه زرین‌پال
 */
function handleTestZarinpal() {
    try {
        $zarinpal = new ZarinpalGateway();
        $testResult = $zarinpal->createPayment(1000, 'test', 0); // مبلغ تست
        
        jsonResponse([
            'success' => true,
            'message' => 'درگاه زرین‌پال کار می‌کند',
            'data' => $testResult
        ]);
    } catch (Exception $e) {
        jsonResponse([
            'success' => false,
            'message' => 'خطا در تست زرین‌پال: ' . $e->getMessage()
        ], 500);
    }
}

/**
 * دریافت حداقل و حداکثر مبلغ شارژ
 */
function handleGetChargeLimits() {
    global $walletPlugin;
    
    try {
        $minAmount = floatval($walletPlugin->getSetting('min_charge_amount', 10000));
        $maxAmount = floatval($walletPlugin->getSetting('max_charge_amount', 10000000));
        $currencySymbol = $walletPlugin->getSetting('currency_symbol', 'تومان');
        
        jsonResponse([
            'success' => true,
            'data' => [
                'min_amount' => $minAmount,
                'max_amount' => $maxAmount,
                'currency_symbol' => $currencySymbol,
                'formatted_min' => number_format($minAmount) . ' ' . $currencySymbol,
                'formatted_max' => number_format($maxAmount) . ' ' . $currencySymbol
            ]
        ]);
    } catch (Exception $e) {
        error_log("Get Charge Limits Error: " . $e->getMessage());
        jsonResponse([
            'success' => false,
            'message' => 'خطا در دریافت محدودیت‌های شارژ'
        ], 500);
    }
}

/**
 * دریافت لیست درگاه‌های پرداخت
 */
function handleGetGateways() {
    global $pdo;
    
    try {
        // دریافت همه درگاه‌ها
        $stmt = $pdo->query("SELECT name, title, is_active, config FROM payment_gateways ORDER BY name");
        $gateways = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $result = [];
        foreach ($gateways as $gateway) {
            $config = json_decode($gateway['config'], true) ?: [];
            
            $result[] = [
                'name' => $gateway['name'],
                'title' => $gateway['title'],
                'is_active' => (bool)$gateway['is_active'],
                'status' => $gateway['is_active'] ? 'active' : 'inactive',
                'config_status' => checkGatewayConfig($gateway['name'], $config)
            ];
        }
        
        jsonResponse([
            'success' => true,
            'data' => [
                'gateways' => $result,
                'active_count' => count(array_filter($result, function($g) { return $g['is_active']; })),
                'total_count' => count($result)
            ]
        ]);
        
    } catch (Exception $e) {
        error_log("Get Gateways Error: " . $e->getMessage());
        jsonResponse([
            'success' => false,
            'message' => 'خطا در دریافت درگاه‌های پرداخت'
        ], 500);
    }
}

/**
 * دریافت تنظیمات عمومی کیف پول
 */
function handleGetSettings() {
    global $walletPlugin, $pdo;
    
    try {
        $settings = [
            'min_charge_amount' => floatval($walletPlugin->getSetting('min_charge_amount', 10000)),
            'max_charge_amount' => floatval($walletPlugin->getSetting('max_charge_amount', 10000000)),
            'currency_symbol' => $walletPlugin->getSetting('currency_symbol', 'تومان'),
            'default_currency' => $walletPlugin->getSetting('default_currency', 'IRR')
        ];
        
        // آمار سریع
        $stats = [];
        
        try {
            // تعداد کل کیف پول‌ها
            $stmt = $pdo->query("SELECT COUNT(*) FROM wallets");
            $stats['total_wallets'] = $stmt->fetchColumn() ?: 0;
            
            // مجموع موجودی
            $stmt = $pdo->query("SELECT SUM(balance) FROM wallets");
            $stats['total_balance'] = floatval($stmt->fetchColumn() ?: 0);
            
            // تعداد درگاه‌های فعال
            $stmt = $pdo->query("SELECT COUNT(*) FROM payment_gateways WHERE is_active = 1");
            $stats['active_gateways'] = $stmt->fetchColumn() ?: 0;
            
        } catch (Exception $e) {
            $stats = [
                'total_wallets' => 0,
                'total_balance' => 0,
                'active_gateways' => 0
            ];
        }
        
        jsonResponse([
            'success' => true,
            'data' => [
                'settings' => $settings,
                'stats' => $stats,
                'formatted' => [
                    'min_charge' => number_format($settings['min_charge_amount']) . ' ' . $settings['currency_symbol'],
                    'max_charge' => number_format($settings['max_charge_amount']) . ' ' . $settings['currency_symbol'],
                    'total_balance' => number_format($stats['total_balance']) . ' ' . $settings['currency_symbol']
                ]
            ]
        ]);
        
    } catch (Exception $e) {
        error_log("Get Settings Error: " . $e->getMessage());
        jsonResponse([
            'success' => false,
            'message' => 'خطا در دریافت تنظیمات'
        ], 500);
    }
}

/**
 * ایجاد پرداخت کریپتو (NOWPayments)
 */
function handleCreateCryptoPayment() {
    global $walletPlugin, $pdo;
    
    $userId = getCurrentUserId();
    if (!$userId) {
        jsonResponse(['success' => false, 'message' => 'کاربر احراز هویت نشده'], 401);
        return;
    }
    
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $amount = floatval($input['amount'] ?? 0);
    $currency = strtolower($input['currency'] ?? 'usdt');
    $callback = $input['callback'] ?? '';
    
    // اعتبارسنجی مبلغ
    $minAmount = floatval($walletPlugin->getSetting('min_charge_amount', 10000));
    $maxAmount = floatval($walletPlugin->getSetting('max_charge_amount', 10000000));
    
    if ($amount < $minAmount || $amount > $maxAmount) {
        jsonResponse([
            'success' => false,
            'message' => "مبلغ باید بین " . number_format($minAmount) . " تا " . number_format($maxAmount) . " تومان باشد"
        ], 400);
        return;
    }
    
    try {
        $currentBalance = $walletPlugin->getUserBalance($userId);
        
        // ایجاد تراکنش در دیتابیس
        $stmt = $pdo->prepare("
            INSERT INTO transactions (user_id, type, amount, balance_before, balance_after, description, gateway, status) 
            VALUES (?, 'charge', ?, ?, ?, ?, 'nowpayments', 'pending')
        ");
        $stmt->execute([$userId, $amount, $currentBalance, $currentBalance, 'شارژ کیف پول با کریپتو']);
        $transactionId = $pdo->lastInsertId();
        
        jsonResponse([
            'success' => true,
            'message' => 'پرداخت کریپتو در حال توسعه است',
            'data' => [
                'transaction_id' => $transactionId,
                'currency' => $currency,
                'amount' => $amount
            ]
        ]);
        
    } catch (Exception $e) {
        error_log("Crypto Payment Error: " . $e->getMessage());
        jsonResponse([
            'success' => false,
            'message' => 'خطا در ایجاد پرداخت کریپتو'
        ], 500);
    }
}

/**
 * Callback NOWPayments
 */
function handleNOWPaymentsCallback() {
    jsonResponse([
        'success' => true,
        'message' => 'NOWPayments callback در حال توسعه است'
    ]);
}

/**
 * توابع کمکی
 */

/**
 * بررسی وضعیت پیکربندی درگاه
 */
function checkGatewayConfig($gatewayName, $config) {
    switch ($gatewayName) {
        case 'zarinpal':
            return !empty($config['merchant_id']) ? 'configured' : 'not_configured';
            
        case 'nowpayments':
            return !empty($config['api_key']) ? 'configured' : 'not_configured';
            
        default:
            return 'unknown';
    }
}

/**
 * تبدیل وضعیت تراکنش به برچسب فارسی
 */
function getStatusLabel($status) {
    $labels = [
        'pending' => 'در انتظار',
        'completed' => 'تکمیل شده',
        'failed' => 'ناموفق',
        'cancelled' => 'لغو شده'
    ];
    
    return $labels[$status] ?? $status;
}

/**
 * بررسی اینکه کاربر وجود دارد یا نه
 */
function userExists($userId) {
    try {
        global $pdo;
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM um_users WHERE id = ? AND status = 'active'");
        $stmt->execute([$userId]);
        return $stmt->fetchColumn() > 0;
    } catch (Exception $e) {
        error_log("userExists Error: " . $e->getMessage());
        return false;
    }
}

/**
 * دریافت نام کاربر برای لاگ‌ها
 */
function getUserName($userId) {
    try {
        global $pdo;
        $stmt = $pdo->prepare("SELECT name FROM um_users WHERE id = ?");
        $stmt->execute([$userId]);
        return $stmt->fetchColumn() ?: 'نامشخص';
    } catch (Exception $e) {
        return 'نامشخص';
    }
}

// مسیریابی API
$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'get-balance':
            handleGetBalance();
            break;
            
        case 'get-transactions':
            handleGetTransactions();
            break;
            
        case 'create-payment':
            handleCreatePayment();
            break;
            
        case 'verify-payment':
            handleVerifyPayment();
            break;
            
        case 'charge-wallet':
            handleChargeWallet();
            break;
            
        case 'test-zarinpal':
            handleTestZarinpal();
            break;
            
        case 'create-crypto-payment':
            handleCreateCryptoPayment();
            break;
            
        case 'nowpayments-callback':
            handleNOWPaymentsCallback();
            break;
            
        case 'get-charge-limits':
            handleGetChargeLimits();
            break;
            
        case 'get-gateways':
            handleGetGateways();
            break;
            
        case 'get-settings':
            handleGetSettings();
            break;
            
        default:
            jsonResponse([
                'success' => false,
                'message' => 'عملیات نامعتبر'
            ], 400);
    }

} catch (Exception $e) {
    error_log('Wallet API Error: ' . $e->getMessage());
    jsonResponse([
        'success' => false,
        'message' => 'خطای داخلی سرور'
    ], 500);
}
?>