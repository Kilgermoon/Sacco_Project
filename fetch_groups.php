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
$search = isset($_POST['search']) ? $conn->real_escape_string($_POST['search']) : '';
$long_term_max_loan_multiplier = 3;

$sql = "SELECT DISTINCT id, group_name 
        FROM groups 
        WHERE created_by = ? AND group_name LIKE ? 
        ORDER BY group_name";
$stmt_groups = $conn->prepare($sql);
$search_param = "%$search%";
$stmt_groups->bind_param("is", $user_id, $search_param);
$stmt_groups->execute();
$groups_result = $stmt_groups->get_result();
$groups = $groups_result->fetch_all(MYSQLI_ASSOC);
$stmt_groups->close();

$group_data = [];
$seen_member_ids = [];
$seen_loan_ids = [];

foreach ($groups as &$group) {
    $sql = "SELECT DISTINCT m.id, m.name, m.created_at, COALESCE(SUM(sp.savings_paid), 0) as total_savings 
            FROM members m 
            LEFT JOIN savings_paid sp ON m.id = sp.member_id 
            WHERE m.group_id = ? 
            GROUP BY m.id 
            ORDER BY m.name";
    $stmt_members = $conn->prepare($sql);
    $stmt_members->bind_param("i", $group['id']);
    $stmt_members->execute();
    $members_result = $stmt_members->get_result();
    $members = $members_result->fetch_all(MYSQLI_ASSOC);
    $stmt_members->close();

    $has_loans = false;
    foreach ($members as &$member) {
        if (isset($seen_member_ids[$member['id']])) {
            continue;
        }
        $seen_member_ids[$member['id']] = true;
        $member['loans'] = [];
        $member['is_eligible'] = false;

        $sql = "SELECT DISTINCT id, loan_amount, interest_rate, payment_time, payable_months, current_balance, total_due, status 
                FROM long_term_loan 
                WHERE member_id = ? AND group_id = ? AND status = 'active' 
                ORDER BY created_at DESC LIMIT 1";
        $stmt_loans = $conn->prepare($sql);
        $stmt_loans->bind_param("ii", $member['id'], $group['id']);
        $stmt_loans->execute();
        $result = $stmt_loans->get_result();
        $loans = [];
        while ($loan = $result->fetch_assoc()) {
            if (!isset($seen_loan_ids[$loan['id']])) {
                $loans[] = $loan;
                $seen_loan_ids[$loan['id']] = true;
                $has_loans = true;
            }
        }
        $member['loans'] = $loans;
        $stmt_loans->close();

        $member_since = new DateTime($member['created_at']);
        $current_date = new DateTime();
        $interval = $member_since->diff($current_date);
        $months = ($interval->y * 12) + $interval->m;

        $active_loans = count($member['loans']);
        $max_loan_amount = $member['total_savings'] * $long_term_max_loan_multiplier;

        if ($months >= 3 && $member['total_savings'] > 0 && $active_loans == 0 && $max_loan_amount > 0) {
            $member['is_eligible'] = true;
            $member['max_loan_amount'] = $max_loan_amount;
        }
    }
    $group['members'] = $members;
    $group['has_loans'] = $has_loans;
    $group_data[] = $group;
}

$conn->close();

echo json_encode(['groups' => $group_data]);
?>