<?php
require_once 'config/config.php';

// Redirect if already logged in
if (isLoggedIn()) {
    redirect('/loanapp/dashboard/');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> - Welcome</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #3498db;
            --accent-color: #e74c3c;
            --success-color: #27ae60;
            --warning-color: #f39c12;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .hero-section {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 0;
        }
        
        .hero-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            backdrop-filter: blur(10px);
            overflow: hidden;
            max-width: 1200px;
            width: 100%;
        }
        
        .hero-content {
            padding: 3rem;
        }
        
        .hero-title {
            font-size: 3.5rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 1rem;
        }
        
        .hero-subtitle {
            font-size: 1.3rem;
            color: #6c757d;
            margin-bottom: 2rem;
        }
        
        .feature-card {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            text-align: center;
            margin-bottom: 1.5rem;
            transition: all 0.3s ease;
        }
        
        .feature-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.15);
        }
        
        .feature-icon {
            font-size: 3rem;
            color: var(--secondary-color);
            margin-bottom: 1rem;
        }
        
        .btn-hero {
            padding: 15px 30px;
            font-size: 1.1rem;
            font-weight: 600;
            border-radius: 50px;
            border: none;
            transition: all 0.3s ease;
            margin: 0.5rem;
        }
        
        .btn-primary-hero {
            background: linear-gradient(45deg, var(--secondary-color), #2980b9);
            color: white;
        }
        
        .btn-primary-hero:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(52, 152, 219, 0.3);
        }
        
        .btn-outline-hero {
            background: transparent;
            border: 2px solid var(--primary-color);
            color: var(--primary-color);
        }
        
        .btn-outline-hero:hover {
            background: var(--primary-color);
            color: white;
            transform: translateY(-2px);
        }
        
        .stats-section {
            background: var(--primary-color);
            color: white;
            padding: 2rem 0;
        }
        
        .stat-item {
            text-align: center;
            margin-bottom: 1rem;
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--secondary-color);
        }
        
        .floating-animation {
            animation: floating 3s ease-in-out infinite;
        }
        
        @keyframes floating {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-10px); }
        }
        
        .pulse-animation {
            animation: pulse 2s infinite;
        }
    </style>
</head>
<body>
    <div class="hero-section">
        <div class="container">
            <div class="hero-card animate__animated animate__fadeInUp">
                <div class="row g-0">
                    <div class="col-lg-6">
                        <div class="hero-content">
                            <h1 class="hero-title animate__animated animate__fadeInLeft">
                                <i class="fas fa-coins text-warning"></i>
                                <?= APP_NAME ?>
                            </h1>
                            <p class="hero-subtitle animate__animated animate__fadeInLeft animate__delay-1s">
                                Your trusted partner for quick, secure, and affordable loans. 
                                Get approved in minutes and manage your finances with ease.
                            </p>
                            
                            <div class="d-flex flex-wrap animate__animated animate__fadeInUp animate__delay-2s">
                                <a href="/loanapp/auth/login.php" class="btn btn-primary-hero">
                                    <i class="fas fa-sign-in-alt me-2"></i>Login
                                </a>
                                <a href="/loanapp/auth/register.php" class="btn btn-outline-hero">
                                    <i class="fas fa-user-plus me-2"></i>Register Now
                                </a>
                            </div>
                            
                            <div class="row mt-4">
                                <div class="col-md-4">
                                    <div class="stat-item">
                                        <div class="stat-number">50K+</div>
                                        <div>Happy Customers</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="stat-item">
                                        <div class="stat-number"><?= formatCurrency(500000000) ?></div>
                                        <div>Loans Disbursed</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="stat-item">
                                        <div class="stat-number">99.8%</div>
                                        <div>Satisfaction Rate</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-6">
                        <div class="hero-content">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="feature-card animate__animated animate__fadeInRight animate__delay-1s floating-animation">
                                        <div class="feature-icon">
                                            <i class="fas fa-bolt"></i>
                                        </div>
                                        <h5>Quick Approval</h5>
                                        <p class="text-muted">Get approved in minutes with our streamlined process</p>
                                    </div>
                                </div>
                                
                                <div class="col-md-6">
                                    <div class="feature-card animate__animated animate__fadeInRight animate__delay-2s floating-animation" style="animation-delay: 1s;">
                                        <div class="feature-icon">
                                            <i class="fas fa-shield-alt"></i>
                                        </div>
                                        <h5>Secure Platform</h5>
                                        <p class="text-muted">Bank-level security for all your transactions</p>
                                    </div>
                                </div>
                                
                                <div class="col-md-6">
                                    <div class="feature-card animate__animated animate__fadeInRight animate__delay-3s floating-animation" style="animation-delay: 2s;">
                                        <div class="feature-icon">
                                            <i class="fas fa-percent"></i>
                                        </div>
                                        <h5>Low Interest</h5>
                                        <p class="text-muted">Competitive rates starting from <?= DEFAULT_INTEREST_RATE ?>% annually</p>
                                    </div>
                                </div>
                                
                                <div class="col-md-6">
                                    <div class="feature-card animate__animated animate__fadeInRight animate__delay-4s floating-animation" style="animation-delay: 3s;">
                                        <div class="feature-icon">
                                            <i class="fas fa-mobile-alt"></i>
                                        </div>
                                        <h5>Mobile Friendly</h5>
                                        <p class="text-muted">Manage your loans anywhere, anytime</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Quick Info Section -->
            <div class="row mt-5 animate__animated animate__fadeInUp animate__delay-3s">
                <div class="col-lg-3 col-md-6 text-center text-white mb-3">
                    <div class="pulse-animation">
                        <i class="fas fa-clock fa-3x mb-2"></i>
                        <h5>24/7 Support</h5>
                        <p>Round the clock customer service</p>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6 text-center text-white mb-3">
                    <div class="pulse-animation" style="animation-delay: 0.5s;">
                        <i class="fas fa-calculator fa-3x mb-2"></i>
                        <h5>Loan Calculator</h5>
                        <p>Calculate your monthly payments</p>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6 text-center text-white mb-3">
                    <div class="pulse-animation" style="animation-delay: 1s;">
                        <i class="fas fa-chart-line fa-3x mb-2"></i>
                        <h5>Track Progress</h5>
                        <p>Monitor your loan status in real-time</p>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6 text-center text-white mb-3">
                    <div class="pulse-animation" style="animation-delay: 1.5s;">
                        <i class="fas fa-credit-card fa-3x mb-2"></i>
                        <h5>Easy Payments</h5>
                        <p>Multiple payment options available</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Add smooth scrolling and animations
        document.addEventListener('DOMContentLoaded', function() {
            // Animate counters
            const counters = document.querySelectorAll('.stat-number');
            counters.forEach(counter => {
                const target = counter.innerText;
                let count = 0;
                const increment = target / 100;
                
                const updateCounter = () => {
                    if (count < target) {
                        counter.innerText = Math.ceil(count);
                        count += increment;
                        setTimeout(updateCounter, 20);
                    } else {
                        counter.innerText = target;
                    }
                };
                
                // Start animation when element is in view
                const observer = new IntersectionObserver((entries) => {
                    if (entries[0].isIntersecting) {
                        updateCounter();
                        observer.disconnect();
                    }
                });
                observer.observe(counter);
            });
        });
    </script>
</body>
</html>