<?php
$servername = "localhost";
$username = "root";
$password = "";
$database = "cashbook";

$conn = new mysqli($servername, $username, $password, $database);
if ($conn->connect_error) {
    die(json_encode(['status' => 'error', 'message' => 'Connection failed: ' . $conn->connect_error]));
}

$total_top_up_paid = 0.00;
$total_top_up_given = 0.00;
$total_xmas = 0.00;
$total_service_fee = 0.00;
$total_20_percent_interest = 0.00;

// Total Top-up Paid
$result = $conn->query("SELECT SUM(top_up) as total_top_up_paid FROM transactions");
if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $total_top_up_paid = floatval($row['total_top_up_paid'] ?? 0.00);
}

// Total Top-up Given
$result = $conn->query("SELECT SUM(top_up) as total_top_up_given FROM cashbook2");
if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $total_top_up_given = floatval($row['total_top_up_given'] ?? 0.00);
}

// Total Xmas
$result = $conn->query("SELECT SUM(x_mas) as total_xmas FROM cashbook2");
if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $total_xmas = floatval($row['total_xmas'] ?? 0.00);
}

// Total Service Fee
$result = $conn->query("SELECT SUM(service_fee) as total_service_fee FROM transactions");
if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $total_service_fee = floatval($row['total_service_fee'] ?? 0.00);
}

// Total 20% Interest
$result = $conn->query("SELECT SUM(total_interest) as total_interest FROM transactions");
if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $total_interest = floatval($row['total_interest'] ?? 0.00);
    $total_20_percent_interest = $total_interest * 0.20;
}

// Calculate Top-up Balance
$top_up_balance = $total_top_up_given - $total_top_up_paid;

$conn->close();

header('Content-Type: application/json');
echo json_encode([
    'total_top_up_paid' => $total_top_up_paid,
    'total_top_up_given' => $total_top_up_given,
    'total_xmas' => $total_xmas,
    'total_service_fee' => $total_service_fee,
    'total_20_percent_interest' => $total_20_percent_interest,
    'top_up_balance' => $top_up_balance
]);
?>