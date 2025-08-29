<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Database connection
// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "u736339932_sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}

$conn->set_charset("utf8mb4");

$user_id = (int)$_SESSION['user_id'];

// Handle POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loan_id = isset($_POST['loan_id']) ? (int)$_POST['loan_id'] : 0;
    $loan_type = isset($_POST['loan_type']) ? trim($_POST['loan_type']) : '';

    if ($loan_id <= 0 || !in_array($loan_type, ['short_term', 'long_term'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid loan ID or loan type']);
        exit();
    }

    // Determine the payment and loan tables
    $payment_table = $loan_type == 'short_term' ? 'short_term_loan_payments' : 'long_term_loan_payments';
    $loan_table = $loan_type == 'short_term' ? 'short_term_loan' : 'long_term_loan';

    // Fetch payment history with permission check
    $sql = "SELECT p.payment_amount, p.payment_date, p.created_at 
            FROM $payment_table p 
            JOIN $loan_table l ON p.loan_id = l.id 
            JOIN groups g ON p.group_id = g.id 
            WHERE p.loan_id = ? AND g.created_by = ? 
            ORDER BY p.payment_date DESC";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to prepare query: ' . $conn->error]);
        exit();
    }
    $stmt->bind_param("ii", $loan_id, $user_id);
    if (!$stmt->execute()) {
        $stmt->close();
        $conn->close();
        http_response_code(500);
        echo json_encode(['error' => 'Query execution failed: ' . $conn->error]);
        exit();
    }
    $result = $stmt->get_result();

    $payments = [];
    while ($row = $result->fetch_assoc()) {
        $payments[] = [
            'payment_amount' => (float)$row['payment_amount'],
            'payment_date' => $row['payment_date'],
            'created_at' => $row['created_at']
        ];
    }

    $stmt->close();
    $conn->close();

    header('Content-Type: application/json');
    echo json_encode($payments);
    exit();
}

$conn->close();
http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
?>