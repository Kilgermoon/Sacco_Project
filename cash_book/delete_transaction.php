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

if ($_SERVER["REQUEST_METHOD"] != "POST" || !isset($_POST['id'])) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Invalid request: ID not provided']);
    $conn->close();
    exit;
}

$id = intval($_POST['id']);

$stmt = $conn->prepare("DELETE FROM transactions WHERE id = ?");
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    if ($stmt->affected_rows > 0) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'message' => 'Transaction deleted successfully']);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'No transaction found with the given ID']);
    }
} else {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Failed to delete transaction: ' . $stmt->error]);
}

$stmt->close();
$conn->close();
exit;
?>