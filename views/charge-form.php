<?php
/**
 * فرم شارژ کیف پول
 */

require_once __DIR__ . '/../main.php';

// دریافت پارامترها
$userId = $user_id ?? null;
$theme = $theme ?? 'light';
$callback = $callback ?? '';

if (!$userId) {
    echo '<div class="alert alert-warning">شناسه کاربر مشخص نشده است</div>';
    return;
}

global $walletPlugin;

// دریافت تنظیمات
$minAmount = floatval($walletPlugin->getSetting('min_charge_amount', 10000));
$maxAmount = floatval($walletPlugin->getSetting('max_charge_amount', 10000000));
$currencySymbol = $walletPlugin->getSetting('currency_symbol', 'تومان');

// دریافت درگاه‌های فعال
$gateways = $walletPlugin->getActiveGateways();

// موجودی فعلی
$currentBalance = $walletPlugin->getUserBalance($userId);

// مبالغ پیش‌فرض
$defaultAmounts = [50000, 100000, 200000, 500000, 1000000];
?>

<div class="charge-form-widget central-widget" data-theme="<?php echo htmlspecialchars($theme); ?>">
    <form id="chargeForm" data-user-id="<?php echo htmlspecialchars($userId); ?>">
        <!-- نمایش موجودی فعلی -->
        <div class="current-balance-info mb-4">
            <div class="alert alert-info d-flex align-items-center">
                <i class="fas fa-info-circle me-2"></i>
                <div>
                    <strong>موجودی فعلی: </strong>
                    <span class="fw-bold text-primary">
                        <?php echo number_format($currentBalance) . ' ' . htmlspecialchars($currencySymbol); ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- انتخاب مبلغ -->
        <div class="amount-selection mb-4">
            <label class="form-label fw-bold">انتخاب مبلغ شارژ:</label>
            
            <!-- مبالغ پیش‌فرض -->
            <div class="quick-amounts mb-3">
                <div class="row g-2">
                    <?php foreach ($defaultAmounts as $amount): ?>
                        <?php if ($amount >= $minAmount && $amount <= $maxAmount): ?>
                        <div class="col-6 col-md-4">
                            <button type="button" class="btn btn-outline-primary w-100 quick-amount-btn" 
                                    data-amount="<?php echo $amount; ?>">
                                <?php echo number_format($amount); ?>
                            </button>
                        </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- مبلغ دلخواه -->
            <div class="custom-amount">
                <label for="amount" class="form-label">یا مبلغ دلخواه:</label>
                <div class="input-group">
                    <input type="number" class="form-control" id="amount" name="amount" 
                           min="<?php echo $minAmount; ?>" max="<?php echo $maxAmount; ?>" 
                           step="1000" placeholder="مبلغ را وارد کنید">
                    <span class="input-group-text"><?php echo htmlspecialchars($currencySymbol); ?></span>
                </div>
                <div class="form-text">
                    حداقل: <?php echo number_format($minAmount); ?> - 
                    حداکثر: <?php echo number_format($maxAmount); ?> <?php echo htmlspecialchars($currencySymbol); ?>
                </div>
            </div>
        </div>

        <!-- انتخاب درگاه پرداخت -->
        <?php if (!empty($gateways)): ?>
        <div class="gateway-selection mb-4">
            <label class="form-label fw-bold">روش پرداخت:</label>
            
            <div class="gateways-list">
                <?php foreach ($gateways as $gateway): ?>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="radio" name="gateway" 
                           id="gateway_<?php echo $gateway['name']; ?>" 
                           value="<?php echo htmlspecialchars($gateway['name']); ?>" 
                           <?php echo $gateway === reset($gateways) ? 'checked' : ''; ?>
                           onchange="toggleCurrencySelection()">
                    <label class="form-check-label d-flex align-items-center" 
                           for="gateway_<?php echo $gateway['name']; ?>">
                        <div class="gateway-info">
                            <div class="gateway-title fw-bold">
                                <?php echo htmlspecialchars($gateway['title']); ?>
                                <?php if ($gateway['name'] === 'nowpayments'): ?>
                                <span class="badge bg-warning text-dark ms-2">کریپتو</span>
                                <?php endif; ?>
                            </div>
                            <small class="text-muted">
                                <?php
                                switch ($gateway['name']) {
                                    case 'zarinpal':
                                        echo 'پرداخت امن با کارت‌های بانکی';
                                        break;
                                    case 'nowpayments':
                                        echo 'پرداخت با ارزهای دیجیتال (Bitcoin, USDT, Ethereum, ...)';
                                        break;
                                    default:
                                        echo 'درگاه پرداخت آنلاین';
                                }
                                ?>
                            </small>
                        </div>
                    </label>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        
        <!-- انتخاب ارز کریپتو -->
        <div class="crypto-currency-selection mb-4 d-none" id="cryptoCurrencySelection">
            <label class="form-label fw-bold">انتخاب ارز دیجیتال:</label>
            <div class="row">
                <div class="col-md-6">
                    <select class="form-select" id="cryptoCurrency" name="crypto_currency">
                        <option value="usdt">USDT (Tether) - پایدار</option>
                        <option value="usdttrx">USDT TRX - کارمزد کم</option>
                        <option value="btc">Bitcoin (BTC)</option>
                        <option value="eth">Ethereum (ETH)</option>
                        <option value="bnb">BNB (Binance Coin)</option>
                        <option value="trx">TRON (TRX)</option>
                        <option value="ltc">Litecoin (LTC)</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <div class="alert alert-info mb-0">
                        <small><strong>توصیه:</strong> USDT برای ثبات قیمت مناسب‌تر است</small>
                    </div>
                </div>
            </div>
        </div>
        <?php else: ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            هیچ درگاه پرداختی فعال نیست. لطفاً با مدیر سیستم تماس بگیرید.
        </div>
        <?php endif; ?>

        <!-- خلاصه پرداخت -->
        <div class="payment-summary mb-4 d-none">
            <div class="card bg-light">
                <div class="card-body">
                    <h6 class="card-title">خلاصه پرداخت:</h6>
                    <div class="row">
                        <div class="col-6">
                            <small class="text-muted">مبلغ شارژ:</small>
                            <div class="fw-bold" id="summaryAmount">-</div>
                        </div>
                        <div class="col-6">
                            <small class="text-muted">موجودی جدید:</small>
                            <div class="fw-bold text-success" id="summaryNewBalance">-</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- دکمه‌های عملیات -->
        <div class="form-actions d-flex gap-2">
            <?php if (!empty($gateways)): ?>
            <button type="submit" class="btn btn-success flex-grow-1">
                <i class="fas fa-credit-card me-2"></i>
                ادامه پرداخت
            </button>
            <?php endif; ?>
            <button type="button" class="btn btn-secondary" onclick="closeModal()">
                انصراف
            </button>
        </div>

        <!-- نوار پیشرفت -->
        <div class="progress mt-3 d-none" id="progressBar">
            <div class="progress-bar progress-bar-striped progress-bar-animated" 
                 role="progressbar" style="width: 0%"></div>
        </div>
    </form>
</div>

<style>
.charge-form-widget .quick-amount-btn {
    font-size: 0.9rem;
    padding: 0.5rem 0.25rem;
}

.charge-form-widget .quick-amount-btn.active {
    background-color: var(--bs-primary);
    color: white;
    border-color: var(--bs-primary);
}

.charge-form-widget .gateway-info {
    flex-grow: 1;
}

.charge-form-widget .form-check {
    padding: 0.75rem;
    border: 1px solid #dee2e6;
    border-radius: 0.375rem;
    transition: all 0.2s ease;
}

.charge-form-widget .form-check:hover {
    background-color: #f8f9fa;
}

.charge-form-widget .form-check-input:checked ~ .form-check-label {
    color: var(--bs-primary);
}

.charge-form-widget[data-theme="dark"] {
    background-color: #2d3748;
    color: #e2e8f0;
}

.charge-form-widget[data-theme="dark"] .form-check {
    border-color: #4a5568;
    background-color: #2d3748;
}

.charge-form-widget[data-theme="dark"] .form-check:hover {
    background-color: #4a5568;
}

.payment-summary .card {
    border: 1px solid #28a745;
}

/* انیمیشن */
.charge-form-widget .quick-amount-btn {
    transition: all 0.2s ease;
}

.charge-form-widget .quick-amount-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('chargeForm');
    const amountInput = document.getElementById('amount');
    const quickBtns = document.querySelectorAll('.quick-amount-btn');
    const summaryDiv = document.querySelector('.payment-summary');
    const summaryAmount = document.getElementById('summaryAmount');
    const summaryNewBalance = document.getElementById('summaryNewBalance');
    const currentBalance = <?php echo $currentBalance; ?>;
    const currencySymbol = '<?php echo addslashes($currencySymbol); ?>';

    // کلیک روی مبالغ پیش‌فرض
    quickBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            const amount = this.dataset.amount;
            
            // حذف کلاس active از همه دکمه‌ها
            quickBtns.forEach(b => b.classList.remove('active'));
            
            // اضافه کردن کلاس active
            this.classList.add('active');
            
            // تنظیم مقدار input
            amountInput.value = amount;
            
            // به‌روزرسانی خلاصه
            updateSummary(amount);
        });
    });

    // تغییر مبلغ دستی
    amountInput.addEventListener('input', function() {
        const amount = this.value;
        
        // حذف کلاس active از دکمه‌های پیش‌فرض
        quickBtns.forEach(btn => btn.classList.remove('active'));
        
        // به‌روزرسانی خلاصه
        if (amount) {
            updateSummary(amount);
        } else {
            summaryDiv.classList.add('d-none');
        }
    });

    // تابع به‌روزرسانی خلاصه
    function updateSummary(amount) {
        if (amount && amount > 0) {
            const newBalance = currentBalance + parseFloat(amount);
            
            summaryAmount.textContent = new Intl.NumberFormat('fa-IR').format(amount) + ' ' + currencySymbol;
            summaryNewBalance.textContent = new Intl.NumberFormat('fa-IR').format(newBalance) + ' ' + currencySymbol;
            
            summaryDiv.classList.remove('d-none');
        } else {
            summaryDiv.classList.add('d-none');
        }
    }

    // ارسال فرم
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const amount = parseFloat(amountInput.value);
        const gateway = document.querySelector('input[name="gateway"]:checked')?.value;
        const cryptoCurrency = document.getElementById('cryptoCurrency')?.value || 'usdt';
        
        // اعتبارسنجی
        if (!amount || amount < <?php echo $minAmount; ?> || amount > <?php echo $maxAmount; ?>) {
            showToast('مبلغ وارد شده نامعتبر است', 'error');
            return;
        }
        
        if (!gateway) {
            showToast('لطفاً روش پرداخت را انتخاب کنید', 'error');
            return;
        }

        // نمایش پیشرفت
        const submitBtn = form.querySelector('button[type="submit"]');
        const progressBar = document.getElementById('progressBar');
        const originalText = submitBtn.textContent;
        
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>در حال پردازش...';
        progressBar.classList.remove('d-none');
        
        // شبیه‌سازی پیشرفت
        let progress = 0;
        const progressInterval = setInterval(() => {
            progress += 10;
            progressBar.querySelector('.progress-bar').style.width = progress + '%';
            if (progress >= 90) clearInterval(progressInterval);
        }, 200);

        // انتخاب API بر اساس درگاه
        let apiEndpoint, requestData;
        
        if (gateway === 'nowpayments') {
            apiEndpoint = 'create-crypto-payment';
            requestData = {
                amount: amount,
                currency: cryptoCurrency,
                callback: '<?php echo addslashes($callback); ?>' || window.location.href
            };
        } else {
            apiEndpoint = 'create-payment';
            requestData = {
                amount: amount,
                gateway: gateway,
                callback: '<?php echo addslashes($callback); ?>' || window.location.href
            };
        }

        // ارسال درخواست
        callCentralAPI('wallet', apiEndpoint, requestData)
        .then(response => {
            clearInterval(progressInterval);
            progressBar.querySelector('.progress-bar').style.width = '100%';
            
            if (response.success) {
                if (gateway === 'nowpayments') {
                    // نمایش صفحه پرداخت کریپتو
                    showCryptoPaymentPage(response.data);
                } else {
                    // هدایت به درگاه پرداخت معمولی
                    window.location.href = response.data.payment_url;
                }
            } else {
                throw new Error(response.message || 'خطا در ایجاد پرداخت');
            }
        })
        .catch(error => {
            console.error('Payment creation error:', error);
            showToast(error.message || 'خطا در ایجاد پرداخت', 'error');
            
            // بازنشانی فرم
            submitBtn.disabled = false;
            submitBtn.textContent = originalText;
            progressBar.classList.add('d-none');
        });
    });
    
    // تابع نمایش انتخاب ارز کریپتو
    function toggleCurrencySelection() {
        const selectedGateway = document.querySelector('input[name="gateway"]:checked')?.value;
        const cryptoSelection = document.getElementById('cryptoCurrencySelection');
        
        if (selectedGateway === 'nowpayments') {
            cryptoSelection.classList.remove('d-none');
        } else {
            cryptoSelection.classList.add('d-none');
        }
    }
    
    // تابع نمایش صفحه پرداخت کریپتو
    function showCryptoPaymentPage(paymentData) {
        const modal = document.createElement('div');
        modal.className = 'modal fade show';
        modal.style.display = 'block';
        modal.innerHTML = `
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="fab fa-bitcoin me-2"></i>
                            پرداخت با ارز دیجیتال
                        </h5>
                        <button type="button" class="btn-close" onclick="closeModal()"></button>
                    </div>
                    <div class="modal-body text-center">
                        <div class="alert alert-info">
                            <strong>مبلغ قابل پرداخت:</strong> 
                            ${paymentData.pay_amount} ${paymentData.pay_currency?.toUpperCase()}
                        </div>
                        
                        ${paymentData.qr_code ? `
                        <div class="mb-4">
                            <img src="${paymentData.qr_code}" alt="QR Code" class="img-fluid" style="max-width: 200px;">
                            <p class="text-muted mt-2">QR کد را با کیف پول خود اسکن کنید</p>
                        </div>
                        ` : ''}
                        
                        <div class="mb-3">
                            <label class="form-label">آدرس کیف پول:</label>
                            <div class="input-group">
                                <input type="text" class="form-control" value="${paymentData.pay_address}" readonly>
                                <button class="btn btn-outline-secondary" onclick="copyToClipboard('${paymentData.pay_address}')">
                                    <i class="fas fa-copy"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="alert alert-warning">
                            <small>
                                <strong>توجه:</strong> دقیقاً همین مبلغ را ارسال کنید. 
                                پس از تایید تراکنش در بلاک‌چین، حساب شما شارژ خواهد شد.
                            </small>
                        </div>
                        
                        ${paymentData.payment_url ? `
                        <a href="${paymentData.payment_url}" target="_blank" class="btn btn-primary">
                            مشاهده در مرورگر
                        </a>
                        ` : ''}
                    </div>
                </div>
            </div>
        `;
        
        document.body.appendChild(modal);
    }
    
    // اجرای تابع در شروع
    toggleCurrencySelection();
});

// بستن مودال
function closeModal() {
    if (typeof window.parent !== 'undefined' && window.parent.closeModal) {
        window.parent.closeModal();
    } else {
        console.log('Close modal requested');
    }
}
</script>