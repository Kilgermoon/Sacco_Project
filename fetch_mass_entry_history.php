<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "sacco";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}
$conn->set_charset("utf8mb4");

// Fetch filtered history
$user_id = (int)$_SESSION['user_id'];
$filter_group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$filter_member_name = isset($_GET['member_name']) ? mysqli_real_escape_string($conn, trim($_GET['member_name'])) : '';
$filter_date = isset($_GET['date']) ? mysqli_real_escape_string($conn, trim($_GET['date'])) : '';

$sql = "SELECT meh.id, meh.member_id, meh.group_id, meh.user_id, meh.savings_paid, meh.booster_paid, meh.short_term_loan, meh.long_term_loan, meh.created_at, 
               COALESCE(m.name, 'Unknown') AS member_name, 
               COALESCE(g.group_name, 'Unknown') AS group_name,
               SUM(meh.savings_paid) OVER () AS total_savings_paid,
               SUM(meh.booster_paid) OVER () AS total_booster_paid,
               SUM(meh.short_term_loan) OVER () AS total_short_term_loan,
               SUM(meh.long_term_loan) OVER () AS total_long_term_loan
        FROM mass_entry_history meh
        LEFT JOIN members m ON meh.member_id = m.id
        LEFT JOIN groups g ON meh.group_id = g.id
        WHERE 1=1";
$params = [];
$types = "";

if ($filter_group_id > 0) {
    $sql .= " AND meh.group_id = ?";
    $params[] = $filter_group_id;
    $types .= "i";
} else {
    $sql .= " AND (g.created_by = ? OR g.created_by IS NULL)";
    $params[] = $user_id;
    $types .= "i";
}
if ($filter_member_name) {
    $sql .= " AND m.name LIKE ?";
    $params[] = "%$filter_member_name%";
    $types .= "s";
}
if ($filter_date) {
    $sql .= " AND DATE(meh.created_at) = ?";
    $params[] = $filter_date;
    $types .= "s";
}

$sql .= " ORDER BY meh.created_at DESC";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['error' => 'Query preparation failed']);
    exit();
}
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$history = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$conn->close();

// Convert created_at to EAT (UTC+3)
foreach ($history as &$entry) {
    $date = new DateTime($entry['created_at'], new DateTimeZone('UTC'));
    $date->setTimezone(new DateTimeZone('Africa/Nairobi'));
    $entry['created_at'] = $date->format('Y-m-d H:i:s');
}

// Prepare response
$response = [
    'history' => $history,
    'totals' => !empty($history) ? [
        'savings_paid' => $history[0]['total_savings_paid'],
        'booster_paid' => $history[0]['total_booster_paid'],
        'short_term_loan' => $history[0]['total_short_term_loan'],
        'long_term_loan' => $history[0]['total_long_term_loan']
    ] : [
        'savings_paid' => 0,
        'booster_paid' => 0,
        'short_term_loan' => 0,
        'long_term_loan' => 0
    ]
];

header('Content-Type: application/json');
echo json_encode($response);
?>