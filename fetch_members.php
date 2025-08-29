<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$servername = "localhost";
$username = "u736339932_root";
$password = "Masaka@966";
$dbname = "u736339932_sacco";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}
$conn->set_charset("utf8mb4");

$user_id = (int)$_SESSION['user_id'];
$group_id = isset($_POST['group_id']) ? (int)$_POST['group_id'] : 0;
$search = isset($_POST['search']) ? $conn->real_escape_string($_POST['search']) : '';
$long_term_max_loan_multiplier = 3;

$sql = "SELECT DISTINCT m.id, m.name, m.created_at, COALESCE(SUM(sp.savings_paid), 0) as total_savings 
        FROM members m 
        LEFT JOIN savings_paid sp ON m.id = sp.member_id 
        WHERE m.group_id = ? AND m.name LIKE ? 
        GROUP BY m.id 
        ORDER BY m.name";
$stmt_members = $conn->prepare($sql);
$search_param = "%$search%";
$stmt_members->bind_param("is", $group_id, $search_param);
$stmt_members->execute();
$members_result = $stmt_members->get_result();
$members = $members_result->fetch_all(MYSQLI_ASSOC);
$stmt_members->close();

$seen_member_ids = [];
$seen_loan_ids = [];
$member_data = [];

foreach ($members as &$member) {
    if (isset($seen_member_ids[$member['id']])) {
        continue;
    }
    $seen_member_ids[$member['id']] = true;
    $member['loans'] = [];

    $sql = "SELECT DISTINCT id, loan_amount, interest_rate, payment_time, payable_months, current_balance, total_due, status 
            FROM long_term_loan 
            WHERE member_id = ? AND group_id = ? AND status = 'active' 
            ORDER BY created_at DESC LIMIT 1";
    $stmt_loans = $conn->prepare($sql);
    $stmt_loans->bind_param("ii", $member['id'], $group_id);
    $stmt_loans->execute();
    $result = $stmt_loans->get_result();
    $loans = [];
    while ($loan = $result->fetch_assoc()) {
        if (!isset($seen_loan_ids[$loan['id']])) {
            $loans[] = $loan;
            $seen_loan_ids[$loan['id']] = true;
        }
    }
    $member['loans'] = $loans;
    $stmt_loans->close();

    if (!empty($member['loans'])) {
        $member_data[] = $member;
    }
}

$conn->close();

echo json_encode(['members' => $member_data]);
?>