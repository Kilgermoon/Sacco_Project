<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'User not logged in']);
    exit();
}

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    echo json_encode(['error' => 'Connection failed: ' . $conn->connect_error]);
    exit();
}

// Get the member ID from the POST request
$member_id = isset($_POST['member_id']) ? (int)$_POST['member_id'] : 0;
if ($member_id <= 0) {
    echo json_encode(['error' => 'Invalid member ID']);
    exit();
}

// Fetch member details to ensure they belong to the user's group
$user_id = $_SESSION['user_id'];
$sql = "SELECT m.id, m.name 
        FROM members m 
        JOIN groups g ON m.group_id = g.id 
        WHERE m.id = ? AND g.created_by = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $member_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    echo json_encode(['error' => 'Member not found or not authorized']);
    $stmt->close();
    $conn->close();
    exit();
}
$member = $result->fetch_assoc();
$stmt->close();

// Fetch savings history
$sql = "SELECT date, savings_paid, withdrawal_fines, savings_balance 
        FROM savings_paid 
        WHERE member_id = ? 
        ORDER BY date DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $member_id);
$stmt->execute();
$result = $stmt->get_result();
$savings_history = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Prepare response
$response = [
    'member_name' => $member['name'],
    'savings_history' => $savings_history
];

// Close the database connection
$conn->close();

// Return JSON response
header('Content-Type: application/json');
echo json_encode($response);
?>