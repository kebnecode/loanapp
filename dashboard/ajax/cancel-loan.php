<?php
require_once '../../config/config.php';

// Ensure user is logged in
if (!isLoggedIn()) {
    sendJsonResponse(['success' => false, 'message' => 'Unauthorized'], 401);
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['loan_id'])) {
    sendJsonResponse(['success' => false, 'message' => 'Invalid request'], 400);
}

$loanId = intval($input['loan_id']);
$userId = $_SESSION['user_id'];

try {
    $db = getDB();
    
    // Get loan details (only pending loans can be cancelled)
    $loan = $db->fetchRow(
        "SELECT id, loan_number, status FROM loans 
         WHERE id = ? AND user_id = ? AND status = 'pending'",
        [$loanId, $userId]
    );
    
    if (!$loan) {
        sendJsonResponse(['success' => false, 'message' => 'Loan not found or cannot be cancelled'], 404);
    }
    
    $db->beginTransaction();
    
    // Update loan status to cancelled (we'll use rejected for now as cancelled isn't in our enum)
    $db->update(
        "UPDATE loans SET status = 'rejected', rejection_reason = 'Cancelled by user' WHERE id = ?",
        [$loanId]
    );
    
    // Create notification
    $db->insert(
        "INSERT INTO notifications (user_id, title, message, type, related_loan_id) 
         VALUES (?, ?, ?, ?, ?)",
        [
            $userId,
            'Loan Application Cancelled',
            "Your loan application #{$loan['loan_number']} has been cancelled successfully.",
            'info',
            $loanId
        ]
    );
    
    $db->commit();
    
    // Log the action
    logActivity("User cancelled loan application: #{$loan['loan_number']}");
    
    sendJsonResponse(['success' => true, 'message' => 'Loan application cancelled successfully']);
    
} catch (Exception $e) {
    $db->rollback();
    logActivity("Error cancelling loan application: " . $e->getMessage(), 'ERROR');
    sendJsonResponse(['success' => false, 'message' => 'Server error'], 500);
}
?>