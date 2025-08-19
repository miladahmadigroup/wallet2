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

$pageTitle = 'مدیریت تراکنش‌ها';

// پارامترهای جستجو و فیلتر
$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';
$type = $_GET['type'] ?? '';
$gateway = $_GET['gateway'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// ساخت query
$whereConditions = [];
$params = [];

if ($search) {
    $whereConditions[] = "(user_id LIKE ? OR description LIKE ? OR gateway_transaction_id LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

if ($status) {
    $whereConditions[] = "status = ?";
    $params[] = $status;
}

if ($type) {
    $whereConditions[] = "type = ?";
    $params[] = $type;
}

if ($gateway) {
    $whereConditions[] = "gateway = ?";
    $params[] = $gateway;
}

$whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// دریافت تراکنش‌ها
try {
    // تعداد کل
    $countQuery = "SELECT COUNT(*) FROM transactions {$whereClause}";
    $stmt = $db->prepare($countQuery);
    $stmt->execute($params);
    $totalTransactions = $stmt->fetchColumn();
    
    // تراکنش‌ها
    $query = "SELECT * FROM transactions {$whereClause} ORDER BY created_at DESC LIMIT {$limit} OFFSET {$offset}";
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // آمار کلی
    $statsQuery = "SELECT 
        COUNT(*) as total_count,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
        SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count,
        SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END) as total_amount
        FROM transactions {$whereClause}";
    $stmt = $db->prepare($statsQuery);
    $stmt->execute($params);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    error_log("Transactions Error: " . $e->getMessage());
    $transactions = [];
    $totalTransactions = 0;
    $stats = ['total_count' => 0, 'completed_count' => 0, 'pending_count' => 0, 'failed_count' => 0, 'total_amount' => 0];
}

$totalPages = ceil($totalTransactions / $limit);

global $walletPlugin;
$currencySymbol = $walletPlugin->getSetting('currency_symbol', 'تومان');

ob_start();
?>

<div class="row">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1><i class="fas fa-list me-2"></i><?php echo $pageTitle; ?></h1>
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right me-1"></i> بازگشت
            </a>
        </div>
    </div>
</div>

<!-- آمار سریع -->
<div class="row mb-4">
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card">
            <div class="card-body text-center">
                <h5 class="text-primary"><?php echo number_format($stats['total_count']); ?></h5>
                <p class="text-muted mb-0">کل تراکنش‌ها</p>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card">
            <div class="card-body text-center">
                <h5 class="text-success"><?php echo number_format($stats['completed_count']); ?></h5>
                <p class="text-muted mb-0">تکمیل شده</p>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card">
            <div class="card-body text-center">
                <h5 class="text-warning"><?php echo number_format($stats['pending_count']); ?></h5>
                <p class="text-muted mb-0">در انتظار</p>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <div class="card">
            <div class="card-body text-center">
                <h5 class="text-info"><?php echo number_format($stats['total_amount']); ?></h5>
                <p class="text-muted mb-0">کل مبلغ (<?php echo $currencySymbol; ?>)</p>
            </div>
        </div>
    </div>
</div>

<!-- فیلترها -->
<div class="card mb-4">
    <div class="card-header">
        <h5 class="card-title mb-0">جستجو و فیلتر</h5>
    </div>
    <div class="card-body">
        <form method="GET">
            <div class="row">
                <div class="col-md-3 mb-3">
                    <label class="form-label">جستجو</label>
                    <input type="text" name="search" class="form-control" placeholder="شناسه کاربر، توضیحات..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-2 mb-3">
                    <label class="form-label">وضعیت</label>
                    <select name="status" class="form-select">
                        <option value="">همه</option>
                        <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>در انتظار</option>
                        <option value="completed" <?php echo $status === 'completed' ? 'selected' : ''; ?>>تکمیل</option>
                        <option value="failed" <?php echo $status === 'failed' ? 'selected' : ''; ?>>ناموفق</option>
                        <option value="cancelled" <?php echo $status === 'cancelled' ? 'selected' : ''; ?>>لغو</option>
                    </select>
                </div>
                <div class="col-md-2 mb-3">
                    <label class="form-label">نوع</label>
                    <select name="type" class="form-select">
                        <option value="">همه</option>
                        <option value="charge" <?php echo $type === 'charge' ? 'selected' : ''; ?>>شارژ</option>
                        <option value="payment" <?php echo $type === 'payment' ? 'selected' : ''; ?>>پرداخت</option>
                        <option value="transfer" <?php echo $type === 'transfer' ? 'selected' : ''; ?>>انتقال</option>
                    </select>
                </div>
                <div class="col-md-2 mb-3">
                    <label class="form-label">درگاه</label>
                    <select name="gateway" class="form-select">
                        <option value="">همه</option>
                        <option value="zarinpal" <?php echo $gateway === 'zarinpal' ? 'selected' : ''; ?>>زرین‌پال</option>
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label">&nbsp;</label>
                    <div class="d-grid gap-2 d-md-flex">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search me-1"></i> جستجو
                        </button>
                        <a href="transactions.php" class="btn btn-outline-secondary">
                            <i class="fas fa-times me-1"></i> پاک
                        </a>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- لیست تراکنش‌ها -->
<div class="card">
    <div class="card-header">
        <div class="d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">تراکنش‌ها</h5>
            <small class="text-muted">
                نمایش <?php echo count($transactions); ?> از <?php echo number_format($totalTransactions); ?> تراکنش
            </small>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($transactions)): ?>
            <div class="text-center py-4">
                <i class="fas fa-search fa-3x text-muted mb-3"></i>
                <h5 class="text-muted">تراکنشی یافت نشد</h5>
                <p class="text-muted">فیلترهای جستجو را تغییر دهید</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>شناسه</th>
                            <th>کاربر</th>
                            <th>نوع</th>
                            <th>مبلغ</th>
                            <th>وضعیت</th>
                            <th>درگاه</th>
                            <th>تاریخ</th>
                            <th>عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($transactions as $transaction): ?>
                        <tr>
                            <td>
                                <code>#<?php echo $transaction['id']; ?></code>
                            </td>
                            <td>
                                <strong>کاربر #<?php echo $transaction['user_id']; ?></strong>
                                <?php if ($transaction['description']): ?>
                                <br><small class="text-muted"><?php echo htmlspecialchars($transaction['description']); ?></small>
                                <?php endif; ?>
                            </td>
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
                                <?php if ($transaction['balance_before'] != $transaction['balance_after']): ?>
                                <br><small class="text-muted">
                                    <?php echo number_format($transaction['balance_before']); ?> ← 
                                    <?php echo number_format($transaction['balance_after']); ?>
                                </small>
                                <?php endif; ?>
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
                                <?php if ($transaction['gateway']): ?>
                                    <span class="badge bg-info"><?php echo ucfirst($transaction['gateway']); ?></span>
                                    <?php if ($transaction['gateway_transaction_id']): ?>
                                    <br><small class="text-muted">
                                        <?php echo htmlspecialchars($transaction['gateway_transaction_id']); ?>
                                    </small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td>
                                <small><?php echo date('Y/m/d H:i', strtotime($transaction['created_at'])); ?></small>
                            </td>
                            <td>
                                <button class="btn btn-sm btn-outline-info" onclick="showDetails(<?php echo $transaction['id']; ?>)">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- صفحه‌بندی -->
            <?php if ($totalPages > 1): ?>
            <nav class="mt-4">
                <ul class="pagination justify-content-center">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $i; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?><?php echo $status ? '&status=' . urlencode($status) : ''; ?><?php echo $type ? '&type=' . urlencode($type) : ''; ?><?php echo $gateway ? '&gateway=' . urlencode($gateway) : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    </li>
                    <?php endfor; ?>
                </ul>
            </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- مودال جزئیات -->
<div class="modal fade" id="detailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">جزئیات تراکنش</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="modalContent">
                <div class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">در حال بارگذاری...</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function showDetails(transactionId) {
    const modal = new bootstrap.Modal(document.getElementById('detailsModal'));
    const modalContent = document.getElementById('modalContent');
    
    // نمایش loading
    modalContent.innerHTML = `
        <div class="text-center">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">در حال بارگذاری...</span>
            </div>
        </div>
    `;
    
    modal.show();
    
    // شبیه‌سازی بارگذاری جزئیات (در نسخه کامل باید از AJAX استفاده کنید)
    setTimeout(() => {
        modalContent.innerHTML = `
            <div class="alert alert-info">
                <strong>شناسه تراکنش:</strong> #${transactionId}<br>
                این قابلیت در نسخه کامل پیاده‌سازی خواهد شد.
            </div>
        `;
    }, 1000);
}

// تنظیم Bootstrap tooltips
document.addEventListener('DOMContentLoaded', function() {
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../../admin/layout.php';
?>