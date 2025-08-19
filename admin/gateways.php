<?php
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../core/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

spl_autoload_register(function ($className) {
    $file = __DIR__ . '/../../../core/' . $className . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

global $db;
$db = Database::getInstance()->getConnection();

$auth = new Auth();
$auth->requireAdminLogin();

require_once __DIR__ . '/../main.php';

$pageTitle = 'مدیریت درگاه‌های پرداخت';

// پردازش فرم
if ($_POST) {
    try {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'update_zarinpal') {
            $merchantId = trim($_POST['merchant_id'] ?? '');
            $sandbox = isset($_POST['sandbox']) ? 1 : 0;
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            
            $config = json_encode([
                'merchant_id' => $merchantId,
                'sandbox' => $sandbox
            ]);
            
            $stmt = $db->prepare("UPDATE payment_gateways SET config = ?, is_active = ? WHERE name = 'zarinpal'");
            $stmt->execute([$config, $isActive]);
            
            setFlashMessage('success', 'تنظیمات زرین‌پال با موفقیت ذخیره شد');
            redirect($_SERVER['REQUEST_URI']);
        }
        
        if ($action === 'update_nowpayments') {
            $apiKey = trim($_POST['api_key'] ?? '');
            $sandbox = isset($_POST['np_sandbox']) ? 1 : 0;
            $isActive = isset($_POST['np_is_active']) ? 1 : 0;
            $defaultCurrency = $_POST['default_currency'] ?? 'usdt';
            
            $config = json_encode([
                'api_key' => $apiKey,
                'sandbox' => $sandbox,
                'default_currency' => $defaultCurrency
            ]);
            
            $stmt = $db->prepare("UPDATE payment_gateways SET config = ?, is_active = ? WHERE name = 'nowpayments'");
            $stmt->execute([$config, $isActive]);
            
            setFlashMessage('success', 'تنظیمات NOWPayments با موفقیت ذخیره شد');
            redirect($_SERVER['REQUEST_URI']);
        }
    } catch (Exception $e) {
        setFlashMessage('error', 'خطا در ذخیره تنظیمات: ' . $e->getMessage());
    }
}

// دریافت درگاه‌ها
try {
    $stmt = $db->query("SELECT * FROM payment_gateways ORDER BY name");
    $gateways = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $gateways = [];
}

// دریافت تنظیمات درگاه‌ها
$zarinpalConfig = [];
$nowpaymentsConfig = [];

foreach ($gateways as $gateway) {
    if ($gateway['name'] === 'zarinpal') {
        $zarinpalConfig = json_decode($gateway['config'], true) ?: [];
        $zarinpalConfig['is_active'] = $gateway['is_active'];
    }
    if ($gateway['name'] === 'nowpayments') {
        $nowpaymentsConfig = json_decode($gateway['config'], true) ?: [];
        $nowpaymentsConfig['is_active'] = $gateway['is_active'];
    }
}

ob_start();
?>

<div class="row">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1><i class="fas fa-credit-card me-2"></i><?php echo $pageTitle; ?></h1>
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right me-1"></i> بازگشت
            </a>
        </div>
    </div>
</div>

<?php
$flashMessages = getFlashMessages();
foreach ($flashMessages as $message):
?>
<div class="alert alert-<?php echo $message['type'] === 'success' ? 'success' : 'danger'; ?> alert-dismissible">
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    <?php echo htmlspecialchars($message['message']); ?>
</div>
<?php endforeach; ?>

<div class="row">
    <div class="col-xl-8">
        <!-- تنظیمات زرین‌پال -->
        <div class="card">
            <div class="card-header">
                <h4 class="card-title mb-0">
                    <i class="fas fa-credit-card me-2"></i>
                    درگاه زرین‌پال
                </h4>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="update_zarinpal">
                    
                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label for="merchant_id" class="form-label">Merchant ID</label>
                            <input type="text" class="form-control" id="merchant_id" name="merchant_id" 
                                   value="<?php echo htmlspecialchars($zarinpalConfig['merchant_id'] ?? ''); ?>" 
                                   placeholder="XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX">
                            <div class="form-text">شناسه پذیرنده از پنل زرین‌پال</div>
                        </div>
                        
                        <div class="col-md-4 mb-3">
                            <label class="form-label">وضعیت</label>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="is_active" name="is_active" 
                                       <?php echo ($zarinpalConfig['is_active'] ?? 0) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="is_active">فعال</label>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="sandbox" name="sandbox" 
                                   <?php echo ($zarinpalConfig['sandbox'] ?? 1) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="sandbox">
                                حالت تست (Sandbox)
                                <small class="text-muted d-block">برای تست پرداخت فعال کنید</small>
                            </label>
                        </div>
                    </div>
                    
                    <div class="d-flex justify-content-between">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i> ذخیره تنظیمات
                        </button>
                        
                        <button type="button" class="btn btn-outline-info" onclick="testConnection()" id="testConnectionBtn">
                            <i class="fas fa-plug me-1"></i> تست اتصال
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- تنظیمات NOWPayments -->
        <div class="card mt-4">
            <div class="card-header">
                <h4 class="card-title mb-0">
                    <i class="fab fa-bitcoin me-2"></i>
                    درگاه NOWPayments (کریپتو)
                </h4>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="update_nowpayments">
                    
                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label for="api_key" class="form-label">API Key</label>
                            <input type="password" class="form-control" id="api_key" name="api_key" 
                                   value="<?php echo htmlspecialchars($nowpaymentsConfig['api_key'] ?? ''); ?>" 
                                   placeholder="نگذارید خالی...">
                            <div class="form-text">کلید API از پنل NOWPayments</div>
                        </div>
                        
                        <div class="col-md-4 mb-3">
                            <label class="form-label">وضعیت</label>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="np_is_active" name="np_is_active" 
                                       <?php echo ($nowpaymentsConfig['is_active'] ?? 0) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="np_is_active">فعال</label>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="default_currency" class="form-label">ارز پیش‌فرض</label>
                            <select class="form-select" id="default_currency" name="default_currency">
                                <option value="usdt" <?php echo ($nowpaymentsConfig['default_currency'] ?? 'usdt') === 'usdt' ? 'selected' : ''; ?>>USDT (Tether)</option>
                                <option value="usdttrx" <?php echo ($nowpaymentsConfig['default_currency'] ?? '') === 'usdttrx' ? 'selected' : ''; ?>>USDT TRX</option>
                                <option value="btc" <?php echo ($nowpaymentsConfig['default_currency'] ?? '') === 'btc' ? 'selected' : ''; ?>>Bitcoin (BTC)</option>
                                <option value="eth" <?php echo ($nowpaymentsConfig['default_currency'] ?? '') === 'eth' ? 'selected' : ''; ?>>Ethereum (ETH)</option>
                                <option value="bnb" <?php echo ($nowpaymentsConfig['default_currency'] ?? '') === 'bnb' ? 'selected' : ''; ?>>BNB</option>
                                <option value="trx" <?php echo ($nowpaymentsConfig['default_currency'] ?? '') === 'trx' ? 'selected' : ''; ?>>TRON (TRX)</option>
                            </select>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <div class="form-check form-switch mt-4">
                                <input class="form-check-input" type="checkbox" id="np_sandbox" name="np_sandbox" 
                                       <?php echo ($nowpaymentsConfig['sandbox'] ?? 1) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="np_sandbox">
                                    حالت تست (Sandbox)
                                    <small class="text-muted d-block">برای تست پرداخت فعال کنید</small>
                                </label>
                            </div>
                        </div>
                    </div>
                    
                    <div class="d-flex justify-content-between">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i> ذخیره تنظیمات
                        </button>
                        
                        <button type="button" class="btn btn-outline-info" onclick="testNOWPayments()" id="testNOWBtn">
                            <i class="fab fa-bitcoin me-1"></i> تست اتصال
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <div class="col-xl-4">
        <!-- لیست درگاه‌ها -->
        <div class="card">
            <div class="card-header">
                <h4 class="card-title mb-0">درگاه‌های موجود</h4>
            </div>
            <div class="card-body">
                <?php if (empty($gateways)): ?>
                    <p class="text-muted">درگاهی یافت نشد</p>
                <?php else: ?>
                    <div class="list-group">
                        <?php foreach ($gateways as $gateway): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="mb-1"><?php echo htmlspecialchars($gateway['title']); ?></h6>
                                <small class="text-muted"><?php echo htmlspecialchars($gateway['name']); ?></small>
                            </div>
                            <span class="badge bg-<?php echo $gateway['is_active'] ? 'success' : 'secondary'; ?>">
                                <?php echo $gateway['is_active'] ? 'فعال' : 'غیرفعال'; ?>
                            </span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- راهنما -->
        <div class="card">
            <div class="card-header">
                <h4 class="card-title mb-0">راهنما</h4>
            </div>
            <div class="card-body">
                <div class="alert alert-info">
                    <strong>تنظیم زرین‌پال:</strong>
                    <ol class="mb-0 mt-2">
                        <li>وارد <a href="https://sandbox.zarinpal.com" target="_blank">پنل sandbox زرین‌پال</a> شوید</li>
                        <li>یا از Merchant ID تست استفاده کنید: <code>XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX</code></li>
                        <li>Merchant ID را کپی کنید</li>
                        <li>برای تست، گزینه Sandbox را فعال کنید</li>
                        <li>دکمه "تست اتصال" را بزنید</li>
                        <li>اگر موفق بود، درگاه را فعال کنید</li>
                    </ol>
                </div>
                
                <div class="alert alert-warning mt-3">
                    <strong>تنظیم NOWPayments:</strong>
                    <ol class="mb-0 mt-2">
                        <li>ثبت‌نام در <a href="https://nowpayments.io" target="_blank">NOWPayments</a></li>
                        <li>API Key را از پنل کپی کنید</li>
                        <li>ارز پیش‌فرض را انتخاب کنید</li>
                        <li>تست اتصال انجام دهید</li>
                    </ol>
                </div>
            </div>
        </div>
        
        <!-- آمار -->
        <div class="card">
            <div class="card-header">
                <h4 class="card-title mb-0">آمار پرداخت‌ها</h4>
            </div>
            <div class="card-body">
                <?php
                try {
                    $stmt = $db->query("
                        SELECT 
                            gateway,
                            COUNT(*) as total_count,
                            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as success_count,
                            SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END) as total_amount
                        FROM transactions 
                        WHERE type = 'charge' AND gateway IS NOT NULL
                        GROUP BY gateway
                    ");
                    $stats = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } catch (Exception $e) {
                    $stats = [];
                }
                ?>
                
                <?php if (empty($stats)): ?>
                    <p class="text-muted">آماری موجود نیست</p>
                <?php else: ?>
                    <?php foreach ($stats as $stat): ?>
                    <div class="mb-3">
                        <h6 class="mb-1"><?php echo ucfirst($stat['gateway']); ?></h6>
                        <div class="row text-center">
                            <div class="col-4">
                                <small class="text-muted">کل</small>
                                <div><?php echo $stat['total_count']; ?></div>
                            </div>
                            <div class="col-4">
                                <small class="text-muted">موفق</small>
                                <div class="text-success"><?php echo $stat['success_count']; ?></div>
                            </div>
                            <div class="col-4">
                                <small class="text-muted">مبلغ</small>
                                <div><?php echo number_format($stat['total_amount']); ?></div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function testConnection() {
    var merchantId = document.getElementById('merchant_id').value;
    var sandbox = document.getElementById('sandbox').checked;
    var testBtn = document.getElementById('testConnectionBtn');
    
    if (!merchantId.trim()) {
        alert('لطفاً ابتدا Merchant ID را وارد کنید');
        return;
    }
    
    var originalText = testBtn.innerHTML;
    testBtn.disabled = true;
    testBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> در حال تست...';
    
    fetch('./test-zarinpal-direct.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({
            merchant_id: merchantId,
            sandbox: sandbox
        })
    })
    .then(function(response) {
        if (!response.ok) {
            throw new Error('HTTP error! status: ' + response.status);
        }
        return response.json();
    })
    .then(function(data) {
        if (data.success) {
            var message = 'اتصال با موفقیت برقرار شد!<br>';
            message += '<strong>وضعیت:</strong> ' + (data.data && data.data.mode ? data.data.mode : 'نامشخص') + '<br>';
            if (data.data && data.data.authority) {
                message += '<strong>Authority نمونه:</strong> <code>' + data.data.authority + '</code>';
            }
            showAlert('success', message);
            
            alert('تست موفق: ' + (data.data && data.data.mode ? data.data.mode : 'نامشخص'));
        } else {
            showAlert('danger', 'خطا در اتصال: ' + data.message);
            alert('خطا: ' + data.message);
        }
    })
    .catch(function(error) {
        showAlert('danger', 'خطا در ارتباط با سرور: ' + error.message);
        alert('خطا در ارتباط با سرور: ' + error.message);
    })
    .finally(function() {
        testBtn.disabled = false;
        testBtn.innerHTML = originalText;
    });
}

function testNOWPayments() {
    var apiKey = document.getElementById('api_key').value;
    var sandbox = document.getElementById('np_sandbox').checked;
    var testBtn = document.getElementById('testNOWBtn');
    
    if (!apiKey.trim()) {
        alert('لطفاً ابتدا API Key را وارد کنید');
        return;
    }
    
    var originalText = testBtn.innerHTML;
    testBtn.disabled = true;
    testBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> در حال تست...';
    
    fetch('./test-nowpayments-direct.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({
            api_key: apiKey,
            sandbox: sandbox
        })
    })
    .then(function(response) {
        if (!response.ok) {
            throw new Error('HTTP error! status: ' + response.status);
        }
        return response.json();
    })
    .then(function(data) {
        if (data.success) {
            var message = 'اتصال با موفقیت برقرار شد!<br>';
            message += '<strong>وضعیت:</strong> ' + (data.data && data.data.mode ? data.data.mode : 'نامشخص') + '<br>';
            message += '<strong>درگاه کریپتو آماده استفاده است</strong>';
            showAlert('success', message);
            
            alert('تست موفق: ' + (data.data && data.data.mode ? data.data.mode : 'نامشخص'));
        } else {
            showAlert('danger', 'خطا در اتصال: ' + data.message);
            alert('خطا: ' + data.message);
        }
    })
    .catch(function(error) {
        showAlert('danger', 'خطا در ارتباط با سرور: ' + error.message);
        alert('خطا در ارتباط با سرور: ' + error.message);
    })
    .finally(function() {
        testBtn.disabled = false;
        testBtn.innerHTML = originalText;
    });
}

function showAlert(type, message) {
    var existingAlerts = document.querySelectorAll('.test-alert');
    existingAlerts.forEach(function(alert) {
        alert.remove();
    });
    
    var alertDiv = document.createElement('div');
    alertDiv.className = 'alert alert-' + type + ' alert-dismissible test-alert mt-3';
    alertDiv.innerHTML = message + '<button type="button" class="btn-close" onclick="this.parentElement.remove()"></button>';
    
    var cardBody = document.querySelector('.card-body');
    if (cardBody) {
        cardBody.insertBefore(alertDiv, cardBody.firstChild);
    }
    
    setTimeout(function() {
        if (alertDiv.parentNode) {
            alertDiv.remove();
        }
    }, 7000);
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../../admin/layout.php';
?>