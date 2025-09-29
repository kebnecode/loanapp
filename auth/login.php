<?php
require_once '../config/config.php';

// Redirect if already logged in
if (isLoggedIn()) {
    redirect('/loanapp/dashboard/');
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF token validation
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token. Please try again.';
    } else {
        $username = sanitizeInput($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $rememberMe = isset($_POST['remember_me']);

        // Basic validation
        if (empty($username)) {
            $errors[] = 'Username or email is required.';
        }
        
        if (empty($password)) {
            $errors[] = 'Password is required.';
        }

        // Check login attempts (simple rate limiting)
        $clientIP = $_SERVER['REMOTE_ADDR'];
        $loginAttemptKey = "login_attempts_{$clientIP}";
        $lockoutKey = "login_lockout_{$clientIP}";

        // Check if user is locked out
        if (isset($_SESSION[$lockoutKey]) && $_SESSION[$lockoutKey] > time()) {
            $remainingTime = ceil(($_SESSION[$lockoutKey] - time()) / 60);
            $errors[] = "Too many failed login attempts. Please try again in {$remainingTime} minutes.";
        } else {
            // Clear lockout if expired
            unset($_SESSION[$lockoutKey]);

            if (empty($errors)) {
                $db = getDB();
                
                // Find user by username or email
                $user = $db->fetchRow(
                    "SELECT id, username, email, password, first_name, last_name, role, status, email_verified 
                     FROM users 
                     WHERE (username = ? OR email = ?) AND status = 'active'",
                    [$username, $username]
                );

                if ($user && password_verify($password, $user['password'])) {
                    // Successful login
                    unset($_SESSION[$loginAttemptKey]); // Clear failed attempts
                    
                    // Set session variables
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['first_name'] = $user['first_name'];
                    $_SESSION['last_name'] = $user['last_name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['login_time'] = time();
                    
                    // Set remember me cookie if requested
                    if ($rememberMe) {
                        $token = bin2hex(random_bytes(32));
                        setcookie('remember_token', $token, time() + (30 * 24 * 60 * 60), '/'); // 30 days
                        
                        // Store token in database (you might want to create a remember_tokens table)
                        $db->execute(
                            "UPDATE users SET remember_token = ? WHERE id = ?",
                            [$token, $user['id']]
                        );
                    }
                    
                    // Log successful login
                    logActivity("User logged in: {$user['username']} from IP {$clientIP}");
                    
                    // Log to audit table
                    $db->insert(
                        "INSERT INTO audit_logs (user_id, action, ip_address, user_agent) 
                         VALUES (?, ?, ?, ?)",
                        [$user['id'], 'login', $clientIP, $_SERVER['HTTP_USER_AGENT'] ?? '']
                    );
                    
                    // Redirect to dashboard
                    $redirectUrl = $_SESSION['redirect_after_login'] ?? '/loanapp/dashboard/';
                    unset($_SESSION['redirect_after_login']);
                    redirect($redirectUrl);
                    
                } else {
                    // Failed login
                    $attempts = $_SESSION[$loginAttemptKey] ?? 0;
                    $attempts++;
                    $_SESSION[$loginAttemptKey] = $attempts;
                    
                    if ($attempts >= MAX_LOGIN_ATTEMPTS) {
                        $_SESSION[$lockoutKey] = time() + LOGIN_LOCKOUT_TIME;
                        $errors[] = 'Too many failed login attempts. Please try again in 15 minutes.';
                        logActivity("User locked out after {$attempts} failed attempts from IP {$clientIP}", 'WARNING');
                    } else {
                        $remainingAttempts = MAX_LOGIN_ATTEMPTS - $attempts;
                        $errors[] = "Invalid username or password. {$remainingAttempts} attempts remaining.";
                        logActivity("Failed login attempt for username: {$username} from IP {$clientIP}");
                    }
                }
            }
        }
    }
}

// Check for remember me cookie
if (isset($_COOKIE['remember_token']) && !isLoggedIn()) {
    $db = getDB();
    $user = $db->fetchRow(
        "SELECT id, username, email, first_name, last_name, role, status 
         FROM users 
         WHERE remember_token = ? AND status = 'active'",
        [$_COOKIE['remember_token']]
    );
    
    if ($user) {
        // Auto login
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['first_name'] = $user['first_name'];
        $_SESSION['last_name'] = $user['last_name'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['login_time'] = time();
        
        redirect('/loanapp/dashboard/');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= APP_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #3498db;
            --accent-color: #e74c3c;
            --success-color: #27ae60;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .login-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 0;
        }
        
        .login-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            backdrop-filter: blur(10px);
            overflow: hidden;
            max-width: 900px;
            width: 100%;
        }
        
        .login-left {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 3rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
            text-align: center;
        }
        
        .login-right {
            padding: 3rem;
        }
        
        .login-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }
        
        .form-floating {
            margin-bottom: 1.5rem;
        }
        
        .form-control:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 0.2rem rgba(52, 152, 219, 0.25);
        }
        
        .btn-login {
            background: linear-gradient(45deg, var(--secondary-color), #2980b9);
            border: none;
            padding: 15px;
            font-weight: 600;
            border-radius: 50px;
            color: white;
            width: 100%;
            transition: all 0.3s ease;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(52, 152, 219, 0.3);
            color: white;
        }
        
        .alert {
            border-radius: 15px;
            border: none;
            margin-bottom: 1.5rem;
        }
        
        .alert-danger {
            background: linear-gradient(45deg, #e74c3c, #c0392b);
            color: white;
        }
        
        .alert-success {
            background: linear-gradient(45deg, #27ae60, #2ecc71);
            color: white;
        }
        
        .feature-item {
            display: flex;
            align-items: center;
            margin-bottom: 1rem;
            padding: 1rem;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            transition: all 0.3s ease;
        }
        
        .feature-item:hover {
            background: rgba(255, 255, 255, 0.2);
            transform: translateX(10px);
        }
        
        .feature-icon {
            font-size: 2rem;
            margin-right: 1rem;
            color: #f1c40f;
        }
        
        .floating-animation {
            animation: floating 3s ease-in-out infinite;
        }
        
        @keyframes floating {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-10px); }
        }
        
        .social-login {
            border-top: 1px solid #dee2e6;
            padding-top: 1.5rem;
            margin-top: 1.5rem;
        }
        
        .btn-social {
            border: 1px solid #dee2e6;
            border-radius: 50px;
            padding: 10px 20px;
            margin: 5px;
            transition: all 0.3s ease;
        }
        
        .btn-social:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        
        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #6c757d;
            z-index: 10;
        }
        
        .input-group-password {
            position: relative;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="container">
            <div class="login-card animate__animated animate__fadeInUp">
                <div class="row g-0">
                    <!-- Left Side - Welcome -->
                    <div class="col-lg-5">
                        <div class="login-left">
                            <div class="floating-animation">
                                <i class="fas fa-coins fa-4x mb-4"></i>
                            </div>
                            <h2 class="login-title">Welcome Back!</h2>
                            <p class="mb-4">Access your loan dashboard and manage your finances securely.</p>
                            
                            <div class="feature-item animate__animated animate__fadeInLeft animate__delay-1s">
                                <div class="feature-icon">
                                    <i class="fas fa-shield-alt"></i>
                                </div>
                                <div>
                                    <h6 class="mb-0">Secure Platform</h6>
                                    <small>Bank-level security</small>
                                </div>
                            </div>
                            
                            <div class="feature-item animate__animated animate__fadeInLeft animate__delay-2s">
                                <div class="feature-icon">
                                    <i class="fas fa-chart-line"></i>
                                </div>
                                <div>
                                    <h6 class="mb-0">Track Progress</h6>
                                    <small>Monitor loan status</small>
                                </div>
                            </div>
                            
                            <div class="feature-item animate__animated animate__fadeInLeft animate__delay-3s">
                                <div class="feature-icon">
                                    <i class="fas fa-mobile-alt"></i>
                                </div>
                                <div>
                                    <h6 class="mb-0">Mobile Friendly</h6>
                                    <small>Access anywhere</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Right Side - Login Form -->
                    <div class="col-lg-7">
                        <div class="login-right">
                            <h3 class="mb-4"><i class="fas fa-sign-in-alt me-2"></i>Sign In</h3>
                            
                            <?php if (!empty($errors)): ?>
                                <div class="alert alert-danger animate__animated animate__shakeX">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    <ul class="mb-0">
                                        <?php foreach ($errors as $error): ?>
                                            <li><?= $error ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>

                            <?php if ($success): ?>
                                <div class="alert alert-success animate__animated animate__bounceIn">
                                    <i class="fas fa-check-circle me-2"></i>
                                    <?= $success ?>
                                </div>
                            <?php endif; ?>

                            <form method="POST" id="loginForm">
                                <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                                
                                <div class="form-floating">
                                    <input type="text" class="form-control" id="username" name="username" 
                                           value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required>
                                    <label for="username"><i class="fas fa-user me-2"></i>Username or Email</label>
                                </div>
                                
                                <div class="form-floating input-group-password">
                                    <input type="password" class="form-control" id="password" name="password" required>
                                    <label for="password"><i class="fas fa-lock me-2"></i>Password</label>
                                    <span class="password-toggle" onclick="togglePassword()">
                                        <i class="fas fa-eye" id="passwordToggleIcon"></i>
                                    </span>
                                </div>
                                
                                <div class="form-check mb-3">
                                    <input class="form-check-input" type="checkbox" id="remember_me" name="remember_me">
                                    <label class="form-check-label" for="remember_me">
                                        Remember me for 30 days
                                    </label>
                                </div>
                                
                                <button type="submit" class="btn btn-login">
                                    <i class="fas fa-sign-in-alt me-2"></i>Sign In
                                </button>
                            </form>
                            
                            <div class="text-center mt-3">
                                <a href="forgot-password.php" class="text-decoration-none">
                                    <i class="fas fa-key me-1"></i>Forgot Password?
                                </a>
                            </div>
                            
                            <!-- Social Login (Optional) -->
                            <div class="social-login text-center">
                                <p class="text-muted mb-3">Or continue with</p>
                                <div class="d-flex justify-content-center">
                                    <button class="btn btn-social btn-outline-primary" onclick="alert('Social login not implemented')">
                                        <i class="fab fa-google me-2"></i>Google
                                    </button>
                                    <button class="btn btn-social btn-outline-primary" onclick="alert('Social login not implemented')">
                                        <i class="fab fa-facebook me-2"></i>Facebook
                                    </button>
                                </div>
                            </div>
                            
                            <div class="text-center mt-4">
                                <p class="mb-2">Don't have an account? <a href="register.php" class="text-decoration-none fw-bold">Register here</a></p>
                                <a href="/loanapp/" class="text-decoration-none text-muted">
                                    <i class="fas fa-arrow-left me-2"></i>Back to Home
                                </a>
                            </div>
                            
                            <!-- Demo Credentials -->
                            <div class="card mt-4" style="background: #f8f9fa; border-radius: 10px;">
                                <div class="card-body text-center">
                                    <small class="text-muted">
                                        <strong>Demo Credentials:</strong><br>
                                        Admin: admin / admin123<br>
                                        User: demo@loanapp.com / demo123
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('passwordToggleIcon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }

        // Form validation
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const username = document.getElementById('username').value.trim();
            const password = document.getElementById('password').value;
            
            if (!username || !password) {
                e.preventDefault();
                alert('Please fill in all required fields.');
            }
        });

        // Auto-focus on username field
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('username').focus();
        });

        // Add loading state to button on submit
        document.getElementById('loginForm').addEventListener('submit', function() {
            const button = this.querySelector('button[type="submit"]');
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Signing In...';
            button.disabled = true;
        });

        // Demo credential fill
        function fillDemoCredentials(type) {
            if (type === 'admin') {
                document.getElementById('username').value = 'admin';
                document.getElementById('password').value = 'admin123';
            } else {
                document.getElementById('username').value = 'demo@loanapp.com';
                document.getElementById('password').value = 'demo123';
            }
        }
    </script>
</body>
</html>