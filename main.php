<?php
/**
 * افزونه کیف پول
 */

class WalletPlugin {
    private $db;
    private $pluginDir;
    
    public function __construct() {
        // اتصال به دیتابیس - فقط اگر کلاس Database موجود باشه
        try {
            if (class_exists('Database')) {
                $db = Database::getInstance();
                $this->db = $db->getConnection();
            } else {
                global $db;
                $this->db = $db;
            }
        } catch (Exception $e) {
            error_log("Wallet Plugin Database Error: " . $e->getMessage());
            $this->db = null;
        }
        
        $this->pluginDir = basename(dirname(__FILE__));
        
        // اضافه کردن منوی مدیریت
        if (function_exists('add_filter')) {
            add_filter('admin_menu_items', [$this, 'addAdminMenu']);
        } else {
            // اگر سیستم hook وجود نداره، مستقیم به متغیر global اضافه کن
            global $adminMenus;
            if (!isset($adminMenus)) {
                $adminMenus = [];
            }
            $adminMenus[] = [
                'title' => 'کیف پول',
                'icon' => 'fas fa-wallet',
                'url' => BASE_URL . '/plugins/' . $this->pluginDir . '/admin/',
                'permission' => 'manage_wallets',
                'submenu' => [
                    ['title' => 'داشبورد', 'url' => BASE_URL . '/plugins/' . $this->pluginDir . '/admin/'],
                    ['title' => 'تراکنش‌ها', 'url' => BASE_URL . '/plugins/' . $this->pluginDir . '/admin/transactions.php'],
                    ['title' => 'درگاه‌ها', 'url' => BASE_URL . '/plugins/' . $this->pluginDir . '/admin/gateways.php'],
                    ['title' => 'تنظیمات', 'url' => BASE_URL . '/plugins/' . $this->pluginDir . '/admin/settings.php']
                ]
            ];
        }
    }
    
    public function addAdminMenu($menuItems) {
        $menuItems[] = [
            'title' => 'کیف پول',
            'url' => BASE_URL . '/plugins/' . $this->pluginDir . '/admin/',
            'icon' => 'fas fa-wallet'
        ];
        
        return $menuItems;
    }
    
    /**
     * دریافت موجودی کاربر
     */
    public function getUserBalance($userId) {
        try {
            $stmt = $this->db->prepare("SELECT balance FROM wallets WHERE user_id = ?");
            $stmt->execute([$userId]);
            $result = $stmt->fetchColumn();
            
            return $result !== false ? $result : 0;
        } catch (Exception $e) {
            error_log("Wallet Error: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * ایجاد یا بروزرسانی کیف پول کاربر
     */
    public function createOrUpdateWallet($userId, $balance = 0) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO wallets (user_id, balance) 
                VALUES (?, ?) 
                ON DUPLICATE KEY UPDATE balance = VALUES(balance)
            ");
            return $stmt->execute([$userId, $balance]);
        } catch (Exception $e) {
            error_log("Wallet Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * اضافه کردن مبلغ به کیف پول
     */
    public function addToWallet($userId, $amount, $description = '', $gateway = null, $gatewayTransactionId = null) {
        try {
            $this->db->beginTransaction();
            
            // دریافت موجودی فعلی
            $currentBalance = $this->getUserBalance($userId);
            $newBalance = $currentBalance + $amount;
            
            // بروزرسانی موجودی
            $this->createOrUpdateWallet($userId, $newBalance);
            
            // ثبت تراکنش
            $stmt = $this->db->prepare("
                INSERT INTO transactions (user_id, type, amount, balance_before, balance_after, description, gateway, gateway_transaction_id, status) 
                VALUES (?, 'charge', ?, ?, ?, ?, ?, ?, 'completed')
            ");
            $stmt->execute([$userId, $amount, $currentBalance, $newBalance, $description, $gateway, $gatewayTransactionId]);
            
            $this->db->commit();
            
            // Hook برای اطلاع‌رسانی
            if (function_exists('do_action')) {
                do_action('wallet_charged', $userId, $amount, $newBalance);
            }
            
            return true;
        } catch (Exception $e) {
            $this->db->rollBack();
            error_log("Wallet Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * کسر مبلغ از کیف پول
     */
    public function deductFromWallet($userId, $amount, $description = '') {
        try {
            $currentBalance = $this->getUserBalance($userId);
            
            if ($currentBalance < $amount) {
                return false; // موجودی کافی نیست
            }
            
            $this->db->beginTransaction();
            
            $newBalance = $currentBalance - $amount;
            $this->createOrUpdateWallet($userId, $newBalance);
            
            // ثبت تراکنش
            $stmt = $this->db->prepare("
                INSERT INTO transactions (user_id, type, amount, balance_before, balance_after, description, status) 
                VALUES (?, 'payment', ?, ?, ?, ?, 'completed')
            ");
            $stmt->execute([$userId, $amount, $currentBalance, $newBalance, $description]);
            
            $this->db->commit();
            return true;
        } catch (Exception $e) {
            $this->db->rollBack();
            error_log("Wallet Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * دریافت تراکنش‌های کاربر
     */
    public function getUserTransactions($userId, $limit = 20, $offset = 0) {
        try {
            $stmt = $this->db->prepare("
                SELECT * FROM transactions 
                WHERE user_id = ? 
                ORDER BY created_at DESC 
                LIMIT ? OFFSET ?
            ");
            $stmt->execute([$userId, $limit, $offset]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Wallet Error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * دریافت تنظیمات کیف پول
     */
    public function getSetting($key, $default = null) {
        if (!$this->db) {
            return $default;
        }
        
        try {
            $stmt = $this->db->prepare("SELECT setting_value FROM wallet_settings WHERE setting_key = ?");
            $stmt->execute([$key]);
            $result = $stmt->fetchColumn();
            
            return $result !== false ? $result : $default;
        } catch (Exception $e) {
            error_log("Wallet Error: " . $e->getMessage());
            return $default;
        }
    }
    
    /**
     * تنظیم مقدار تنظیمات
     */
    public function setSetting($key, $value) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO wallet_settings (setting_key, setting_value) 
                VALUES (?, ?) 
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            return $stmt->execute([$key, $value]);
        } catch (Exception $e) {
            error_log("Wallet Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * دریافت درگاه‌های پرداخت فعال
     */
    public function getActiveGateways() {
        try {
            $stmt = $this->db->prepare("SELECT * FROM payment_gateways WHERE is_active = 1");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Wallet Error: " . $e->getMessage());
            return [];
        }
    }
}

// ایجاد نمونه افزونه
global $walletPlugin;
$walletPlugin = new WalletPlugin();

// توابع کمکی برای استفاده در سایر بخش‌ها
function getUserWalletBalance($userId) {
    global $walletPlugin;
    return $walletPlugin->getUserBalance($userId);
}

function addToUserWallet($userId, $amount, $description = '') {
    global $walletPlugin;
    return $walletPlugin->addToWallet($userId, $amount, $description);
}

function deductFromUserWallet($userId, $amount, $description = '') {
    global $walletPlugin;
    return $walletPlugin->deductFromWallet($userId, $amount, $description);
}