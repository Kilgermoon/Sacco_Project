<?php
$servername = "localhost";
$username = "root";
$password = "";
$database = "cashbook";

// Create connection
$conn = new mysqli($servername, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Connection failed: ' . $conn->connect_error]);
    exit;
}

// Check if the request is valid
if ($_SERVER["REQUEST_METHOD"] != "POST") {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
    $conn->close();
    exit;
}

// Delete all transactions
$result = $conn->query("DELETE FROM transactions");
if ($result === false) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Failed to delete all transactions: ' . $conn->error]);
    $conn->close();
    exit;
}

$affected_rows = $conn->affected_rows;

header('Content-Type: application/json');
echo json_encode([
    'status' => 'success',
    'message' => 'All transactions deleted successfully',
    'affected_rows' => $affected_rows
]);

$conn->close();
exit;
?>