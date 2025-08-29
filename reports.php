
<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "u736339932_sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch user details and verify admin role
$user_id = $_SESSION['user_id'];
$sql = "SELECT full_name, profile_picture, role FROM users WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if ($user['role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

$full_name = $user['full_name'];
$profile_picture = $user['profile_picture'] ? $user['profile_picture'] : 'https://via.placeholder.com/30';

// Handle logout
if (isset($_GET['logout']) && $_GET['logout'] == 'true') {
    session_destroy();
    header("Location: index.php");
    exit();
}

// Get selected month and year (default to current month and year)
$selected_month = isset($_GET['month']) ? (int)$_GET['month'] : date('m');
$selected_year = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');
$selected_month = ($selected_month < 0 || $selected_month > 12) ? date('m') : $selected_month;
$selected_year = ($selected_year < 2020 || $selected_year > 2025) ? date('Y') : $selected_year;
$header_title = $selected_month == 0 ? $selected_year : date('F Y', mktime(0, 0, 0, $selected_month, 1, $selected_year));

// Fetch all groups
$sql = "SELECT id, group_name FROM groups";
$stmt = $conn->prepare($sql);
$stmt->execute();
$groups_result = $stmt->get_result();
$groups = [];
while ($row = $groups_result->fetch_assoc()) {
    $groups[] = $row;
}
$stmt->close();

// Initialize arrays for chart data and statistics
$group_names = [];
$savings_data = [];
$boosters_data = [];
$short_term_loans_data = [];
$long_term_loans_data = [];
$short_term_payments_data = [];
$long_term_payments_data = [];
$total_savings = 0;
$total_fines = 0;
$total_boosters = 0;
$total_short_term_loans = 0;
$total_long_term_loans = 0;
$total_short_term_payments = 0;
$total_long_term_payments = 0;

// Define ranges for the charts
$ranges = [
    ['label' => '0-50,000', 'min' => 0, 'max' => 50000],
    ['label' => '50,001-100,000', 'min' => 50001, 'max' => 100000],
    ['label' => '100,001-500,000', 'min' => 100001, 'max' => 500000],
    ['label' => '500,001-1,000,000', 'min' => 500001, 'max' => 1000000],
    ['label' => '1,000,001-2,000,000', 'min' => 1000001, 'max' => 2000000],
    ['label' => '2,000,001-5,000,000', 'min' => 2000001, 'max' => 5000000],
    ['label' => '5,000,001-10,000,000', 'min' => 5000001, 'max' => 10000000]
];

// Initialize arrays for range-based chart data per group (total amounts)
$range_data = [];
foreach ($ranges as $range) {
    $range_data[$range['label']] = [
        'savings' => array_fill(0, count($groups), 0),
        'boosters' => array_fill(0, count($groups), 0),
        'short_term_loans' => array_fill(0, count($groups), 0),
        'long_term_loans' => array_fill(0, count($groups), 0),
        'short_term_payments' => array_fill(0, count($groups), 0),
        'long_term_payments' => array_fill(0, count($groups), 0)
    ];
}

// Fetch data for range-based charts
foreach ($groups as $group_idx => $group) {
    $group_id = $group['id'];

    // Fetch savings
    if ($selected_month == 0) {
        $sql = "SELECT savings_paid FROM savings_paid sp JOIN members m ON sp.member_id = m.id WHERE m.group_id = ? AND YEAR(sp.date) = ?";
        $stmt_savings = $conn->prepare($sql);
        $stmt_savings->bind_param("ii", $group_id, $selected_year);
    } else {
        $sql = "SELECT savings_paid FROM savings_paid sp JOIN members m ON sp.member_id = m.id WHERE m.group_id = ? AND MONTH(sp.date) = ? AND YEAR(sp.date) = ?";
        $stmt_savings = $conn->prepare($sql);
        $stmt_savings->bind_param("iii", $group_id, $selected_month, $selected_year);
    }
    $stmt_savings->execute();
    $result = $stmt_savings->get_result();
    while ($row = $result->fetch_assoc()) {
        $amount = $row['savings_paid'];
        foreach ($ranges as $range) {
            if ($amount >= $range['min'] && $amount <= $range['max']) {
                $range_data[$range['label']]['savings'][$group_idx] += $amount;
                break;
            }
        }
    }
    $stmt_savings->close();

    // Fetch boosters
    if ($selected_month == 0) {
        $sql = "SELECT booster_paid FROM boosters b JOIN members m ON b.member_id = m.id WHERE m.group_id = ? AND YEAR(b.date) = ?";
        $stmt_boosters = $conn->prepare($sql);
        $stmt_boosters->bind_param("ii", $group_id, $selected_year);
    } else {
        $sql = "SELECT booster_paid FROM boosters b JOIN members m ON b.member_id = m.id WHERE m.group_id = ? AND MONTH(b.date) = ? AND YEAR(b.date) = ?";
        $stmt_boosters = $conn->prepare($sql);
        $stmt_boosters->bind_param("iii", $group_id, $selected_month, $selected_year);
    }
    $stmt_boosters->execute();
    $result = $stmt_boosters->get_result();
    while ($row = $result->fetch_assoc()) {
        $amount = $row['booster_paid'];
        foreach ($ranges as $range) {
            if ($amount >= $range['min'] && $amount <= $range['max']) {
                $range_data[$range['label']]['boosters'][$group_idx] += $amount;
                break;
            }
        }
    }
    $stmt_boosters->close();

    // Fetch short-term loans
    if ($selected_month == 0) {
        $sql = "SELECT current_balance FROM short_term_loan stl JOIN members m ON stl.member_id = m.id WHERE m.group_id = ? AND YEAR(stl.created_at) = ?";
        $stmt_short_term = $conn->prepare($sql);
        $stmt_short_term->bind_param("ii", $group_id, $selected_year);
    } else {
        $sql = "SELECT current_balance FROM short_term_loan stl JOIN members m ON stl.member_id = m.id WHERE m.group_id = ? AND MONTH(stl.created_at) = ? AND YEAR(stl.created_at) = ?";
        $stmt_short_term = $conn->prepare($sql);
        $stmt_short_term->bind_param("iii", $group_id, $selected_month, $selected_year);
    }
    $stmt_short_term->execute();
    $result = $stmt_short_term->get_result();
    while ($row = $result->fetch_assoc()) {
        $amount = $row['current_balance'];
        foreach ($ranges as $range) {
            if ($amount >= $range['min'] && $amount <= $range['max']) {
                $range_data[$range['label']]['short_term_loans'][$group_idx] += $amount;
                break;
            }
        }
    }
    $stmt_short_term->close();

    // Fetch long-term loans
    if ($selected_month == 0) {
        $sql = "SELECT current_balance FROM long_term_loan ltl JOIN members m ON ltl.member_id = m.id WHERE m.group_id = ? AND YEAR(ltl.created_at) = ?";
        $stmt_long_term = $conn->prepare($sql);
        $stmt_long_term->bind_param("ii", $group_id, $selected_year);
    } else {
        $sql = "SELECT current_balance FROM long_term_loan ltl JOIN members m ON ltl.member_id = m.id WHERE m.group_id = ? AND MONTH(ltl.created_at) = ? AND YEAR(ltl.created_at) = ?";
        $stmt_long_term = $conn->prepare($sql);
        $stmt_long_term->bind_param("iii", $group_id, $selected_month, $selected_year);
    }
    $stmt_long_term->execute();
    $result = $stmt_long_term->get_result();
    while ($row = $result->fetch_assoc()) {
        $amount = $row['current_balance'];
        foreach ($ranges as $range) {
            if ($amount >= $range['min'] && $amount <= $range['max']) {
                $range_data[$range['label']]['long_term_loans'][$group_idx] += $amount;
                break;
            }
        }
    }
    $stmt_long_term->close();

    // Fetch short-term payments
    if ($selected_month == 0) {
        $sql = "SELECT payment_amount FROM short_term_loan_payments stlp JOIN members m ON stlp.member_id = m.id WHERE m.group_id = ? AND YEAR(stlp.payment_date) = ?";
        $stmt_short_payments = $conn->prepare($sql);
        $stmt_short_payments->bind_param("ii", $group_id, $selected_year);
    } else {
        $sql = "SELECT payment_amount FROM short_term_loan_payments stlp JOIN members m ON stlp.member_id = m.id WHERE m.group_id = ? AND MONTH(stlp.payment_date) = ? AND YEAR(stlp.payment_date) = ?";
        $stmt_short_payments = $conn->prepare($sql);
        $stmt_short_payments->bind_param("iii", $group_id, $selected_month, $selected_year);
    }
    $stmt_short_payments->execute();
    $result = $stmt_short_payments->get_result();
    while ($row = $result->fetch_assoc()) {
        $amount = $row['payment_amount'];
        foreach ($ranges as $range) {
            if ($amount >= $range['min'] && $amount <= $range['max']) {
                $range_data[$range['label']]['short_term_payments'][$group_idx] += $amount;
                break;
            }
        }
    }
    $stmt_short_payments->close();

    // Fetch long-term payments
    if ($selected_month == 0) {
        $sql = "SELECT payment_amount FROM long_term_loan_payments ltlp JOIN members m ON ltlp.member_id = m.id WHERE m.group_id = ? AND YEAR(ltlp.payment_date) = ?";
        $stmt_long_payments = $conn->prepare($sql);
        $stmt_long_payments->bind_param("ii", $group_id, $selected_year);
    } else {
        $sql = "SELECT payment_amount FROM long_term_loan_payments ltlp JOIN members m ON ltlp.member_id = m.id WHERE m.group_id = ? AND MONTH(ltlp.payment_date) = ? AND YEAR(ltlp.payment_date) = ?";
        $stmt_long_payments = $conn->prepare($sql);
        $stmt_long_payments->bind_param("iii", $group_id, $selected_month, $selected_year);
    }
    $stmt_long_payments->execute();
    $result = $stmt_long_payments->get_result();
    while ($row = $result->fetch_assoc()) {
        $amount = $row['payment_amount'];
        foreach ($ranges as $range) {
            if ($amount >= $range['min'] && $amount <= $range['max']) {
                $range_data[$range['label']]['long_term_payments'][$group_idx] += $amount;
                break;
            }
        }
    }
    $stmt_long_payments->close();
}

// Fetch members and their activities for each group
$group_reports = [];
foreach ($groups as $group) {
    $group_id = $group['id'];
    
    // Fetch members in the group
    $sql = "SELECT id, name, contact FROM members WHERE group_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $group_id);
    $stmt->execute();
    $members_result = $stmt->get_result();
    $members = [];
    
    $group_savings = 0;
    $group_boosters = 0;
    $group_short_term_loans = 0;
    $group_long_term_loans = 0;
    $group_short_term_payments = 0;
    $group_long_term_payments = 0;
    
    while ($member = $members_result->fetch_assoc()) {
        $member_id = $member['id'];
        
        // Fetch savings
        if ($selected_month == 0) {
            $sql = "SELECT COALESCE(SUM(savings_paid), 0) as total_savings, 
                           COALESCE(SUM(withdrawal_fines), 0) as total_fines, 
                           COUNT(*) as savings_count 
                    FROM savings_paid 
                    WHERE member_id = ? AND YEAR(date) = ?";
            $stmt_savings = $conn->prepare($sql);
            $stmt_savings->bind_param("ii", $member_id, $selected_year);
        } else {
            $sql = "SELECT COALESCE(SUM(savings_paid), 0) as total_savings, 
                           COALESCE(SUM(withdrawal_fines), 0) as total_fines, 
                           COUNT(*) as savings_count 
                    FROM savings_paid 
                    WHERE member_id = ? AND MONTH(date) = ? AND YEAR(date) = ?";
            $stmt_savings = $conn->prepare($sql);
            $stmt_savings->bind_param("iii", $member_id, $selected_month, $selected_year);
        }
        $stmt_savings->execute();
        $savings = $stmt_savings->get_result()->fetch_assoc();
        $stmt_savings->close();
        $group_savings += $savings['total_savings'];
        $total_savings += $savings['total_savings'];
        $total_fines += $savings['total_fines'];
        
        // Fetch boosters
        if ($selected_month == 0) {
            $sql = "SELECT COALESCE(SUM(booster_paid), 0) as total_boosters, 
                           COUNT(*) as boosters_count 
                    FROM boosters 
                    WHERE member_id = ? AND YEAR(date) = ?";
            $stmt_boosters = $conn->prepare($sql);
            $stmt_boosters->bind_param("ii", $member_id, $selected_year);
        } else {
            $sql = "SELECT COALESCE(SUM(booster_paid), 0) as total_boosters, 
                           COUNT(*) as boosters_count 
                    FROM boosters 
                    WHERE member_id = ? AND MONTH(date) = ? AND YEAR(date) = ?";
            $stmt_boosters = $conn->prepare($sql);
            $stmt_boosters->bind_param("iii", $member_id, $selected_month, $selected_year);
        }
        $stmt_boosters->execute();
        $boosters = $stmt_boosters->get_result()->fetch_assoc();
        $stmt_boosters->close();
        $group_boosters += $boosters['total_boosters'];
        $total_boosters += $boosters['total_boosters'];
        
        // Fetch short-term loans
        if ($selected_month == 0) {
            $sql = "SELECT COALESCE(SUM(current_balance), 0) as short_term_balance, 
                           COUNT(*) as short_term_count 
                    FROM short_term_loan 
                    WHERE member_id = ? AND YEAR(created_at) = ?";
            $stmt_short_term = $conn->prepare($sql);
            $stmt_short_term->bind_param("ii", $member_id, $selected_year);
        } else {
            $sql = "SELECT COALESCE(SUM(current_balance), 0) as short_term_balance, 
                           COUNT(*) as short_term_count 
                    FROM short_term_loan 
                    WHERE member_id = ? AND MONTH(created_at) = ? AND YEAR(created_at) = ?";
            $stmt_short_term = $conn->prepare($sql);
            $stmt_short_term->bind_param("iii", $member_id, $selected_month, $selected_year);
        }
        $stmt_short_term->execute();
        $short_term_loans = $stmt_short_term->get_result()->fetch_assoc();
        $stmt_short_term->close();
        $group_short_term_loans += $short_term_loans['short_term_balance'];
        $total_short_term_loans += $short_term_loans['short_term_balance'];
        
        // Fetch long-term loans
        if ($selected_month == 0) {
            $sql = "SELECT COALESCE(SUM(current_balance), 0) as long_term_balance, 
                           COUNT(*) as long_term_count 
                    FROM long_term_loan 
                    WHERE member_id = ? AND YEAR(created_at) = ?";
            $stmt_long_term = $conn->prepare($sql);
            $stmt_long_term->bind_param("ii", $member_id, $selected_year);
        } else {
            $sql = "SELECT COALESCE(SUM(current_balance), 0) as long_term_balance, 
                           COUNT(*) as long_term_count 
                    FROM long_term_loan 
                    WHERE member_id = ? AND MONTH(created_at) = ? AND YEAR(created_at) = ?";
            $stmt_long_term = $conn->prepare($sql);
            $stmt_long_term->bind_param("iii", $member_id, $selected_month, $selected_year);
        }
        $stmt_long_term->execute();
        $long_term_loans = $stmt_long_term->get_result()->fetch_assoc();
        $stmt_long_term->close();
        $group_long_term_loans += $long_term_loans['long_term_balance'];
        $total_long_term_loans += $long_term_loans['long_term_balance'];
        
        // Fetch short-term loan payments
        if ($selected_month == 0) {
            $sql = "SELECT COALESCE(SUM(payment_amount), 0) as short_term_payments, 
                           COUNT(*) as short_term_payments_count 
                    FROM short_term_loan_payments 
                    WHERE member_id = ? AND YEAR(payment_date) = ?";
            $stmt_short_payments = $conn->prepare($sql);
            $stmt_short_payments->bind_param("ii", $member_id, $selected_year);
        } else {
            $sql = "SELECT COALESCE(SUM(payment_amount), 0) as short_term_payments, 
                           COUNT(*) as short_term_payments_count 
                    FROM short_term_loan_payments 
                    WHERE member_id = ? AND MONTH(payment_date) = ? AND YEAR(payment_date) = ?";
            $stmt_short_payments = $conn->prepare($sql);
            $stmt_short_payments->bind_param("iii", $member_id, $selected_month, $selected_year);
        }
        $stmt_short_payments->execute();
        $short_payments = $stmt_short_payments->get_result()->fetch_assoc();
        $stmt_short_payments->close();
        $group_short_term_payments += $short_payments['short_term_payments'];
        $total_short_term_payments += $short_payments['short_term_payments'];
        
        // Fetch long-term loan payments
        if ($selected_month == 0) {
            $sql = "SELECT COALESCE(SUM(payment_amount), 0) as long_term_payments, 
                           COUNT(*) as long_term_payments_count 
                    FROM long_term_loan_payments 
                    WHERE member_id = ? AND YEAR(payment_date) = ?";
            $stmt_long_payments = $conn->prepare($sql);
            $stmt_long_payments->bind_param("ii", $member_id, $selected_year);
        } else {
            $sql = "SELECT COALESCE(SUM(payment_amount), 0) as long_term_payments, 
                           COUNT(*) as long_term_payments_count 
                    FROM long_term_loan_payments 
                    WHERE member_id = ? AND MONTH(payment_date) = ? AND YEAR(payment_date) = ?";
            $stmt_long_payments = $conn->prepare($sql);
            $stmt_long_payments->bind_param("iii", $member_id, $selected_month, $selected_year);
        }
        $stmt_long_payments->execute();
        $long_payments = $stmt_long_payments->get_result()->fetch_assoc();
        $stmt_long_payments->close();
        $group_long_term_payments += $long_payments['long_term_payments'];
        $total_long_term_payments += $long_payments['long_term_payments'];
        
        // Combine member data and activities
        $members[] = [
            'info' => $member,
            'savings' => $savings,
            'boosters' => $boosters,
            'short_term_loans' => $short_term_loans,
            'long_term_loans' => $long_term_loans,
            'payments' => [
                'short_term_payments' => $short_payments['short_term_payments'],
                'short_term_payments_count' => $short_payments['short_term_payments_count'],
                'long_term_payments' => $long_payments['long_term_payments'],
                'long_term_payments_count' => $long_payments['long_term_payments_count']
            ]
        ];
    }
    $stmt->close();
    
    // Add data for charts
    $group_names[] = $group['group_name'];
    $savings_data[] = $group_savings;
    $boosters_data[] = $group_boosters;
    $short_term_loans_data[] = $group_short_term_loans;
    $long_term_loans_data[] = $group_long_term_loans;
    $short_term_payments_data[] = $group_short_term_payments;
    $long_term_payments_data[] = $group_long_term_payments;
    
    $group_reports[] = [
        'group' => $group,
        'members' => $members
    ];
}

// Close the database connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Reports</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        body {
            display: flex;
            min-height: 100vh;
            background: #f0f2f5;
        }
        .sidebar {
            width: 250px;
            background: linear-gradient(180deg, #1a2a6c 0%, #4b6cb7 100%);
            color: white;
            padding: 30px 20px;
            position: fixed;
            height: 100%;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
            display: flex;
            flex-direction: column;
        }
        .sidebar h2 {
            font-size: 26px;
            margin-bottom: 30px;
            text-align: center;
            flex-shrink: 0;
        }
        .sidebar ul {
            list-style: none;
            flex: 1;
            overflow-y: auto;
            max-height: calc(100vh - 120px);
            scrollbar-width: thin;
            scrollbar-color: rgba(255,255,255,0.5) rgba(255,255,255,0.1);
        }
        .sidebar ul::-webkit-scrollbar {
            width: 8px;
        }
        .sidebar ul::-webkit-scrollbar-track {
            background: rgba(255,255,255,0.1);
            border-radius: 4px;
        }
        .sidebar ul::-webkit-scrollbar-thumb {
            background: rgba(255,255,255,0.5);
            border-radius: 4px;
        }
        .sidebar ul li {
            margin: 20px 0;
        }
        .sidebar ul li a {
            color: white;
            text-decoration: none;
            display: flex;
            align-items: center;
            padding: 10px;
            border-radius: 5px;
            transition: background 0.3s;
        }
        .sidebar ul li a i {
            margin-right: 15px;
        }
        .sidebar ul li a:hover {
            background: rgba(255,255,255,0.2);
        }
        .main-content {
            margin-left: 250px;
            flex: 1;
            padding: 30px;
            background: #f0f2f5;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(90deg, #1a2a6c 0%, #4b6cb7 100%);
            color: white;
            padding: 15px 30px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .header h1 {
            font-size: 24px;
            font-weight: 600;
        }
        .header .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .header .user-info img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            border: 2px solid white;
            transition: transform 0.3s;
        }
        .header .user-info img:hover {
            transform: scale(1.1);
        }
        .header .user-info .status {
            background: #ff4d4d;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        .header .user-info .user-name {
            font-size: 16px;
            font-weight: 500;
        }
        .header .user-info .logout {
            color: #ff4d4d;
            text-decoration: none;
            font-size: 14px;
            padding: 8px 15px;
            border-radius: 20px;
            transition: background 0.3s;
        }
        .header .user-info .logout:hover {
            background: rgba(255, 77, 77, 0.2);
        }
        .header .user-info i {
            font-size: 18px;
            cursor: pointer;
            transition: color 0.3s;
        }
        .header .user-info i:hover {
            color: #b3c7ff;
        }
        .report-section {
            margin: 30px 0;
            max-width: 1200px;
            margin-left: auto;
            margin-right: auto;
        }
        .group-report {
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            margin-bottom: 20px;
            overflow: hidden;
        }
        .group-header {
            background: #1a2a6c;
            color: white;
            padding: 15px;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .group-header h3 {
            font-size: 20px;
        }
        .group-header i {
            transition: transform 0.3s;
        }
        .group-header.active i {
            transform: rotate(180deg);
        }
        .group-content {
            display: none;
            padding: 20px;
        }
        .group-content.active {
            display: block;
        }
        .member-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }
        .member-table th, .member-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        .member-table th {
            background: #f4f6f9;
            color: #1a2a6c;
            font-weight: 600;
        }
        .member-table tr:hover {
            background: #f9f9f9;
        }
        .no-data {
            text-align: center;
            color: #666;
            padding: 20px;
        }
        .report-filter {
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .report-filter label {
            font-weight: 500;
            color: #1a2a6c;
        }
        .report-filter select {
            padding: 8px;
            border-radius: 5px;
            border: 1px solid #ddd;
            background: white;
            cursor: pointer;
            font-size: 14px;
        }
        .report-filter input[type="text"] {
            padding: 8px;
            border-radius: 5px;
            border: 1px solid #ddd;
            background: white;
            width: 100%;
            max-width: 300px;
            font-size: 14px;
            transition: border-color 0.3s;
        }
        .report-filter input[type="text"]:focus {
            outline: none;
            border-color: #1a2a6c;
            box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
        }
        .statistics {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 30px;
            background: linear-gradient(90deg, #1a2a6c 0%, #4b6cb7 100%);
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            color: white;
        }
        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            padding: 15px;
            flex: 1;
            min-width: 180px;
            text-align: center;
            border: 1px solid #ddd;
        }
        .stat-card h3 {
            font-size: 16px;
            color: #1a2a6c;
            margin-bottom: 8px;
        }
        .stat-card p {
            font-size: 20px;
            font-weight: 600;
            color: #333;
        }
        .charts {
            margin-bottom: 30px;
        }
        .chart-container {
            background: white;
            border-radius: 12px;
            border: 1px solid #e0e6ed;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            height: 500px;
            position: relative;
            overflow: hidden;
        }
        .chart-container:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.15);
        }
        .chart-container canvas {
            width: 100% !important;
            height: 90% !important;
            max-height: 100% !important;
        }
        .chart-controls {
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .chart-controls label {
            font-weight: 500;
            color: #1a2a6c;
            font-size: 14px;
        }
        .chart-controls select {
            padding: 10px 35px 10px 15px;
            border-radius: 8px;
            border: none;
            background: #ffffff;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            color: #333;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            appearance: none;
            background-image: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="%231a2a6c" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>');
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 12px;
        }
        .chart-controls select:hover {
            background-color: #f0f2f5;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .chart-controls select:focus {
            outline: none;
            box-shadow: 0 0 0 2px rgba(26, 42, 108, 0.3);
            background-color: #ffffff;
        }
        .chart-controls .navigation-link {
            color: #1a2a6c;
            text-decoration: none;
            font-weight: 600;
            padding: 8px 15px;
            border-radius: 5px;
            background: #e0e6ed;
            transition: background 0.3s, color 0.3s;
            margin-top: 10px;
        }
        .chart-controls .navigation-link:hover {
            background: #4b6cb7;
            color: white;
        }
        .chart-controls .no-data-message {
            color: #666;
            font-weight: 500;
            padding: 8px 15px;
            margin-top: 10px;
        }
        .no-chart-data {
            text-align: center;
            color: #666;
            padding: 20px;
            font-size: 16px;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .details-button {
            display: block;
            margin: 20px auto;
            padding: 15px 30px;
            font-size: 18px;
            font-weight: 600;
            color: white;
            background: #1a2a6c;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: background 0.3s, transform 0.3s;
        }
        .details-button:hover {
            background: #4b6cb7;
            transform: scale(1.05);
        }
        .details-section {
            display: none;
            background: linear-gradient(90deg, #1a2a6c 0%, #4b6cb7 100%);
            border-radius: 10px;
            padding: 20px;
            color: white;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .details-section.active {
            display: block;
        }
        .details-section .group-report {
            background: rgba(255, 255, 255, 0.95);
            border: 1px solid #ddd;
        }
        .details-section .group-header {
            background: #2c3e50;
        }
        .details-section .member-table th {
            background: #e0e6ed;
            color: #1a2a6c;
        }
        @media (max-width: 768px) {
            .sidebar {
                width: 200px;
            }
            .main-content {
                margin-left: 200px;
                padding: 20px;
            }
            .header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            .member-table {
                font-size: 14px;
            }
            .statistics {
                flex-direction: column;
            }
            .report-filter input[type="text"] {
                max-width: 100%;
            }
            .chart-container {
                height: 400px;
            }
            .chart-controls {
                flex-direction: column;
                align-items: flex-start;
            }
            .chart-controls .navigation-link, .chart-controls .no-data-message {
                margin-left: 0;
                margin-top: 10px;
            }
            .stat-card {
                min-width: 100%;
            }
        }
        @media (max-width: 480px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: static;
            }
            .main-content {
                margin-left: 0;
            }
            .member-table {
                display: block;
                overflow-x: auto;
            }
            .chart-container {
                height: 350px;
            }
            .chart-controls {
                flex-direction: column;
                align-items: flex-start;
            }
            .chart-controls .navigation-link, .chart-controls .no-data-message {
                margin-left: 0;
                margin-top: 10px;
            }
            .stat-card {
                min-width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <h2>WEMA EMPOWERMENT</h2>
        <ul>
            <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="manage_users.php"><i class="fas fa-user-cog"></i> Manage Users</a></li>
            <li><a href="edit_groups.php"><i class="fas fa-users"></i> Edit Groups</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
            <li><a href="admin_project_view.php"><i class="fas fa-eye"></i> View Projects</a></li>
            <li><a href="admin_settings.php"><i class="fas fa-cog"></i> Settings</a></li>
            <li><a href="userview.php"><i class="fas fa-cog"></i> Profile view</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>Admin Reports (<?php echo htmlspecialchars($header_title); ?>)</h1>
            <div class="user-info">
                <i class="fas fa-calendar-alt"></i>
                <span><?php echo date('d M Y'); ?></span>
                <i class="fas fa-bell"></i>
                <a href="settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
                <span class="user-name"><?php echo htmlspecialchars($full_name); ?></span>
                <span class="status">online</span>
                <a href="reports.php?logout=true" class="logout">Logout</a>
            </div>
        </div>

        <div class="report-section">
            <div class="report-filter">
                <label for="month_filter">Select Month:</label>
                <select id="month_filter">
                    <option value="0" <?php echo $selected_month == 0 ? 'selected' : ''; ?>>All Months</option>
                    <?php
                    for ($m = 1; $m <= 12; $m++) {
                        $month_name = date('F', mktime(0, 0, 0, $m, 1));
                        echo '<option value="' . $m . '" ' . ($m == $selected_month ? 'selected' : '') . '>' . $month_name . '</option>';
                    }
                    ?>
                </select>
                <label for="year_filter">Select Year:</label>
                <select id="year_filter">
                    <?php
                    for ($y = 2020; $y <= 2025; $y++) {
                        echo '<option value="' . $y . '" ' . ($y == $selected_year ? 'selected' : '') . '>' . $y . '</option>';
                    }
                    ?>
                </select>
                <input type="text" id="report-search" placeholder="Search by Member or Group...">
            </div>

            <div class="statistics">
                <div class="stat-card">
                    <h3>Total Savings</h3>
                    <p>KSH <?php echo number_format($total_savings, 2); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Total Fines/Withdrawals</h3>
                    <p>KSH <?php echo number_format($total_fines, 2); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Total Boosters</h3>
                    <p>KSH <?php echo number_format($total_boosters, 0); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Total Short-Term Loans</h3>
                    <p>KSH <?php echo number_format($total_short_term_loans, 2); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Total Long-Term Loans</h3>
                    <p>KSH <?php echo number_format($total_long_term_loans, 0); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Total Short-Term Payments</h3>
                    <p>KSH <?php echo number_format($total_short_term_payments, 2); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Total Long-Term Payments</h3>
                    <p>KSH <?php echo number_format($total_long_term_payments, 2); ?></p>
                </div>
            </div>

            <div class="charts">
                <div class="chart-container">
                    <div class="chart-controls">
                        <label for="savings_range_filter">Select Range:</label>
                        <select id="savings_range_filter">
                            <?php
                            foreach ($ranges as $range) {
                                echo '<option value="' . htmlspecialchars($range['label']) . '">' . htmlspecialchars($range['label']) . '</option>';
                            }
                            ?>
                        </select>
                        <a href="#" class="navigation-link prev-section" style="display: none;" onclick="prevSection('savingsChart', 'savings_range_filter', 'savings'); return false;">Previous Section</a>
                        <span class="no-data-message" id="savingsChart-no-data" style="display: none;">No more groups in the given range</span>
                        <a href="#" class="navigation-link next-section" style="display: <?php echo count($group_names) > 10 ? 'inline-block' : 'none'; ?>" onclick="nextSection('savingsChart', 'savings_range_filter', 'savings'); return false;">View Next Section</a>
                    </div>
                    <canvas id="savingsChart"></canvas>
                </div>
                <div class="chart-container">
                    <div class="chart-controls">
                        <label for="boosters_range_filter">Select Range:</label>
                        <select id="boosters_range_filter">
                            <?php
                            foreach ($ranges as $range) {
                                echo '<option value="' . htmlspecialchars($range['label']) . '">' . htmlspecialchars($range['label']) . '</option>';
                            }
                            ?>
                        </select>
                        <a href="#" class="navigation-link prev-section" style="display: none;" onclick="prevSection('boostersChart', 'boosters_range_filter', 'boosters'); return false;">Previous Section</a>
                        <span class="no-data-message" id="boostersChart-no-data" style="display: none;">No more groups in the given range</span>
                        <a href="#" class="navigation-link next-section" style="display: <?php echo count($group_names) > 10 ? 'inline-block' : 'none'; ?>" onclick="nextSection('boostersChart', 'boosters_range_filter', 'boosters'); return false;">View Next Section</a>
                    </div>
                    <canvas id="boostersChart"></canvas>
                </div>
                <div class="chart-container">
                    <div class="chart-controls">
                        <label for="shortTermLoans_range_filter">Select Range:</label>
                        <select id="shortTermLoans_range_filter">
                            <?php
                            foreach ($ranges as $range) {
                                echo '<option value="' . htmlspecialchars($range['label']) . '">' . htmlspecialchars($range['label']) . '</option>';
                            }
                            ?>
                        </select>
                        <a href="#" class="navigation-link prev-section" style="display: none;" onclick="prevSection('shortTermLoansChart', 'shortTermLoans_range_filter', 'short_term_loans'); return false;">Previous Section</a>
                        <span class="no-data-message" id="shortTermLoansChart-no-data" style="display: none;">No more groups in the given range</span>
                        <a href="#" class="navigation-link next-section" style="display: <?php echo count($group_names) > 10 ? 'inline-block' : 'none'; ?>" onclick="nextSection('shortTermLoansChart', 'shortTermLoans_range_filter', 'short_term_loans'); return false;">View Next Section</a>
                    </div>
                    <canvas id="shortTermLoansChart"></canvas>
                </div>
                <div class="chart-container">
                    <div class="chart-controls">
                        <label for="longTermLoans_range_filter">Select Range:</label>
                        <select id="longTermLoans_range_filter">
                            <?php
                            foreach ($ranges as $range) {
                                echo '<option value="' . htmlspecialchars($range['label']) . '">' . htmlspecialchars($range['label']) . '</option>';
                            }
                            ?>
                        </select>
                        <a href="#" class="navigation-link prev-section" style="display: none;" onclick="prevSection('longTermLoansChart', 'longTermLoans_range_filter', 'long_term_loans'); return false;">Previous Section</a>
                        <span class="no-data-message" id="longTermLoansChart-no-data" style="display: none;">No more groups in the given range</span>
                        <a href="#" class="navigation-link next-section" style="display: <?php echo count($group_names) > 10 ? 'inline-block' : 'none'; ?>" onclick="nextSection('longTermLoansChart', 'longTermLoans_range_filter', 'long_term_loans'); return false;">View Next Section</a>
                    </div>
                    <canvas id="longTermLoansChart"></canvas>
                </div>
                <div class="chart-container">
                    <div class="chart-controls">
                        <label for="payments_range_filter">Select Range:</label>
                        <select id="payments_range_filter">
                            <?php
                            foreach ($ranges as $range) {
                                echo '<option value="' . htmlspecialchars($range['label']) . '">' . htmlspecialchars($range['label']) . '</option>';
                            }
                            ?>
                        </select>
                        <a href="#" class="navigation-link prev-section" style="display: none;" onclick="prevSection('paymentsChart', 'payments_range_filter', 'short_term_payments'); return false;">Previous Section</a>
                        <span class="no-data-message" id="paymentsChart-no-data" style="display: none;">No more groups in the given range</span>
                        <a href="#" class="navigation-link next-section" style="display: <?php echo count($group_names) > 10 ? 'inline-block' : 'none'; ?>" onclick="nextSection('paymentsChart', 'payments_range_filter', 'short_term_payments'); return false;">View Next Section</a>
                    </div>
                    <canvas id="paymentsChart"></canvas>
                </div>
            </div>

            <button class="details-button">Show Details</button>

            <div class="details-section">
                <?php if (empty($group_reports)): ?>
                    <div class="no-data">No groups found.</div>
                <?php else: ?>
                    <?php foreach ($group_reports as $report): ?>
                        <div class="group-report">
                            <div class="group-header">
                                <h3><?php echo htmlspecialchars($report['group']['group_name']); ?> (<?php echo count($report['members']); ?> Members)</h3>
                                <i class="fas fa-chevron-down"></i>
                            </div>
                            <div class="group-content">
                                <?php if (empty($report['members'])): ?>
                                    <div class="no-data">No members in this group.</div>
                                <?php else: ?>
                                    <table class="member-table">
                                        <thead>
                                            <tr>
                                                <th>Name</th>
                                                <th>Contact</th>
                                                <th>Savings (Fines/Withdrawals)</th>
                                                <th>Boosters</th>
                                                <th>Short-Term Loans</th>
                                                <th>Long-Term Loans</th>
                                                <th>Short-Term Payments</th>
                                                <th>Long-Term Payments</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($report['members'] as $member): ?>
                                                <tr class="member-row">
                                                    <td class="member-name"><?php echo htmlspecialchars($member['info']['name']); ?></td>
                                                    <td><?php echo htmlspecialchars($member['info']['contact'] ?: '-'); ?></td>
                                                    <td>KSH <?php echo number_format($member['savings']['total_savings'], 2); ?> (KSH <?php echo number_format($member['savings']['total_fines'], 2); ?>)</td>
                                                    <td>KSH <?php echo number_format($member['boosters']['total_boosters'], 0); ?></td>
                                                    <td>KSH <?php echo number_format($member['short_term_loans']['short_term_balance'], 2); ?></td>
                                                    <td>KSH <?php echo number_format($member['long_term_loans']['long_term_balance'], 0); ?></td>
                                                    <td>KSH <?php echo number_format($member['payments']['short_term_payments'], 2); ?></td>
                                                    <td>KSH <?php echo number_format($member['payments']['long_term_payments'], 2); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            try {
                const headers = document.querySelectorAll('.group-header');
                headers.forEach(header => {
                    header.addEventListener('click', function() {
                        const content = this.nextElementSibling;
                        const isActive = content.classList.contains('active');
                        content.classList.toggle('active', !isActive);
                        this.classList.toggle('active', !isActive);
                    });
                });

                const detailsButton = document.querySelector('.details-button');
                const detailsSection = document.querySelector('.details-section');
                detailsButton.addEventListener('click', function() {
                    const isActive = detailsSection.classList.contains('active');
                    detailsSection.classList.toggle('active', !isActive);
                    detailsButton.textContent = isActive ? 'Show Details' : 'Hide Details';
                });

                const searchInput = document.getElementById('report-search');
                searchInput.addEventListener('input', function() {
                    const searchTerm = this.value.trim().toLowerCase();
                    const groupReports = document.querySelectorAll('.group-report');

                    groupReports.forEach(group => {
                        const groupName = group.querySelector('.group-header h3').textContent.toLowerCase();
                        const memberRows = group.querySelectorAll('.member-table tbody tr');
                        let hasMatchingMember = false;

                        const matchesGroup = groupName.includes(searchTerm);

                        memberRows.forEach(row => {
                            const memberName = row.querySelector('td:first-child').textContent.toLowerCase();
                            if (memberName.includes(searchTerm) || matchesGroup) {
                                row.style.display = '';
                                hasMatchingMember = true;
                            } else {
                                row.style.display = 'none';
                            }
                        });

                        if (matchesGroup || hasMatchingMember) {
                            group.style.display = '';
                        } else {
                            group.style.display = 'none';
                        }

                        const visibleMembers = group.querySelectorAll('.member-table tbody tr:not([style*="display: none"])').length;
                        group.querySelector('.group-header h3').textContent = groupName.split(' (')[0] + ` (${visibleMembers} Members)`;
                    });

                    if (searchTerm && !detailsSection.classList.contains('active')) {
                        detailsSection.classList.add('active');
                        detailsButton.textContent = 'Hide Details';
                    }
                });

                const monthFilter = document.getElementById('month_filter');
                const yearFilter = document.getElementById('year_filter');
                function updateFilters() {
                    const month = monthFilter.value;
                    const year = yearFilter.value;
                    window.location.href = `reports.php?month=${month}&year=${year}`;
                }
                monthFilter.addEventListener('change', updateFilters);
                yearFilter.addEventListener('change', updateFilters);

                const groupNames = <?php echo json_encode($group_names); ?>;
                const savingsData = <?php echo json_encode($savings_data); ?>;
                const boostersData = <?php echo json_encode($boosters_data); ?>;
                const shortTermLoansData = <?php echo json_encode($short_term_loans_data); ?>;
                const longTermLoansData = <?php echo json_encode($long_term_loans_data); ?>;
                const shortTermPaymentsData = <?php echo json_encode($short_term_payments_data); ?>;
                const longTermPaymentsData = <?php echo json_encode($long_term_payments_data); ?>;
                const rangeData = <?php echo json_encode($range_data); ?>;
                const rangeLabels = <?php echo json_encode(array_column($ranges, 'label')); ?>;

                // Debug data lengths
                console.log('Group Names Length:', groupNames.length);
                console.log('Savings Data Length:', savingsData.length);
                console.log('Range Data Example:', rangeData);

                // Check if data exists for charts
                if (!groupNames.length || !savingsData.length) {
                    document.querySelectorAll('.chart-container').forEach(container => {
                        container.innerHTML = '<div class="no-chart-data">No data available for charts.</div>';
                    });
                    console.warn('No chart data available.');
                    return;
                }

                // Common Chart.js options
                const commonOptions = {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: {
                                font: {
                                    family: 'Inter, sans-serif',
                                    size: 12,
                                    weight: '600'
                                },
                                color: '#1a2a6c'
                            }
                        },
                        tooltip: {
                            enabled: true,
                            backgroundColor: 'rgba(26, 42, 108, 0.9)',
                            titleFont: {
                                family: 'Inter, sans-serif',
                                size: 14,
                                weight: '600'
                            },
                            bodyFont: {
                                family: 'Inter, sans-serif',
                                size: 12
                            },
                            padding: 10,
                            callbacks: {
                                label: function(context) {
                                    const value = context.parsed.y;
                                    if (value == null || isNaN(value)) {
                                        return `${context.dataset.label}: KSH 0.00`;
                                    }
                                    const isNoDecimals = context.dataset.label === 'Total Boosters' || 
                                                        context.dataset.label === 'Long-Term Loans' || 
                                                        context.dataset.label === 'Long-Term Payments';
                                    const formattedValue = value.toLocaleString('en-KE', {
                                        minimumFractionDigits: isNoDecimals ? 0 : 2,
                                        maximumFractionDigits: isNoDecimals ? 0 : 2
                                    });
                                    return `${context.dataset.label}: KSH ${formattedValue}`;
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: {
                                display: false
                            },
                            ticks: {
                                font: {
                                    family: 'Inter, sans-serif',
                                    size: 10
                                },
                                color: '#666',
                                maxRotation: 45,
                                minRotation: 45,
                                autoSkip: true,
                                maxTicksLimit: 20
                            }
                        },
                        y: {
                            grid: {
                                color: '#e0e6ed',
                                drawBorder: false,
                                lineWidth: 1
                            },
                            ticks: {
                                font: {
                                    family: 'Inter, sans-serif',
                                    size: 10
                                },
                                color: '#666',
                                callback: function(value) {
                                    return 'KSH ' + value.toLocaleString('en-KE', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
                                }
                            },
                            beginAtZero: true
                        }
                    },
                    animation: {
                        duration: 1200,
                        easing: 'easeOutBounce'
                    }
                };

                // Track current section for each chart
                const chartSections = {
                    savingsChart: 0,
                    boostersChart: 0,
                    shortTermLoansChart: 0,
                    longTermLoansChart: 0,
                    paymentsChart: 0
                };

                // Function to get valid group indices for a range and metric
                function getValidGroups(range, rangeDataKey) {
                    const data = rangeData[range][rangeDataKey];
                    return data.reduce((indices, value, idx) => {
                        if (value > 0) {
                            indices.push(idx);
                        }
                        return indices;
                    }, []);
                }

                // Function to update chart section
                function updateChartSection(chart, rangeFilterId, rangeDataKey) {
                    const chartId = chart.canvas.id;
                    console.log('Updating chart:', chartId, 'with range:', rangeFilterId, 'and key:', rangeDataKey);
                    if (!chartId || !/^[a-zA-Z][a-zA-Z0-9]*$/.test(chartId)) {
                        console.error('Invalid chart ID:', chartId);
                        return;
                    }
                    const rangeFilter = document.getElementById(rangeFilterId);
                    const selectedRange = rangeFilter.value;
                    const validGroupIndices = getValidGroups(selectedRange, rangeDataKey);
                    const groupsPerSection = 10;
                    const currentSection = chartSections[chartId];
                    const totalSections = Math.ceil(validGroupIndices.length / groupsPerSection);
                    const startIdx = currentSection * groupsPerSection;
                    const endIdx = Math.min(startIdx + groupsPerSection, validGroupIndices.length);

                    if (validGroupIndices.length === 0 || startIdx >= validGroupIndices.length) {
                        chart.data.labels = [];
                        chart.data.datasets.forEach(dataset => dataset.data = []);
                        chart.update();
                        const controls = chart.canvas.parentElement.querySelector('.chart-controls');
                        controls.querySelector('.prev-section').style.display = currentSection > 0 ? 'inline-block' : 'none';
                        controls.querySelector('.next-section').style.display = 'none';
                        const noDataElement = controls.querySelector(`#${chartId}-no-data`);
                        if (noDataElement) {
                            noDataElement.style.display = 'inline-block';
                        } else {
                            console.warn('No-data element not found for chart:', chartId);
                        }
                        return;
                    }

                    const selectedIndices = validGroupIndices.slice(startIdx, endIdx);
                    chart.data.labels = selectedIndices.map(idx => groupNames[idx]);
                    chart.data.datasets[0].data = selectedIndices.map(idx => {
                        let value = rangeData[selectedRange][rangeDataKey][idx];
                        if (chart.data.datasets[0].label === 'Total Boosters' || chart.data.datasets[0].label === 'Long-Term Loans') {
                            value = Math.round(value);
                        }
                        return value;
                    });
                    if (chart.data.datasets.length > 1) {
                        chart.data.datasets[1].data = selectedIndices.map(idx => {
                            let value = rangeData[selectedRange]['long_term_payments'][idx];
                            if (chart.data.datasets[1].label === 'Long-Term Payments') {
                                value = Math.round(value);
                            }
                            return value;
                        });
                    }
                    chart.options.scales.y.suggestedMax = Math.max(...chart.data.datasets[0].data, ...(chart.data.datasets[1] ? chart.data.datasets[1].data : []), 0) * 1.2 || 100000;
                    chart.update();

                    const controls = chart.canvas.parentElement.querySelector('.chart-controls');
                    const prevLink = controls.querySelector('.prev-section');
                    const nextLink = controls.querySelector('.next-section');
                    const noDataElement = controls.querySelector(`#${chartId}-no-data`);
                    prevLink.style.display = currentSection > 0 ? 'inline-block' : 'none';
                    nextLink.style.display = (currentSection < totalSections - 1 && endIdx < validGroupIndices.length) ? 'inline-block' : 'none';
                    if (noDataElement) {
                        noDataElement.style.display = (currentSection >= totalSections - 1 || endIdx >= validGroupIndices.length) ? 'inline-block' : 'none';
                    } else {
                        console.warn('No-data element not found for chart:', chartId);
                    }
                }

                // Previous section function
                window.prevSection = function(chartId, rangeFilterId, rangeDataKey) {
                    const chart = Chart.getChart(chartId);
                    if (!chart) {
                        console.error('Chart not found:', chartId);
                        return;
                    }
                    if (chartSections[chartId] > 0) {
                        chartSections[chartId]--;
                        updateChartSection(chart, rangeFilterId, rangeDataKey);
                    }
                };

                // Next section function
                window.nextSection = function(chartId, rangeFilterId, rangeDataKey) {
                    const chart = Chart.getChart(chartId);
                    if (!chart) {
                        console.error('Chart not found:', chartId);
                        return;
                    }
                    const rangeFilter = document.getElementById(rangeFilterId);
                    const selectedRange = rangeFilter.value;
                    const validGroupIndices = getValidGroups(selectedRange, rangeDataKey);
                    const groupsPerSection = 10;
                    const totalSections = Math.ceil(validGroupIndices.length / groupsPerSection);
                    if (chartSections[chartId] < totalSections - 1) {
                        chartSections[chartId]++;
                        updateChartSection(chart, rangeFilterId, rangeDataKey);
                    }
                };

                // Initialize Savings Chart
                const savingsCtx = document.getElementById('savingsChart').getContext('2d');
                if (!savingsCtx) {
                    console.error('Savings chart canvas not found');
                    return;
                }
                const savingsGradient = savingsCtx.createLinearGradient(0, 0, 0, 400);
                savingsGradient.addColorStop(0, '#26a69a');
                savingsGradient.addColorStop(1, '#4db6ac');

                const savingsChart = new Chart(savingsCtx, {
                    type: 'bar',
                    data: {
                        labels: [],
                        datasets: [{
                            label: 'Total Savings',
                            data: [],
                            backgroundColor: savingsGradient,
                            borderColor: '#26a69a',
                            borderWidth: 1,
                            borderRadius: 10,
                            barPercentage: 0.8
                        }]
                    },
                    options: {
                        ...commonOptions,
                        plugins: {
                            ...commonOptions.plugins,
                            title: {
                                display: true,
                                text: 'Total Savings by Group',
                                font: {
                                    family: 'Inter, sans-serif',
                                    size: 18,
                                    weight: '700'
                                },
                                color: '#1a2a6c',
                                padding: { top: 10, bottom: 10 }
                            }
                        },
                        scales: {
                            ...commonOptions.scales,
                            y: {
                                ...commonOptions.scales.y,
                                max: function() {
                                    const rangeFilter = document.getElementById('savings_range_filter');
                                    if (rangeFilter.value === '0-50,000') return 50000;
                                    if (rangeFilter.value === '50,001-100,000') return 100000;
                                    return undefined;
                                },
                                ticks: {
                                    ...commonOptions.scales.y.ticks,
                                    stepSize: function() {
                                        const rangeFilter = document.getElementById('savings_range_filter');
                                        if (rangeFilter.value === '0-50,000') return 10000;
                                        if (rangeFilter.value === '50,001-100,000') return 20000;
                                        return undefined;
                                    },
                                    callback: function(value) {
                                        return 'KSH ' + value.toLocaleString('en-KE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                                    }
                                }
                            }
                        }
                    }
                });

                const savingsRangeFilter = document.getElementById('savings_range_filter');
                updateChartSection(savingsChart, 'savings_range_filter', 'savings');
                savingsRangeFilter.addEventListener('change', function() {
                    chartSections.savingsChart = 0;
                    updateChartSection(savingsChart, 'savings_range_filter', 'savings');
                });

                // Initialize Boosters Chart
                const boostersCtx = document.getElementById('boostersChart').getContext('2d');
                if (!boostersCtx) {
                    console.error('Boosters chart canvas not found');
                    return;
                }
                const boostersGradient = boostersCtx.createLinearGradient(0, 0, 0, 400);
                boostersGradient.addColorStop(0, '#ab47bc');
                boostersGradient.addColorStop(1, '#ce93d8');

                const boostersChart = new Chart(boostersCtx, {
                    type: 'bar',
                    data: {
                        labels: [],
                        datasets: [{
                            label: 'Total Boosters',
                            data: [],
                            backgroundColor: boostersGradient,
                            borderColor: '#ab47bc',
                            borderWidth: 1,
                            borderRadius: 10,
                            barPercentage: 0.8
                        }]
                    },
                    options: {
                        ...commonOptions,
                        plugins: {
                            ...commonOptions.plugins,
                            title: {
                                display: true,
                                text: 'Total Boosters by Group',
                                font: {
                                    family: 'Inter, sans-serif',
                                    size: 18,
                                    weight: '700'
                                },
                                color: '#1a2a6c',
                                padding: { top: 10, bottom: 10 }
                            }
                        }
                    }
                });

                const boostersRangeFilter = document.getElementById('boosters_range_filter');
                updateChartSection(boostersChart, 'boosters_range_filter', 'boosters');
                boostersRangeFilter.addEventListener('change', function() {
                    chartSections.boostersChart = 0;
                    updateChartSection(boostersChart, 'boosters_range_filter', 'boosters');
                });

                // Initialize Short-Term Loans Chart
                const shortTermLoansCtx = document.getElementById('shortTermLoansChart').getContext('2d');
                if (!shortTermLoansCtx) {
                    console.error('Short-Term Loans chart canvas not found');
                    return;
                }
                const shortTermLoansGradient = shortTermLoansCtx.createLinearGradient(0, 0, 0, 400);
                shortTermLoansGradient.addColorStop(0, '#ffca28');
                shortTermLoansGradient.addColorStop(1, '#ffd54f');

                const shortTermLoansChart = new Chart(shortTermLoansCtx, {
                    type: 'bar',
                    data: {
                        labels: [],
                        datasets: [{
                            label: 'Short-Term Loans',
                            data: [],
                            backgroundColor: shortTermLoansGradient,
                            borderColor: '#ffca28',
                            borderWidth: 1,
                            borderRadius: 10,
                            barPercentage: 0.8
                        }]
                    },
                    options: {
                        ...commonOptions,
                        plugins: {
                            ...commonOptions.plugins,
                            title: {
                                display: true,
                                text: 'Short-Term Loans by Group',
                                font: {
                                    family: 'Inter, sans-serif',
                                    size: 18,
                                    weight: '700'
                                },
                                color: '#1a2a6c',
                                padding: { top: 10, bottom: 10 }
                            }
                        }
                    }
                });

                const shortTermLoansRangeFilter = document.getElementById('shortTermLoans_range_filter');
                updateChartSection(shortTermLoansChart, 'shortTermLoans_range_filter', 'short_term_loans');
                shortTermLoansRangeFilter.addEventListener('change', function() {
                    chartSections.shortTermLoansChart = 0;
                    updateChartSection(shortTermLoansChart, 'shortTermLoans_range_filter', 'short_term_loans');
                });

                // Initialize Long-Term Loans Chart
                const longTermLoansCtx = document.getElementById('longTermLoansChart').getContext('2d');
                if (!longTermLoansCtx) {
                    console.error('Long-Term Loans chart canvas not found');
                    return;
                }
                const longTermLoansGradient = longTermLoansCtx.createLinearGradient(0, 0, 0, 400);
                longTermLoansGradient.addColorStop(0, '#42a5f5');
                longTermLoansGradient.addColorStop(1, '#90caf9');

                const longTermLoansChart = new Chart(longTermLoansCtx, {
                    type: 'bar',
                    data: {
                        labels: [],
                        datasets: [{
                            label: 'Long-Term Loans',
                            data: [],
                            backgroundColor: longTermLoansGradient,
                            borderColor: '#42a5f5',
                            borderWidth: 1,
                            borderRadius: 10,
                            barPercentage: 0.8
                        }]
                    },
                    options: {
                        ...commonOptions,
                        plugins: {
                            ...commonOptions.plugins,
                            title: {
                                display: true,
                                text: 'Long-Term Loans by Group',
                                font: {
                                    family: 'Inter, sans-serif',
                                    size: 18,
                                    weight: '700'
                                },
                                color: '#1a2a6c',
                                padding: { top: 10, bottom: 10 }
                            }
                        }
                    }
                });

                const longTermLoansRangeFilter = document.getElementById('longTermLoans_range_filter');
                updateChartSection(longTermLoansChart, 'longTermLoans_range_filter', 'long_term_loans');
                longTermLoansRangeFilter.addEventListener('change', function() {
                    chartSections.longTermLoansChart = 0;
                    updateChartSection(longTermLoansChart, 'longTermLoans_range_filter', 'long_term_loans');
                });

                // Initialize Payments Chart
                const paymentsCtx = document.getElementById('paymentsChart').getContext('2d');
                if (!paymentsCtx) {
                    console.error('Payments chart canvas not found');
                    return;
                }
                const shortTermPaymentsGradient = paymentsCtx.createLinearGradient(0, 0, 0, 400);
                shortTermPaymentsGradient.addColorStop(0, '#42a5f5');
                shortTermPaymentsGradient.addColorStop(1, '#90caf9');
                const longTermPaymentsGradient = paymentsCtx.createLinearGradient(0, 0, 0, 400);
                longTermPaymentsGradient.addColorStop(0, '#ef5350');
                longTermPaymentsGradient.addColorStop(1, '#ef9a9a');

                const paymentsChart = new Chart(paymentsCtx, {
                    type: 'bar',
                    data: {
                        labels: [],
                        datasets: [
                            {
                                label: 'Short-Term Payments',
                                data: [],
                                backgroundColor: shortTermPaymentsGradient,
                                borderColor: '#42a5f5',
                                borderWidth: 1,
                                borderRadius: 10,
                                barPercentage: 0.4
                            },
                            {
                                label: 'Long-Term Payments',
                                data: [],
                                backgroundColor: longTermPaymentsGradient,
                                borderColor: '#ef5350',
                                borderWidth: 1,
                                borderRadius: 10,
                                barPercentage: 0.4
                            }
                        ]
                    },
                    options: {
                        ...commonOptions,
                        plugins: {
                            ...commonOptions.plugins,
                            title: {
                                display: true,
                                text: 'Loan Payments by Group',
                                font: {
                                    family: 'Inter, sans-serif',
                                    size: 18,
                                    weight: '700'
                                },
                                color: '#1a2a6c',
                                padding: { top: 10, bottom: 10 }
                            }
                        }
                    }
                });

                const paymentsRangeFilter = document.getElementById('payments_range_filter');
                updateChartSection(paymentsChart, 'payments_range_filter', 'short_term_payments');
                paymentsRangeFilter.addEventListener('change', function() {
                    chartSections.paymentsChart = 0;
                    updateChartSection(paymentsChart, 'payments_range_filter', 'short_term_payments');
                });

            } catch (error) {
                console.error('Error initializing charts:', error);
                document.querySelectorAll('.chart-container').forEach(container => {
                    container.innerHTML = '<div class="no-chart-data">Error loading charts. Please try again later.</div>';
                });
            }
        });
    </script>
</body>
</html>
