<?php
/**
 * ویجت کیف پول - نمایش موجودی و دکمه‌های عملیات
 */

require_once __DIR__ . '/../main.php';

// دریافت پارامترها
$userId = $user_id ?? null;
$theme = $theme ?? 'light';
$showActions = $show_actions ?? true;
$compact = $compact ?? false;

if (!$userId) {
    echo '<div class="alert alert-warning">شناسه کاربر مشخص نشده است</div>';
    return;
}

global $walletPlugin;

// دریافت اطلاعات کیف پول
$balance = $walletPlugin->getUserBalance($userId);
$currencySymbol = $walletPlugin->getSetting('currency_symbol', 'تومان');

// دریافت آخرین تراکنش
$recentTransactions = $walletPlugin->getUserTransactions($userId, 1);
$lastTransaction = !empty($recentTransactions) ? $recentTransactions[0] : null;
?>

<div class="wallet-widget central-widget" data-theme="<?php echo htmlspecialchars($theme); ?>" 
     data-user-id="<?php echo htmlspecialchars($userId); ?>">
     
    <div class="card <?php echo $compact ? 'card-compact' : ''; ?>">
        <div class="card-header d-flex align-items-center justify-content-between">
            <h5 class="card-title mb-0">
                <i class="fas fa-wallet text-primary me-2"></i>
                کیف پول
            </h5>
            <?php if ($showActions): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="refreshWallet()">
                <i class="fas fa-sync-alt"></i>
            </button>
            <?php endif; ?>
        </div>
        
        <div class="card-body text-center">
            <!-- نمایش موجودی -->
            <div class="wallet-balance mb-3">
                <div class="balance-label text-muted mb-1">موجودی فعلی</div>
                <div class="balance-amount">
                    <span class="amount" data-balance="<?php echo $balance; ?>">
                        <?php echo number_format($balance); ?>
                    </span>
                    <span class="currency text-muted ms-1"><?php echo htmlspecialchars($currencySymbol); ?></span>
                </div>
            </div>
            
            <!-- آخرین تراکنش -->
            <?php if ($lastTransaction && !$compact): ?>
            <div class="last-transaction mb-3">
                <small class="text-muted">
                    آخرین تراکنش: 
                    <span class="<?php echo $lastTransaction['type'] === 'charge' ? 'text-success' : 'text-danger'; ?>">
                        <?php echo $lastTransaction['type'] === 'charge' ? '+' : '-'; ?>
                        <?php echo number_format($lastTransaction['amount']); ?>
                    </span>
                    <?php echo htmlspecialchars($currencySymbol); ?>
                </small>
            </div>
            <?php endif; ?>
            
            <!-- دکمه‌های عملیات -->
            <?php if ($showActions): ?>
            <div class="wallet-actions">
                <div class="btn-group <?php echo $compact ? 'btn-group-sm' : ''; ?>" role="group">
                    <button type="button" class="btn btn-success" onclick="showChargeModal()">
                        <i class="fas fa-plus me-1"></i>
                        شارژ
                    </button>
                    <button type="button" class="btn btn-info" onclick="showTransactionsModal()">
                        <i class="fas fa-history me-1"></i>
                        تاریخچه
                    </button>
                </div>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- وضعیت بارگذاری -->
        <div class="loading-overlay d-none">
            <div class="text-center">
                <div class="spinner-border spinner-border-sm text-primary me-2"></div>
                در حال بارگذاری...
            </div>
        </div>
    </div>
</div>

<style>
.wallet-widget .balance-amount {
    font-size: 1.8rem;
    font-weight: 700;
    color: #28a745;
}

.wallet-widget.card-compact .balance-amount {
    font-size: 1.4rem;
}

.wallet-widget .amount {
    direction: ltr;
    display: inline-block;
}

.wallet-widget .loading-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(255, 255, 255, 0.9);
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 0.375rem;
}

.wallet-widget[data-theme="dark"] {
    background-color: #2d3748;
    color: #e2e8f0;
}

.wallet-widget[data-theme="dark"] .card {
    background-color: #2d3748;
    border-color: #4a5568;
}

.wallet-widget[data-theme="dark"] .card-header {
    background-color: #4a5568;
    border-color: #4a5568;
}

.wallet-widget .btn-group .btn {
    min-width: 80px;
}

/* انیمیشن برای تغییر موجودی */
.balance-amount .amount {
    transition: all 0.3s ease;
}

.balance-amount .amount.updating {
    color: #ffc107;
    transform: scale(1.1);
}

/* Responsive */
@media (max-width: 576px) {
    .wallet-widget .btn-group {
        width: 100%;
    }
    
    .wallet-widget .btn-group .btn {
        flex: 1;
    }
}
</style>

<script>
// تابع رفرش کیف پول
function refreshWallet() {
    const widget = document.querySelector('.wallet-widget');
    const userId = widget.dataset.userId;
    const loadingOverlay = widget.querySelector('.loading-overlay');
    
    loadingOverlay.classList.remove('d-none');
    
    callCentralAPI('wallet', 'get-balance', { user_id: userId })
        .then(response => {
            if (response.success) {
                const amountElement = widget.querySelector('.amount');
                const oldBalance = parseFloat(amountElement.dataset.balance);
                const newBalance = response.data.balance;
                
                // انیمیشن تغییر
                amountElement.classList.add('updating');
                
                setTimeout(() => {
                    amountElement.textContent = new Intl.NumberFormat('fa-IR').format(newBalance);
                    amountElement.dataset.balance = newBalance;
                    amountElement.classList.remove('updating');
                    
                    // نمایش پیام در صورت تغییر موجودی
                    if (newBalance !== oldBalance) {
                        showToast('موجودی به‌روزرسانی شد', 'success');
                    }
                }, 300);
            } else {
                showToast('خطا در به‌روزرسانی موجودی', 'error');
            }
        })
        .catch(error => {
            console.error('Wallet refresh error:', error);
            showToast('خطا در ارتباط با سرور', 'error');
        })
        .finally(() => {
            loadingOverlay.classList.add('d-none');
        });
}

// نمایش مودال شارژ
function showChargeModal() {
    // درخواست ویو فرم شارژ
    getViewFromCentral('wallet', 'charge-form', {
        user_id: document.querySelector('.wallet-widget').dataset.userId
    }).then(html => {
        showModal('شارژ کیف پول', html, 'lg');
    }).catch(error => {
        console.error('Charge form error:', error);
        showToast('خطا در بارگذاری فرم شارژ', 'error');
    });
}

// نمایش مودال تراکنش‌ها
function showTransactionsModal() {
    // درخواست ویو لیست تراکنش‌ها
    getViewFromCentral('wallet', 'transactions-list', {
        user_id: document.querySelector('.wallet-widget').dataset.userId,
        limit: 20
    }).then(html => {
        showModal('تاریخچه تراکنش‌ها', html, 'xl');
    }).catch(error => {
        console.error('Transactions list error:', error);
        showToast('خطا در بارگذاری تراکنش‌ها', 'error');
    });
}

// تابع نمایش مودال (باید در اپ کلاینت پیاده‌سازی شود)
function showModal(title, content, size = 'md') {
    console.log('Show modal:', title, size);
    alert('مودال: ' + title + '\n' + 'محتوا بارگذاری شد');
}

// تابع نمایش toast (باید در اپ کلاینت پیاده‌سازی شود)
function showToast(message, type = 'info') {
    console.log('Toast:', type, message);
    // پیاده‌سازی نمایش toast notification
}

// به‌روزرسانی خودکار موجودی هر 30 ثانیه
setInterval(refreshWallet, 30000);
</script>