<?php
$servername = "localhost";
$username = "root";
$password = "";
$database = "cashbook";

$conn = new mysqli($servername, $username, $password, $database);
if ($conn->connect_error) {
    header('Content-Type: application/json');
    die(json_encode(['status' => 'error', 'message' => 'Connection failed: ' . $conn->connect_error]));
}

try {
    // Initialize response array
    $response = [
        'status' => 'success',
        'total_top_up_paid' => 0.00,
        'total_top_up_given' => 0.00,
        'total_xmas' => 0.00,
        'total_service_fee' => 0.00,
        'total_20_percent_interest' => 0.00,
        'total_cmpb' => 0.00,
        'top_up_balance' => 0.00
    ];

    // Check for month filter
    $month_condition = '';
    $month_condition_cashbook2 = '';
    $params = [];
    if (isset($_GET['month']) && !empty($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month'])) {
        $month = $_GET['month'];
        $month_condition = " WHERE DATE_FORMAT(created_at, '%Y-%m') = ?";
        $month_condition_cashbook2 = " WHERE DATE_FORMAT(date, '%Y-%m') = ?";
        $params[] = $month;
    }

    // Total Top-up Paid (Form I: transactions)
    $query = "SELECT COALESCE(SUM(top_up), 0) as total FROM transactions" . $month_condition;
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception('Prepare failed: ' . $conn->error);
    }
    if (!empty($params)) {
        $stmt->bind_param("s", $params[0]);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $response['total_top_up_paid'] = $result->fetch_assoc()['total'];
    $stmt->close();

    // Total Top-up Given (Form II: cashbook2)
    $query = "SELECT COALESCE(SUM(top_up), 0) as total FROM cashbook2" . $month_condition_cashbook2;
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception('Prepare failed: ' . $conn->error);
    }
    if (!empty($params)) {
        $stmt->bind_param("s", $params[0]);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $response['total_top_up_given'] = $result->fetch_assoc()['total'];
    $stmt->close();

    // Total Xmas (Form II: cashbook2)
    $query = "SELECT COALESCE(SUM(x_mas), 0) as total FROM cashbook2" . $month_condition_cashbook2;
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception('Prepare failed: ' . $conn->error);
    }
    if (!empty($params)) {
        $stmt->bind_param("s", $params[0]);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $response['total_xmas'] = $result->fetch_assoc()['total'];
    $stmt->close();

    // Total Service Fee (Form I: transactions)
    $query = "SELECT COALESCE(SUM(service_fee), 0) as total FROM transactions" . $month_condition;
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception('Prepare failed: ' . $conn->error);
    }
    if (!empty($params)) {
        $stmt->bind_param("s", $params[0]);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $response['total_service_fee'] = $result->fetch_assoc()['total'];
    $stmt->close();

    // Total 20% Interest (Form I: transactions)
    $query = "SELECT COALESCE(SUM(interest_20_percent), 0) as total FROM transactions" . $month_condition;
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception('Prepare failed: ' . $conn->error);
    }
    if (!empty($params)) {
        $stmt->bind_param("s", $params[0]);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $response['total_20_percent_interest'] = $result->fetch_assoc()['total'];
    $stmt->close();

    // Total CMPB (Form III: cmpb)
    $query = "SELECT COALESCE(SUM(cmpb_total), 0) as total FROM cmpb" . $month_condition;
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception('Prepare failed: ' . $conn->error);
    }
    if (!empty($params)) {
        $stmt->bind_param("s", $params[0]);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $response['total_cmpb'] = $result->fetch_assoc()['total'];
    $stmt->close();

    // Calculate Top-up Balance (Given - Paid)
    $response['top_up_balance'] = $response['total_top_up_given'] - $response['total_top_up_paid'];

    // Output response
    header('Content-Type: application/json');
    echo json_encode($response);
} catch (Exception $e) {
    error_log('Error in fetch_top_up_balance.php: ' . $e->getMessage());
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Failed to fetch financial summary: ' . $e->getMessage()]);
}

$conn->close();
?>