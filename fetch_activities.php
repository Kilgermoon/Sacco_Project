<?php
session_start();

// Check if user is an admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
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

// Fetch user activities
$last_id = isset($_GET['last_id']) ? (int)$_GET['last_id'] : 0;
$sql = "SELECT ua.id, u.full_name, u.email, ua.action, ua.details, ua.created_at 
        FROM user_activities ua 
        JOIN users u ON ua.user_id = u.id 
        WHERE ua.id > ? 
        ORDER BY ua.created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $last_id);
$stmt->execute();
$result = $stmt->get_result();

$activities = [];
while ($row = $result->fetch_assoc()) {
    $activities[] = $row;
}

$stmt->close();
$conn->close();

// Return activities as JSON
header('Content-Type: application/json');
echo json_encode($activities);
?>