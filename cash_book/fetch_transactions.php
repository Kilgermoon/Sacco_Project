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
    $where_clause = "WHERE created_at >= '$start_of_month' AND created_at <= '$end_of_month'";
} else {
    $where_clause = "";
}

$result = $conn->query("SELECT * FROM transactions $where_clause ORDER BY created_at DESC");
$data = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
}
header('Content-Type: application/json');
echo json_encode($data);
$conn->close();
?>