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

if (!$input || !isset($input['notification_id'])) {
    sendJsonResponse(['success' => false, 'message' => 'Invalid request'], 400);
}

$notificationId = intval($input['notification_id']);
$userId = $_SESSION['user_id'];

try {
    $db = getDB();
    
    // Update notification as read (only if it belongs to the current user)
    $affected = $db->update(
        "UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?",
        [$notificationId, $userId]
    );
    
    if ($affected > 0) {
        // Log the action
        logActivity("User marked notification {$notificationId} as read");
        
        sendJsonResponse(['success' => true, 'message' => 'Notification marked as read']);
    } else {
        sendJsonResponse(['success' => false, 'message' => 'Notification not found'], 404);
    }
    
} catch (Exception $e) {
    logActivity("Error marking notification as read: " . $e->getMessage(), 'ERROR');
    sendJsonResponse(['success' => false, 'message' => 'Server error'], 500);
}
?>