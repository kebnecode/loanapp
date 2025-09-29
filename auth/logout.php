<?php
require_once '../config/config.php';

// Ensure user is logged in
requireLogin();

// Log the logout
$userId = $_SESSION['user_id'];
$username = $_SESSION['username'];
$clientIP = $_SERVER['REMOTE_ADDR'];

logActivity("User logged out: {$username} from IP {$clientIP}");

// Log to audit table
$db = getDB();
$db->insert(
    "INSERT INTO audit_logs (user_id, action, ip_address, user_agent) 
     VALUES (?, ?, ?, ?)",
    [$userId, 'logout', $clientIP, $_SERVER['HTTP_USER_AGENT'] ?? '']
);

// Clear remember me cookie
if (isset($_COOKIE['remember_token'])) {
    setcookie('remember_token', '', time() - 3600, '/');
    
    // Clear token from database
    $db->execute(
        "UPDATE users SET remember_token = NULL WHERE id = ?",
        [$userId]
    );
}

// Destroy session
session_destroy();

// Redirect to login page with success message
session_start();
$_SESSION['logout_success'] = 'You have been successfully logged out.';
redirect('/loanapp/auth/login.php');
?>