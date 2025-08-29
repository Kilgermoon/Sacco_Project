<?php
$servername = "localhost";
$username = "root";
$password = "";
$database = "cashbook";

$conn = new mysqli($servername, $username, $password, $database);

if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Connection failed: ' . $conn->connect_error]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] != "POST") {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
    $conn->close();
    exit;
}

$result = $conn->query("DELETE FROM cashbook2");
if ($result === false) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Failed to delete all records: ' . $conn->error]);
    $conn->close();
    exit;
}

$affected_rows = $conn->affected_rows;

header('Content-Type: application/json');
echo json_encode([
    'status' => 'success',
    'message' => 'All records deleted successfully',
    'affected_rows' => $affected_rows
]);

$conn->close();
exit;
?>