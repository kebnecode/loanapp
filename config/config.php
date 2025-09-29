<?php
/**
 * Main Configuration File
 * Contains application constants and settings
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Error reporting (set to 0 in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Timezone
date_default_timezone_set('Africa/Lagos');

// Application constants
define('APP_NAME', 'LoanApp Pro');
define('APP_VERSION', '1.0.0');
define('APP_URL', 'http://localhost/loanapp');
define('ADMIN_EMAIL', 'admin@loanapp.com');

// File paths
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . '/uploads/');
define('LOGS_PATH', ROOT_PATH . '/logs/');

// Create necessary directories
if (!file_exists(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0755, true);
}
if (!file_exists(UPLOAD_PATH . 'documents/')) {
    mkdir(UPLOAD_PATH . 'documents/', 0755, true);
}
if (!file_exists(LOGS_PATH)) {
    mkdir(LOGS_PATH, 0755, true);
}

// Security settings
define('CSRF_TOKEN_NAME', 'csrf_token');
define('SESSION_TIMEOUT', 3600); // 1 hour
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900); // 15 minutes

// Loan settings
define('MIN_LOAN_AMOUNT', 5000);
define('MAX_LOAN_AMOUNT', 5000000);
define('DEFAULT_INTEREST_RATE', 15.0);
define('MAX_LOAN_DURATION', 84); // months
define('LATE_PAYMENT_FEE_PERCENTAGE', 5.0);

// File upload settings
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_FILE_TYPES', ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx']);

// Pagination
define('ITEMS_PER_PAGE', 10);

// Email settings
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', '');
define('SMTP_PASSWORD', '');
define('SMTP_ENCRYPTION', 'tls');

// Currency settings
define('CURRENCY_SYMBOL', '₦');
define('CURRENCY_CODE', 'NGN');

// User roles
define('ROLE_USER', 'user');
define('ROLE_ADMIN', 'admin');

// Loan statuses
define('LOAN_STATUS_PENDING', 'pending');
define('LOAN_STATUS_APPROVED', 'approved');
define('LOAN_STATUS_REJECTED', 'rejected');
define('LOAN_STATUS_ACTIVE', 'active');
define('LOAN_STATUS_COMPLETED', 'completed');
define('LOAN_STATUS_DEFAULTED', 'defaulted');

// Payment statuses
define('PAYMENT_STATUS_PENDING', 'pending');
define('PAYMENT_STATUS_COMPLETED', 'completed');
define('PAYMENT_STATUS_FAILED', 'failed');
define('PAYMENT_STATUS_REFUNDED', 'refunded');

/**
 * Generate CSRF token
 */
function generateCSRFToken() {
    if (!isset($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}

/**
 * Verify CSRF token
 */
function verifyCSRFToken($token) {
    return isset($_SESSION[CSRF_TOKEN_NAME]) && hash_equals($_SESSION[CSRF_TOKEN_NAME], $token);
}

/**
 * Sanitize input data
 */
function sanitizeInput($data) {
    if (is_array($data)) {
        return array_map('sanitizeInput', $data);
    }
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

/**
 * Format currency
 */
function formatCurrency($amount) {
    return CURRENCY_SYMBOL . number_format($amount, 2);
}

/**
 * Format date
 */
function formatDate($date, $format = 'Y-m-d H:i:s') {
    return date($format, strtotime($date));
}

/**
 * Generate unique reference number
 */
function generateReference($prefix = 'REF') {
    return $prefix . date('Ymd') . random_int(100000, 999999);
}

/**
 * Log activity
 */
function logActivity($message, $level = 'INFO') {
    $logFile = LOGS_PATH . 'app_' . date('Y-m-d') . '.log';
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[{$timestamp}] [{$level}] {$message}" . PHP_EOL;
    file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
}

/**
 * Redirect function
 */
function redirect($url, $statusCode = 302) {
    header('Location: ' . $url, true, $statusCode);
    exit();
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['username']);
}

/**
 * Check if user is admin
 */
function isAdmin() {
    return isLoggedIn() && isset($_SESSION['role']) && $_SESSION['role'] === ROLE_ADMIN;
}

/**
 * Require login
 */
function requireLogin() {
    if (!isLoggedIn()) {
        redirect('/loanapp/auth/login.php');
    }
}

/**
 * Require admin privileges
 */
function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        redirect('/loanapp/dashboard/');
    }
}

/**
 * Generate loan number
 */
function generateLoanNumber() {
    return 'LOAN' . date('Y') . random_int(100000, 999999);
}

/**
 * Calculate monthly payment
 */
function calculateMonthlyPayment($principal, $annualRate, $months) {
    $monthlyRate = $annualRate / 100 / 12;
    if ($monthlyRate == 0) {
        return $principal / $months;
    }
    return $principal * ($monthlyRate * pow(1 + $monthlyRate, $months)) / (pow(1 + $monthlyRate, $months) - 1);
}

/**
 * Send JSON response
 */
function sendJsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit();
}

// Include database configuration
require_once ROOT_PATH . '/config/database.php';

// Include security middleware
require_once ROOT_PATH . '/config/security.php';
?>