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

$pageTitle = 'تنظیمات کیف پول';

global $walletPlugin;

// پردازش فرم
if ($_POST) {
    try {
        $walletPlugin->setSetting('min_charge_amount', $_POST['min_charge_amount']);
        $walletPlugin->setSetting('max_charge_amount', $_POST['max_charge_amount']);
        $walletPlugin->setSetting('currency_symbol', $_POST['currency_symbol']);
        $walletPlugin->setSetting('default_currency', $_POST['default_currency']);
        
        setFlashMessage('success', 'تنظیمات با موفقیت ذخیره شد');
        redirect($_SERVER['REQUEST_URI']);
    } catch (Exception $e) {
        setFlashMessage('error', 'خطا در ذخیره تنظیمات: ' . $e->getMessage());
    }
}

// دریافت تنظیمات فعلی
$settings = [
    'min_charge_amount' => $walletPlugin->getSetting('min_charge_amount', '10000'),
    'max_charge_amount' => $walletPlugin->getSetting('max_charge_amount', '10000000'),
    'currency_symbol' => $walletPlugin->getSetting('currency_symbol', 'تومان'),
    'default_currency' => $walletPlugin->getSetting('default_currency', 'TMN')
];

ob_start();
?>

<div class="row">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1><i class="fas fa-cog me-2"></i><?php echo $pageTitle; ?></h1>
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
        <div class="card">
            <div class="card-header">
                <h4 class="card-title mb-0">تنظیمات عمومی</h4>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="min_charge_amount" class="form-label">حداقل مبلغ شارژ</label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="min_charge_amount" 
                                       name="min_charge_amount" value="<?php echo htmlspecialchars($settings['min_charge_amount']); ?>" 
                                       required min="1000">
                                <span class="input-group-text"><?php echo htmlspecialchars($settings['currency_symbol']); ?></span>
                            </div>
                            <div class="form-text">کمترین مبلغ قابل شارژ برای کاربران</div>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="max_charge_amount" class="form-label">حداکثر مبلغ شارژ</label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="max_charge_amount" 
                                       name="max_charge_amount" value="<?php echo htmlspecialchars($settings['max_charge_amount']); ?>" 
                                       required min="10000">
                                <span class="input-group-text"><?php echo htmlspecialchars($settings['currency_symbol']); ?></span>
                            </div>
                            <div class="form-text">بیشترین مبلغ قابل شارژ برای کاربران</div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="currency_symbol" class="form-label">نماد ارز</label>
                            <input type="text" class="form-control" id="currency_symbol" 
                                   name="currency_symbol" value="<?php echo htmlspecialchars($settings['currency_symbol']); ?>" 
                                   required maxlength="10">
                            <div class="form-text">نماد ارزی که در کنار مبالغ نمایش داده می‌شود</div>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="default_currency" class="form-label">کد ارز پیش‌فرض</label>
                            <select class="form-select" id="default_currency" name="default_currency">
                                <option value="TMN" <?php echo $settings['default_currency'] === 'TMN' ? 'selected' : ''; ?>>تومان ایران (TMN)</option>
                                <option value="IRR" <?php echo $settings['default_currency'] === 'IRR' ? 'selected' : ''; ?>>ریال ایران (IRR)</option>
                                <option value="USD" <?php echo $settings['default_currency'] === 'USD' ? 'selected' : ''; ?>>دلار آمریکا (USD)</option>
                                <option value="EUR" <?php echo $settings['default_currency'] === 'EUR' ? 'selected' : ''; ?>>یورو (EUR)</option>
                            </select>
                            <div class="form-text">کد ارز استاندارد برای تراکنش‌ها</div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i> ذخیره تنظیمات
                        </button>
                        <button type="button" class="btn btn-outline-danger" onclick="resetSettings()">
                            <i class="fas fa-undo me-1"></i> بازنشانی
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <!-- راهنما -->
        <div class="card">
            <div class="card-header">
                <h4 class="card-title mb-0">راهنما</h4>
            </div>
            <div class="card-body">
                <div class="alert alert-info">
                    <strong>نکات مهم:</strong>
                    <ul class="mb-0 mt-2">
                        <li>حداقل مبلغ شارژ نباید کمتر از 1000 باشد</li>
                        <li>حداکثر مبلغ بر اساس محدودیت‌های درگاه تنظیم شود</li>
                        <li>تغییر این تنظیمات بر تراکنش‌های قبلی تأثیری ندارد</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- آمار سریع -->
        <div class="card">
            <div class="card-header">
                <h4 class="card-title mb-0">آمار سریع</h4>
            </div>
            <div class="card-body">
                <?php
                try {
                    // میانگین مبلغ شارژ
                    $stmt = $db->query("SELECT AVG(amount) FROM transactions WHERE type = 'charge' AND status = 'completed'");
                    $avgCharge = $stmt->fetchColumn() ?: 0;
                    
                    // بیشترین شارژ
                    $stmt = $db->query("SELECT MAX(amount) FROM transactions WHERE type = 'charge' AND status = 'completed'");
                    $maxCharge = $stmt->fetchColumn() ?: 0;
                    
                    // کمترین شارژ
                    $stmt = $db->query("SELECT MIN(amount) FROM transactions WHERE type = 'charge' AND status = 'completed'");
                    $minCharge = $stmt->fetchColumn() ?: 0;
                } catch (Exception $e) {
                    $avgCharge = $maxCharge = $minCharge = 0;
                }
                ?>
                
                <div class="row text-center">
                    <div class="col-4">
                        <h5 class="text-primary"><?php echo number_format($avgCharge); ?></h5>
                        <p class="text-muted mb-0 small">میانگین شارژ</p>
                    </div>
                    <div class="col-4">
                        <h5 class="text-success"><?php echo number_format($maxCharge); ?></h5>
                        <p class="text-muted mb-0 small">بیشترین شارژ</p>
                    </div>
                    <div class="col-4">
                        <h5 class="text-info"><?php echo number_format($minCharge); ?></h5>
                        <p class="text-muted mb-0 small">کمترین شارژ</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- لینک‌های مفید -->
        <div class="card">
            <div class="card-header">
                <h4 class="card-title mb-0">لینک‌های مفید</h4>
            </div>
            <div class="card-body">
                <div class="d-grid gap-2">
                    <a href="gateways.php" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-credit-card me-1"></i> مدیریت درگاه‌ها
                    </a>
                    <a href="transactions.php" class="btn btn-outline-info btn-sm">
                        <i class="fas fa-list me-1"></i> لیست تراکنش‌ها
                    </a>
                    <a href="index.php" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-dashboard me-1"></i> داشبورد
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function resetSettings() {
    if (confirm('آیا مطمئن هستید که می‌خواهید تنظیمات را به حالت پیش‌فرض بازگردانید؟')) {
        document.getElementById('min_charge_amount').value = '10000';
        document.getElementById('max_charge_amount').value = '10000000';
        document.getElementById('currency_symbol').value = 'تومان';
        document.getElementById('default_currency').value = 'TMN';
    }
}

// اعتبارسنجی فرم
document.querySelector('form').addEventListener('submit', function(e) {
    const minAmount = parseInt(document.getElementById('min_charge_amount').value);
    const maxAmount = parseInt(document.getElementById('max_charge_amount').value);
    
    if (minAmount >= maxAmount) {
        e.preventDefault();
        alert('حداقل مبلغ شارژ باید کمتر از حداکثر مبلغ باشد');
        return false;
    }
    
    if (minAmount < 1000) {
        e.preventDefault();
        alert('حداقل مبلغ شارژ نمی‌تواند کمتر از 1000 باشد');
        return false;
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../../admin/layout.php';
?>