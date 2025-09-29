<?php
require_once '../config/config.php';
require_once '../config/paystack.php';

// Get payment reference from URL
$reference = sanitizeInput($_GET['reference'] ?? '');

if (empty($reference)) {
    redirect('/loanapp/dashboard/loans.php?error=invalid_reference');
    exit;
}

try {
    // Process payment callback
    $result = processPaymentCallback($reference);
    
    if ($result['success']) {
        if ($result['payment_status'] === 'success') {
            // Payment successful
            $_SESSION['payment_success'] = "Payment of " . formatCurrency($result['amount']) . " completed successfully!";
            redirect('/loanapp/dashboard/payment-success.php?reference=' . $reference);
        } else {
            // Payment failed
            $_SESSION['payment_error'] = "Payment verification failed. Please contact support if amount was debited.";
            redirect('/loanapp/dashboard/payment-failed.php?reference=' . $reference);
        }
    } else {
        // Error processing payment
        logActivity("Payment callback error: " . $result['message'], 'ERROR');
        $_SESSION['payment_error'] = $result['message'];
        redirect('/loanapp/dashboard/payment-failed.php?reference=' . $reference);
    }
    
} catch (Exception $e) {
    logActivity("Payment callback exception: " . $e->getMessage(), 'ERROR');
    $_SESSION['payment_error'] = "An error occurred while processing your payment. Please contact support.";
    redirect('/loanapp/dashboard/payment-failed.php?reference=' . $reference);
}
?>