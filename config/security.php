<?php
/**
 * Security Middleware
 * Advanced security measures, input validation, and protection features
 */

class SecurityMiddleware {
    private static $rateLimitStore = [];
    
    /**
     * Initialize security measures
     */
    public static function initialize() {
        // Security headers
        self::setSecurityHeaders();
        
        // Session security
        self::secureSession();
        
        // Input sanitization
        self::sanitizeGlobalInputs();
        
        // Rate limiting check
        self::checkRateLimit();
        
        // SQL injection protection
        self::checkSQLInjection();
        
        // XSS protection
        self::checkXSS();
    }
    
    /**
     * Set security headers
     */
    private static function setSecurityHeaders() {
        // Prevent clickjacking
        header('X-Frame-Options: DENY');
        
        // XSS protection
        header('X-XSS-Protection: 1; mode=block');
        
        // MIME type sniffing protection
        header('X-Content-Type-Options: nosniff');
        
        // Referrer policy
        header('Referrer-Policy: strict-origin-when-cross-origin');
        
        // Content Security Policy
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; img-src 'self' data: https:; font-src 'self' https://cdnjs.cloudflare.com;");
        
        // HSTS (only in production)
        if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
    
    /**
     * Secure session configuration
     */
    private static function secureSession() {
        if (session_status() === PHP_SESSION_NONE) {
            // Secure session settings
            ini_set('session.cookie_httponly', 1);
            ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) ? 1 : 0);
            ini_set('session.cookie_samesite', 'Strict');
            ini_set('session.use_strict_mode', 1);
            ini_set('session.regenerate_id', 1);
            
            session_start();
            
            // Session hijacking protection
            if (!isset($_SESSION['user_agent'])) {
                $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
                $_SESSION['ip_address'] = self::getRealClientIP();
            } else {
                if ($_SESSION['user_agent'] !== ($_SERVER['HTTP_USER_AGENT'] ?? '') ||
                    $_SESSION['ip_address'] !== self::getRealClientIP()) {
                    session_destroy();
                    die('Security violation detected');
                }
            }
            
            // Session timeout
            if (isset($_SESSION['last_activity']) && 
                (time() - $_SESSION['last_activity'] > SESSION_TIMEOUT)) {
                session_destroy();
                redirect('/loanapp/auth/login.php?timeout=1');
            }
            $_SESSION['last_activity'] = time();
        }
    }
    
    /**
     * Sanitize global inputs
     */
    private static function sanitizeGlobalInputs() {
        $_GET = self::sanitizeArray($_GET);
        $_POST = self::sanitizeArray($_POST);
        $_COOKIE = self::sanitizeArray($_COOKIE);
    }
    
    /**
     * Sanitize array recursively
     */
    private static function sanitizeArray($data) {
        if (is_array($data)) {
            return array_map([self::class, 'sanitizeArray'], $data);
        }
        return self::sanitizeInput($data);
    }
    
    /**
     * Enhanced input sanitization
     */
    public static function sanitizeInput($input) {
        if ($input === null) return null;
        
        // Remove null bytes
        $input = str_replace(chr(0), '', $input);
        
        // Basic sanitization
        $input = trim($input);
        $input = stripslashes($input);
        
        return $input;
    }
    
    /**
     * Rate limiting
     */
    private static function checkRateLimit() {
        $clientIP = self::getRealClientIP();
        $currentTime = time();
        $window = 300; // 5 minutes
        $maxRequests = 100; // requests per window
        
        // Initialize if not exists
        if (!isset(self::$rateLimitStore[$clientIP])) {
            self::$rateLimitStore[$clientIP] = [
                'requests' => [],
                'blocked_until' => 0
            ];
        }
        
        $clientData = &self::$rateLimitStore[$clientIP];
        
        // Check if still blocked
        if ($clientData['blocked_until'] > $currentTime) {
            http_response_code(429);
            die('Rate limit exceeded. Please try again later.');
        }
        
        // Clean old requests
        $clientData['requests'] = array_filter(
            $clientData['requests'],
            fn($timestamp) => ($currentTime - $timestamp) < $window
        );
        
        // Add current request
        $clientData['requests'][] = $currentTime;
        
        // Check if limit exceeded
        if (count($clientData['requests']) > $maxRequests) {
            $clientData['blocked_until'] = $currentTime + $window;
            logActivity("Rate limit exceeded for IP: {$clientIP}", 'WARNING');
            http_response_code(429);
            die('Rate limit exceeded. Please try again later.');
        }
    }
    
    /**
     * SQL injection detection
     */
    private static function checkSQLInjection() {
        $patterns = [
            '/(\bunion\b|\bselect\b|\binsert\b|\bupdate\b|\bdelete\b|\bdrop\b)/i',
            '/(\bor\b|\band\b)\s*\d+\s*=\s*\d+/i',
            '/\'.*(\bor\b|\band\b).*\'/i',
            '/;\s*drop/i',
            '/\/\*.*\*\//i'
        ];
        
        $inputs = array_merge($_GET, $_POST);
        foreach ($inputs as $key => $value) {
            if (is_string($value)) {
                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, $value)) {
                        logActivity("SQL injection attempt detected: {$key} = {$value}", 'CRITICAL');
                        http_response_code(400);
                        die('Invalid request detected');
                    }
                }
            }
        }
    }
    
    /**
     * XSS detection
     */
    private static function checkXSS() {
        $patterns = [
            '/<script[^>]*>.*?<\/script>/is',
            '/javascript:/i',
            '/on\w+\s*=/i',
            '/<iframe[^>]*>.*?<\/iframe>/is',
            '/<object[^>]*>.*?<\/object>/is'
        ];
        
        $inputs = array_merge($_GET, $_POST);
        foreach ($inputs as $key => $value) {
            if (is_string($value)) {
                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, $value)) {
                        logActivity("XSS attempt detected: {$key} = {$value}", 'CRITICAL');
                        http_response_code(400);
                        die('Invalid content detected');
                    }
                }
            }
        }
    }
    
    /**
     * Get real client IP
     */
    public static function getRealClientIP() {
        $headers = [
            'HTTP_CF_CONNECTING_IP',
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR'
        ];
        
        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ips = explode(',', $_SERVER[$header]);
                $ip = trim($ips[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
    
    /**
     * Validate email format
     */
    public static function validateEmail($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
    
    /**
     * Validate phone number
     */
    public static function validatePhone($phone) {
        $phone = preg_replace('/[^\d+]/', '', $phone);
        return preg_match('/^(\+234|234|0)?[789]\d{9}$/', $phone);
    }
    
    /**
     * Strong password validation
     */
    public static function validatePassword($password) {
        $errors = [];
        
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long';
        }
        
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Password must contain at least one uppercase letter';
        }
        
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = 'Password must contain at least one lowercase letter';
        }
        
        if (!preg_match('/\d/', $password)) {
            $errors[] = 'Password must contain at least one number';
        }
        
        if (!preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) {
            $errors[] = 'Password must contain at least one special character';
        }
        
        return empty($errors) ? true : $errors;
    }
    
    /**
     * Validate loan amount
     */
    public static function validateLoanAmount($amount) {
        $amount = floatval($amount);
        
        if ($amount < MIN_LOAN_AMOUNT) {
            return "Minimum loan amount is " . formatCurrency(MIN_LOAN_AMOUNT);
        }
        
        if ($amount > MAX_LOAN_AMOUNT) {
            return "Maximum loan amount is " . formatCurrency(MAX_LOAN_AMOUNT);
        }
        
        return true;
    }
    
    /**
     * File upload validation
     */
    public static function validateFileUpload($file, $allowedTypes = null) {
        $allowedTypes = $allowedTypes ?: ALLOWED_FILE_TYPES;
        $maxSize = MAX_FILE_SIZE;
        
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return 'File upload failed';
        }
        
        if ($file['size'] > $maxSize) {
            return 'File size exceeds maximum limit of ' . number_format($maxSize / 1024 / 1024, 1) . 'MB';
        }
        
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, $allowedTypes)) {
            return 'File type not allowed. Allowed types: ' . implode(', ', $allowedTypes);
        }
        
        // Check MIME type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        $allowedMimes = [
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        ];
        
        if (!isset($allowedMimes[$extension]) || $mimeType !== $allowedMimes[$extension]) {
            return 'Invalid file type detected';
        }
        
        return true;
    }
    
    /**
     * Generate secure filename
     */
    public static function generateSecureFilename($originalName) {
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $basename = pathinfo($originalName, PATHINFO_FILENAME);
        $basename = preg_replace('/[^a-zA-Z0-9-_]/', '', $basename);
        $basename = substr($basename, 0, 50);
        
        return $basename . '_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
    }
    
    /**
     * Check if request is from admin IP (optional whitelist)
     */
    public static function checkAdminIP() {
        $adminIPs = [
            '127.0.0.1',
            '::1',
            // Add more admin IPs as needed
        ];
        
        $clientIP = self::getRealClientIP();
        return in_array($clientIP, $adminIPs);
    }
    
    /**
     * Log security events
     */
    public static function logSecurityEvent($event, $level = 'INFO') {
        $ip = self::getRealClientIP();
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $userId = $_SESSION['user_id'] ?? 0;
        
        $message = "Security Event: {$event} | IP: {$ip} | User: {$userId} | UA: {$userAgent}";
        logActivity($message, $level);
        
        // Log to security log file
        $securityLog = LOGS_PATH . 'security_' . date('Y-m-d') . '.log';
        $timestamp = date('Y-m-d H:i:s');
        $logEntry = "[{$timestamp}] [{$level}] {$message}" . PHP_EOL;
        file_put_contents($securityLog, $logEntry, FILE_APPEND | LOCK_EX);
    }
    
    /**
     * Enhanced CSRF token validation
     */
    public static function validateCSRFToken($token, $action = 'default') {
        if (empty($token) || !isset($_SESSION[CSRF_TOKEN_NAME])) {
            self::logSecurityEvent("CSRF token missing for action: {$action}", 'WARNING');
            return false;
        }
        
        $isValid = hash_equals($_SESSION[CSRF_TOKEN_NAME], $token);
        
        if (!$isValid) {
            self::logSecurityEvent("CSRF token mismatch for action: {$action}", 'WARNING');
        }
        
        return $isValid;
    }
    
    /**
     * Check for brute force attacks
     */
    public static function checkBruteForce($identifier, $maxAttempts = 5, $timeWindow = 900) {
        $db = getDB();
        
        $attempts = $db->fetchRow(
            "SELECT COUNT(*) as count FROM audit_logs 
             WHERE action LIKE 'failed_login%' 
             AND (ip_address = ? OR user_id = ?) 
             AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)",
            [self::getRealClientIP(), $identifier, $timeWindow]
        );
        
        return $attempts['count'] >= $maxAttempts;
    }
    
    /**
     * Clean expired rate limit data
     */
    public static function cleanRateLimitData() {
        $currentTime = time();
        foreach (self::$rateLimitStore as $ip => $data) {
            if ($data['blocked_until'] < $currentTime && 
                empty(array_filter($data['requests'], fn($t) => ($currentTime - $t) < 300))) {
                unset(self::$rateLimitStore[$ip]);
            }
        }
    }
}

/**
 * Enhanced validation functions
 */

function validateRequired($value, $fieldName) {
    if (empty(trim($value))) {
        return "{$fieldName} is required";
    }
    return true;
}

function validateLength($value, $min, $max, $fieldName) {
    $length = strlen(trim($value));
    if ($length < $min) {
        return "{$fieldName} must be at least {$min} characters long";
    }
    if ($length > $max) {
        return "{$fieldName} must not exceed {$max} characters";
    }
    return true;
}

function validateNumeric($value, $fieldName, $min = null, $max = null) {
    if (!is_numeric($value)) {
        return "{$fieldName} must be a valid number";
    }
    
    $value = floatval($value);
    if ($min !== null && $value < $min) {
        return "{$fieldName} must be at least {$min}";
    }
    if ($max !== null && $value > $max) {
        return "{$fieldName} must not exceed {$max}";
    }
    
    return true;
}

function validateDate($value, $fieldName, $format = 'Y-m-d') {
    $date = DateTime::createFromFormat($format, $value);
    if (!$date || $date->format($format) !== $value) {
        return "{$fieldName} must be a valid date in format {$format}";
    }
    return true;
}

function validateEnum($value, $allowedValues, $fieldName) {
    if (!in_array($value, $allowedValues)) {
        return "{$fieldName} must be one of: " . implode(', ', $allowedValues);
    }
    return true;
}

// Initialize security middleware on every request
SecurityMiddleware::initialize();
?>