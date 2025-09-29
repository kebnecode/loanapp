<?php
/**
 * Paystack Payment Gateway Configuration and Integration
 */

class PaystackAPI {
    private $publicKey;
    private $secretKey;
    private $baseUrl = 'https://api.paystack.co';
    
    public function __construct($publicKey = null, $secretKey = null) {
        $this->publicKey = $publicKey ?: $this->getSettingValue('paystack_public_key');
        $this->secretKey = $secretKey ?: $this->getSettingValue('paystack_secret_key');
    }
    
    /**
     * Get setting value from database
     */
    private function getSettingValue($key) {
        $db = getDB();
        $result = $db->fetchRow(
            "SELECT setting_value FROM system_settings WHERE setting_key = ?",
            [$key]
        );
        return $result ? $result['setting_value'] : '';
    }
    
    /**
     * Initialize payment transaction
     */
    public function initializeTransaction($email, $amount, $reference = null, $callbackUrl = null, $metadata = []) {
        $reference = $reference ?: generateReference('PAY');
        
        $data = [
            'email' => $email,
            'amount' => $amount * 100, // Convert to kobo
            'reference' => $reference,
            'currency' => CURRENCY_CODE,
            'metadata' => $metadata
        ];
        
        if ($callbackUrl) {
            $data['callback_url'] = $callbackUrl;
        }
        
        $response = $this->makeRequest('POST', '/transaction/initialize', $data);
        
        if ($response && $response['status']) {
            return [
                'success' => true,
                'reference' => $reference,
                'authorization_url' => $response['data']['authorization_url'],
                'access_code' => $response['data']['access_code']
            ];
        }
        
        return [
            'success' => false,
            'message' => $response['message'] ?? 'Payment initialization failed'
        ];
    }
    
    /**
     * Verify payment transaction
     */
    public function verifyTransaction($reference) {
        $response = $this->makeRequest('GET', "/transaction/verify/{$reference}");
        
        if ($response && $response['status']) {
            $data = $response['data'];
            return [
                'success' => true,
                'reference' => $data['reference'],
                'amount' => $data['amount'] / 100, // Convert from kobo
                'status' => $data['status'],
                'gateway_response' => $data['gateway_response'],
                'paid_at' => $data['paid_at'],
                'customer' => $data['customer'],
                'authorization' => $data['authorization'] ?? null
            ];
        }
        
        return [
            'success' => false,
            'message' => $response['message'] ?? 'Transaction verification failed'
        ];
    }
    
    /**
     * Get transaction details
     */
    public function getTransaction($transactionId) {
        $response = $this->makeRequest('GET', "/transaction/{$transactionId}");
        
        if ($response && $response['status']) {
            return [
                'success' => true,
                'data' => $response['data']
            ];
        }
        
        return [
            'success' => false,
            'message' => $response['message'] ?? 'Failed to get transaction details'
        ];
    }
    
    /**
     * List transactions
     */
    public function listTransactions($page = 1, $perPage = 50, $customer = null, $status = null) {
        $params = [
            'page' => $page,
            'perPage' => $perPage
        ];
        
        if ($customer) {
            $params['customer'] = $customer;
        }
        
        if ($status) {
            $params['status'] = $status;
        }
        
        $queryString = http_build_query($params);
        $response = $this->makeRequest('GET', "/transaction?{$queryString}");
        
        if ($response && $response['status']) {
            return [
                'success' => true,
                'data' => $response['data'],
                'meta' => $response['meta'] ?? []
            ];
        }
        
        return [
            'success' => false,
            'message' => $response['message'] ?? 'Failed to list transactions'
        ];
    }
    
    /**
     * Create customer
     */
    public function createCustomer($email, $firstName, $lastName, $phone = null) {
        $data = [
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName
        ];
        
        if ($phone) {
            $data['phone'] = $phone;
        }
        
        $response = $this->makeRequest('POST', '/customer', $data);
        
        if ($response && $response['status']) {
            return [
                'success' => true,
                'customer_code' => $response['data']['customer_code'],
                'data' => $response['data']
            ];
        }
        
        return [
            'success' => false,
            'message' => $response['message'] ?? 'Customer creation failed'
        ];
    }
    
    /**
     * Refund transaction
     */
    public function refundTransaction($reference, $amount = null) {
        $data = [
            'transaction' => $reference
        ];
        
        if ($amount) {
            $data['amount'] = $amount * 100; // Convert to kobo
        }
        
        $response = $this->makeRequest('POST', '/refund', $data);
        
        if ($response && $response['status']) {
            return [
                'success' => true,
                'data' => $response['data']
            ];
        }
        
        return [
            'success' => false,
            'message' => $response['message'] ?? 'Refund failed'
        ];
    }
    
    /**
     * Make HTTP request to Paystack API
     */
    private function makeRequest($method, $endpoint, $data = null) {
        $url = $this->baseUrl . $endpoint;
        
        $headers = [
            'Authorization: Bearer ' . $this->secretKey,
            'Content-Type: application/json',
            'Cache-Control: no-cache'
        ];
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_TIMEOUT => 30
        ]);
        
        if ($data && in_array($method, ['POST', 'PUT', 'PATCH'])) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            logActivity("Paystack API Error: {$error}", 'ERROR');
            return false;
        }
        
        $decodedResponse = json_decode($response, true);
        
        if ($httpCode >= 400) {
            $errorMessage = $decodedResponse['message'] ?? 'HTTP Error ' . $httpCode;
            logActivity("Paystack API HTTP Error {$httpCode}: {$errorMessage}", 'ERROR');
        }
        
        return $decodedResponse;
    }
    
    /**
     * Get public key for frontend integration
     */
    public function getPublicKey() {
        return $this->publicKey;
    }
    
    /**
     * Validate webhook signature
     */
    public function validateWebhookSignature($payload, $signature) {
        $computedSignature = hash_hmac('sha512', $payload, $this->secretKey);
        return hash_equals($signature, $computedSignature);
    }
}

/**
 * Payment helper functions
 */

/**
 * Initialize payment for loan
 */
function initializeLoanPayment($loanId, $amount, $userId, $paymentType = 'monthly_payment') {
    $db = getDB();
    
    // Get loan and user details
    $loan = $db->fetchRow(
        "SELECT l.*, u.email, u.first_name, u.last_name 
         FROM loans l 
         JOIN users u ON l.user_id = u.id 
         WHERE l.id = ? AND l.user_id = ?",
        [$loanId, $userId]
    );
    
    if (!$loan) {
        return ['success' => false, 'message' => 'Loan not found'];
    }
    
    $paystack = new PaystackAPI();
    $reference = generateReference('LOAN');
    
    // Create payment record
    $paymentId = $db->insert(
        "INSERT INTO payments (loan_id, user_id, payment_reference, amount, payment_type, payment_status) 
         VALUES (?, ?, ?, ?, ?, ?)",
        [$loanId, $userId, $reference, $amount, $paymentType, PAYMENT_STATUS_PENDING]
    );
    
    $metadata = [
        'loan_id' => $loanId,
        'payment_id' => $paymentId,
        'payment_type' => $paymentType,
        'user_id' => $userId
    ];
    
    $callbackUrl = APP_URL . '/payments/callback.php';
    
    $result = $paystack->initializeTransaction(
        $loan['email'],
        $amount,
        $reference,
        $callbackUrl,
        $metadata
    );
    
    if ($result['success']) {
        return [
            'success' => true,
            'payment_id' => $paymentId,
            'reference' => $reference,
            'authorization_url' => $result['authorization_url']
        ];
    }
    
    return $result;
}

/**
 * Process payment callback
 */
function processPaymentCallback($reference) {
    $db = getDB();
    $paystack = new PaystackAPI();
    
    // Verify transaction
    $verification = $paystack->verifyTransaction($reference);
    
    if (!$verification['success']) {
        return ['success' => false, 'message' => 'Payment verification failed'];
    }
    
    // Get payment record
    $payment = $db->fetchRow(
        "SELECT * FROM payments WHERE payment_reference = ?",
        [$reference]
    );
    
    if (!$payment) {
        return ['success' => false, 'message' => 'Payment record not found'];
    }
    
    $db->beginTransaction();
    
    try {
        // Update payment status
        $db->update(
            "UPDATE payments SET 
             payment_status = ?, 
             paystack_reference = ?, 
             paystack_response = ?,
             payment_date = NOW()
             WHERE payment_reference = ?",
            [
                $verification['status'] === 'success' ? PAYMENT_STATUS_COMPLETED : PAYMENT_STATUS_FAILED,
                $verification['reference'],
                json_encode($verification),
                $reference
            ]
        );
        
        if ($verification['status'] === 'success') {
            // Update loan balance
            $db->update(
                "UPDATE loans SET 
                 balance_remaining = balance_remaining - ?,
                 payments_made = payments_made + 1,
                 next_payment_date = DATE_ADD(next_payment_date, INTERVAL 1 MONTH)
                 WHERE id = ?",
                [$payment['amount'], $payment['loan_id']]
            );
            
            // Check if loan is fully paid
            $loan = $db->fetchRow(
                "SELECT balance_remaining FROM loans WHERE id = ?",
                [$payment['loan_id']]
            );
            
            if ($loan['balance_remaining'] <= 0) {
                $db->update(
                    "UPDATE loans SET status = ? WHERE id = ?",
                    [LOAN_STATUS_COMPLETED, $payment['loan_id']]
                );
            }
            
            // Create notification
            $db->insert(
                "INSERT INTO notifications (user_id, title, message, type, related_loan_id) 
                 VALUES (?, ?, ?, ?, ?)",
                [
                    $payment['user_id'],
                    'Payment Successful',
                    'Your payment of ' . formatCurrency($payment['amount']) . ' has been processed successfully.',
                    'success',
                    $payment['loan_id']
                ]
            );
        }
        
        $db->commit();
        
        return [
            'success' => true,
            'payment_status' => $verification['status'],
            'amount' => $verification['amount']
        ];
        
    } catch (Exception $e) {
        $db->rollback();
        logActivity("Payment processing error: " . $e->getMessage(), 'ERROR');
        return ['success' => false, 'message' => 'Payment processing failed'];
    }
}
?>