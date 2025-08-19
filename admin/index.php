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

// بارگذاری افزونه
require_once __DIR__ . '/../main.php';

$pageTitle = 'داشبورد کیف پول';

// دریافت آمار کلی
global $walletPlugin;

try {
    // تعداد کل کاربران دارای کیف پول
    $stmt = $db->query("SELECT COUNT(*) FROM wallets");
    $totalWallets = $stmt ? $stmt->fetchColumn() : 0;
    
    // مجموع موجودی همه کاربران
    $stmt = $db->query("SELECT SUM(balance) FROM wallets");
    $totalBalance = $stmt ? ($stmt->fetchColumn() ?: 0) : 0;
    
    // تعداد تراکنش‌های امروز
    $stmt = $db->query("SELECT COUNT(*) FROM transactions WHERE DATE(created_at) = CURDATE()");
    $todayTransactions = $stmt ? $stmt->fetchColumn() : 0;
    
    // مجموع شارژ‌های امروز
    $stmt = $db->query("SELECT SUM(amount) FROM transactions WHERE type = 'charge' AND status = 'completed' AND DATE(created_at) = CURDATE()");
    $todayCharges = $stmt ? ($stmt->fetchColumn() ?: 0) : 0;
    
    // آخرین تراکنش‌ها
    $stmt = $db->query("
        SELECT * FROM transactions 
        ORDER BY created_at DESC 
        LIMIT 10
    ");
    $recentTransactions = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    
    // آمار ماهانه
    $stmt = $db->query("
        SELECT 
            DATE_FORMAT(created_at, '%Y-%m') as month,
            SUM(CASE WHEN type = 'charge' AND status = 'completed' THEN amount ELSE 0 END) as charges,
            COUNT(CASE WHEN type = 'charge' THEN 1 END) as charge_count
        FROM transactions 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(created_at, '%Y-%m')
        ORDER BY month DESC
    ");
    $monthlyStats = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    
} catch (Exception $e) {
    error_log("Wallet Dashboard Error: " . $e->getMessage());
    $totalWallets = $totalBalance = $todayTransactions = $todayCharges = 0;
    $recentTransactions = $monthlyStats = [];
}

$currencySymbol = $walletPlugin->getSetting('currency_symbol', 'تومان');

ob_start();
?>

<div class="row">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1><i class="fas fa-wallet me-2"></i><?php echo $pageTitle; ?></h1>
            <div>
                <a href="settings.php" class="btn btn-primary btn-sm">
                    <i class="fas fa-cog me-1"></i> تنظیمات
                </a>
                <a href="gateways.php" class="btn btn-info btn-sm">
                    <i class="fas fa-credit-card me-1"></i> درگاه‌ها
                </a>
            </div>
        </div>
    </div>
</div>

<!-- آمار کلی -->
<div class="row">
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3">
                        <div class="avatar-sm">
                            <div class="avatar-title rounded-circle bg-primary bg-opacity-10 text-primary">
                                <i class="fas fa-wallet"></i>
                            </div>
                        </div>
                    </div>
                    <div class="flex-grow-1">
                        <h5 class="mb-1"><?php echo number_format($totalWallets); ?></h5>
                        <p class="text-muted mb-0">کل کیف پول‌ها</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3">
                        <div class="avatar-sm">
                            <div class="avatar-title rounded-circle bg-success bg-opacity-10 text-success">
                                <i class="fas fa-coins"></i>
                            </div>
                        </div>
                    </div>
                    <div class="flex-grow-1">
                        <h5 class="mb-1"><?php echo number_format($totalBalance); ?></h5>
                        <p class="text-muted mb-0">کل موجودی (<?php echo $currencySymbol; ?>)</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3">
                        <div class="avatar-sm">
                            <div class="avatar-title rounded-circle bg-info bg-opacity-10 text-info">
                                <i class="fas fa-exchange-alt"></i>
                            </div>
                        </div>
                    </div>
                    <div class="flex-grow-1">
                        <h5 class="mb-1"><?php echo number_format($todayTransactions); ?></h5>
                        <p class="text-muted mb-0">تراکنش‌های امروز</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-3">
                        <div class="avatar-sm">
                            <div class="avatar-title rounded-circle bg-warning bg-opacity-10 text-warning">
                                <i class="fas fa-chart-line"></i>
                            </div>
                        </div>
                    </div>
                    <div class="flex-grow-1">
                        <h5 class="mb-1"><?php echo number_format($todayCharges); ?></h5>
                        <p class="text-muted mb-0">شارژ امروز (<?php echo $currencySymbol; ?>)</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- آخرین تراکنش‌ها -->
    <div class="col-xl-8">
        <div class="card">
            <div class="card-header">
                <h4 class="card-title mb-0">آخرین تراکنش‌ها</h4>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>کاربر</th>
                                <th>نوع</th>
                                <th>مبلغ</th>
                                <th>وضعیت</th>
                                <th>درگاه</th>
                                <th>تاریخ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentTransactions)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted">تراکنشی یافت نشد</td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($recentTransactions as $transaction): ?>
                            <tr>
                                <td>کاربر #<?php echo $transaction['user_id']; ?></td>
                                <td>
                                    <?php
                                    $typeLabels = [
                                        'charge' => '<span class="badge bg-success">شارژ</span>',
                                        'payment' => '<span class="badge bg-danger">پرداخت</span>',
                                        'transfer' => '<span class="badge bg-info">انتقال</span>'
                                    ];
                                    echo $typeLabels[$transaction['type']] ?? $transaction['type'];
                                    ?>
                                </td>
                                <td>
                                    <strong><?php echo number_format($transaction['amount']); ?></strong>
                                    <small class="text-muted"><?php echo $currencySymbol; ?></small>
                                </td>
                                <td>
                                    <?php
                                    $statusLabels = [
                                        'pending' => '<span class="badge bg-warning">در انتظار</span>',
                                        'completed' => '<span class="badge bg-success">تکمیل</span>',
                                        'failed' => '<span class="badge bg-danger">ناموفق</span>',
                                        'cancelled' => '<span class="badge bg-secondary">لغو</span>'
                                    ];
                                    echo $statusLabels[$transaction['status']] ?? $transaction['status'];
                                    ?>
                                </td>
                                <td>
                                    <?php echo $transaction['gateway'] ? ucfirst($transaction['gateway']) : '-'; ?>
                                </td>
                                <td>
                                    <small><?php echo date('Y/m/d H:i', strtotime($transaction['created_at'])); ?></small>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">
                    <a href="transactions.php" class="btn btn-primary btn-sm">مشاهده همه تراکنش‌ها</a>
                </div>
            </div>
        </div>
    </div>

    <!-- آمار ماهانه -->
    <div class="col-xl-4">
        <div class="card">
            <div class="card-header">
                <h4 class="card-title mb-0">آمار ماهانه</h4>
            </div>
            <div class="card-body">
                <?php if (empty($monthlyStats)): ?>
                <p class="text-muted">داده‌ای برای نمایش وجود ندارد</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>ماه</th>
                                <th>مبلغ</th>
                                <th>تعداد</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($monthlyStats as $stat): ?>
                            <tr>
                                <td><?php echo $stat['month']; ?></td>
                                <td>
                                    <small><?php echo number_format($stat['charges']); ?></small>
                                </td>
                                <td>
                                    <small><?php echo $stat['charge_count']; ?></small>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ابزارها -->
        <div class="card">
            <div class="card-header">
                <h4 class="card-title mb-0">ابزارها</h4>
            </div>
            <div class="card-body">
                <div class="d-grid gap-2">
                    <a href="transactions.php" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-list me-1"></i> مدیریت تراکنش‌ها
                    </a>
                    <a href="gateways.php" class="btn btn-outline-info btn-sm">
                        <i class="fas fa-credit-card me-1"></i> تنظیمات درگاه‌ها
                    </a>
                    <a href="settings.php" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-cog me-1"></i> تنظیمات کلی
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.avatar-sm {
    width: 40px;
    height: 40px;
}

.avatar-title {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 100%;
    border-radius: 50%;
    font-size: 1rem;
}
</style>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../../admin/layout.php';
?>