<?php
$servername = "localhost";
$username = "root";
$password = "";
$database = "cashbook";

$conn = new mysqli($servername, $username, $password, $database);
if ($conn->connect_error) {
    die(json_encode(['status' => 'error', 'message' => 'Connection failed: ' . $conn->connect_error]));
}

$month = $_GET['month'] ?? '';
if ($month) {
    $start_of_month = date('Y-m-01 00:00:00', strtotime($month . '-01'));
    $end_of_month = date('Y-m-t 23:59:59', strtotime($month . '-01'));
    $where_clause_transactions = "WHERE created_at >= '$start_of_month' AND created_at <= '$end_of_month'";
    $where_clause_cashbook2 = "WHERE date >= '$start_of_month' AND date <= '$end_of_month'";
    $where_clause_cmpb = "WHERE created_at >= '$start_of_month' AND created_at <= '$end_of_month'";
} else {
    $where_clause_transactions = "";
    $where_clause_cashbook2 = "";
    $where_clause_cmpb = "";
}

$total_top_up_paid_result = $conn->query("SELECT SUM(top_up) as total_top_up_paid FROM transactions $where_clause_transactions");
$total_top_up_given_result = $conn->query("SELECT SUM(top_up) as total_top_up_given FROM cashbook2 $where_clause_cashbook2");
$total_xmas_result = $conn->query("SELECT SUM(x_mas) as total_xmas FROM cashbook2 $where_clause_cashbook2");
$total_service_fee_result = $conn->query("SELECT SUM(service_fee) as total_service_fee FROM transactions $where_clause_transactions");
$total_20_percent_interest_result = $conn->query("SELECT SUM(interest_20_percent) as total_20_percent_interest FROM transactions $where_clause_transactions");
$total_cmpb_result = $conn->query("SELECT SUM(cmpb_total) as total_cmpb FROM cmpb $where_clause_cmpb");

$data = [
    'total_top_up_paid' => 0.00,
    'total_top_up_given' => 0.00,
    'total_xmas' => 0.00,
    'total_service_fee' => 0.00,
    'total_20_percent_interest' => 0.00,
    'total_cmpb' => 0.00,
    'top_up_balance' => 0.00
];

if ($total_top_up_paid_result && $row = $total_top_up_paid_result->fetch_assoc()) {
    $data['total_top_up_paid'] = floatval($row['total_top_up_paid'] ?? 0.00);
}
if ($total_top_up_given_result && $row = $total_top_up_given_result->fetch_assoc()) {
    $data['total_top_up_given'] = floatval($row['total_top_up_given'] ?? 0.00);
}
if ($total_xmas_result && $row = $total_xmas_result->fetch_assoc()) {
    $data['total_xmas'] = floatval($row['total_xmas'] ?? 0.00);
}
if ($total_service_fee_result && $row = $total_service_fee_result->fetch_assoc()) {
    $data['total_service_fee'] = floatval($row['total_service_fee'] ?? 0.00);
}
if ($total_20_percent_interest_result && $row = $total_20_percent_interest_result->fetch_assoc()) {
    $data['total_20_percent_interest'] = floatval($row['total_20_percent_interest'] ?? 0.00);
}
if ($total_cmpb_result && $row = $total_cmpb_result->fetch_assoc()) {
    $data['total_cmpb'] = floatval($row['total_cmpb'] ?? 0.00);
}

$data['top_up_balance'] = $data['total_top_up_given'] - $data['total_top_up_paid'];

header('Content-Type: application/json');
echo json_encode($data);

$conn->close();
?>