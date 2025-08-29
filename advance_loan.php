<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Prevent caching
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// Log start of script
error_log("Starting advance_loan.php");

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    error_log("Redirecting to index.php: User not logged in");
    header("Location: index.php");
    exit();
}

// Include the helper function for logging activities
if (!file_exists('utils.php')) {
    error_log("utils.php not found");
    die("Error: utils.php not found");
}
include 'utils.php';

// Database connection
// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "u736339932_sacco";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");
error_log("Database connected successfully");

// Fetch profile picture and full name from the database
$user_id = (int)$_SESSION['user_id'];
$sql = "SELECT profile_picture, full_name FROM users WHERE id = ?";
$stmt_profile = $conn->prepare($sql);
if (!$stmt_profile) {
    error_log("Profile query prepare failed: " . $conn->error);
    die("Error preparing profile query: " . $conn->error);
}
$stmt_profile->bind_param("i", $user_id);
$stmt_profile->execute();
$result = $stmt_profile->get_result();
$user = $result->fetch_assoc();
$stmt_profile->close();
if (!$user) {
    error_log("User not found for ID: $user_id");
    die("Error: User not found");
}
$profile_picture = $user['profile_picture'] ? htmlspecialchars($user['profile_picture']) : 'https://via.placeholder.com/30';
$_SESSION['full_name'] = $user['full_name'];

// Handle loan conversion
$error = null;
$success = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['convert_loan'])) {
    error_log("Convert Loan POST: " . print_r($_POST, true));
    $short_loan_id = (int)$_POST['short_loan_id'];
    $member_id = (int)$_POST['member_id'];
    $group_id = (int)$_POST['group_id'];
    $loan_amount = (float)$_POST['loan_amount'];
    $payment_time = (int)$_POST['payment_time'];
    $interest_rate = (float)$_POST['interest_rate'];

    // Validate inputs
    if ($loan_amount <= 0 || $payment_time < 6) {
        $error = "Loan amount must be greater than 0, and payment time must be at least 6 months!";
    } elseif (!in_array($interest_rate, [1.0, 1.5])) {
        $error = "Invalid interest rate selected!";
    } else {
        // Verify short-term loan exists and is active
        $sql = "SELECT loan_amount, current_balance 
                FROM short_term_loan 
                WHERE id = ? AND member_id = ? AND group_id = ? AND status = 'active'";
        $stmt_verify = $conn->prepare($sql);
        if (!$stmt_verify) {
            error_log("Verify short loan query prepare failed: " . $conn->error);
            die("Error preparing verify short loan query: " . $conn->error);
        }
        $stmt_verify->bind_param("iii", $short_loan_id, $member_id, $group_id);
        $stmt_verify->execute();
        $short_loan = $stmt_verify->get_result()->fetch_assoc();
        $stmt_verify->close();

        if (!$short_loan) {
            $error = "Short-term loan not found or is not active!";
        } elseif (abs($loan_amount - $short_loan['current_balance']) > 0.01) {
            $error = "Loan amount does not match the current balance!";
        } else {
            // Check for existing active long-term loans
            $sql = "SELECT COUNT(*) as active_loans 
                    FROM long_term_loan 
                    WHERE member_id = ? AND group_id = ? AND status = 'active'";
            $stmt_active_loans = $conn->prepare($sql);
            if (!$stmt_active_loans) {
                error_log("Active long-term loans query prepare failed: " . $conn->error);
                die("Error preparing active long-term loans query: " . $conn->error);
            }
            $stmt_active_loans->bind_param("ii", $member_id, $group_id);
            $stmt_active_loans->execute();
            $active_loans = $stmt_active_loans->get_result()->fetch_assoc()['active_loans'];
            $stmt_active_loans->close();

            if ($active_loans > 0) {
                $error = "Member already has an active long-term loan!";
            } else {
                // Start transaction
                $conn->begin_transaction();
                try {
                    // Calculate total_due for long-term loan using short-term loan's current_balance
                    $monthly_interest_rate = $interest_rate / 100;
                    $total_interest_rate = $monthly_interest_rate * $payment_time;
                    $total_due = $loan_amount * (1 + $total_interest_rate);
                    $payment_time_str = $payment_time . " months";

                    // Insert new long-term loan
                    $sql = "INSERT INTO long_term_loan (member_id, group_id, loan_amount, interest_rate, payment_time, current_balance, total_due, status, created_at, updated_at) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, 'active', NOW(), NOW())";
                    $stmt_insert = $conn->prepare($sql);
                    if (!$stmt_insert) {
                        throw new Exception("Prepare failed for long-term loan insert: " . $conn->error);
                    }
                    $stmt_insert->bind_param("iiddsdd", $member_id, $group_id, $loan_amount, $interest_rate, $payment_time_str, $loan_amount, $total_due);
                    if (!$stmt_insert->execute()) {
                        throw new Exception("Failed to create long-term loan: " . $stmt_insert->error);
                    }
                    $new_loan_id = $conn->insert_id;
                    error_log("Inserted long-term loan ID $new_loan_id for short-term loan ID $short_loan_id");
                    $stmt_insert->close();

                    // Mark short-term loan as paid
                    $sql = "UPDATE short_term_loan SET status = 'paid', current_balance = 0, updated_at = NOW() WHERE id = ?";
                    $stmt_update = $conn->prepare($sql);
                    if (!$stmt_update) {
                        throw new Exception("Prepare failed for short-term loan update: " . $conn->error);
                    }
                    $stmt_update->bind_param("i", $short_loan_id);
                    if (!$stmt_update->execute()) {
                        throw new Exception("Failed to update short-term loan: " . $stmt_update->error);
                    }
                    $affected_rows = $stmt_update->affected_rows;
                    error_log("Updated short-term loan ID $short_loan_id to status='paid', current_balance=0, affected rows: $affected_rows");
                    $stmt_update->close();

                    // Commit transaction
                    $conn->commit();
                    error_log("Transaction committed for loan conversion: short-term ID $short_loan_id to long-term ID $new_loan_id");
                    $success = "Short-term loan converted to long-term loan of " . number_format($loan_amount, 2) . " successfully! Total due: " . number_format($total_due, 2);
                    logActivity($conn, $user_id, 'convert_loan', "Converted short-term loan ID $short_loan_id to long-term loan ID $new_loan_id for member ID $member_id", $member_id);
                    // Redirect to advance_loan.php with success message to refresh the page
                    header("Location: advance_loan.php?success=" . urlencode($success));
                    exit();
                } catch (Exception $e) {
                    $conn->rollback();
                    $error = "Failed to convert loan: " . $e->getMessage();
                    error_log("Loan conversion failed: " . $e->getMessage());
                }
            }
        }
    }
}

// Fetch all groups created by the user
$sql = "SELECT id, group_name FROM groups WHERE created_by = ? ORDER BY group_name";
$stmt_groups = $conn->prepare($sql);
if (!$stmt_groups) {
    error_log("Groups query prepare failed: " . $conn->error);
    die("Error preparing groups query: " . $conn->error);
}
$stmt_groups->bind_param("i", $user_id);
$stmt_groups->execute();
$groups_result = $stmt_groups->get_result();
$groups = $groups_result->fetch_all(MYSQLI_ASSOC);
$stmt_groups->close();
error_log("Fetched " . count($groups) . " groups for user ID $user_id");

// Fetch members with active short-term loans for each group
$group_data = [];
foreach ($groups as &$group) {
    // Fetch members with active short-term loans
    $sql = "SELECT m.id, m.name, m.created_at, COALESCE(SUM(sp.savings_paid), 0) as total_savings 
            FROM members m 
            LEFT JOIN savings_paid sp ON m.id = sp.member_id 
            JOIN short_term_loan stl ON m.id = stl.member_id 
            WHERE m.group_id = ? AND stl.group_id = ? AND stl.status = 'active' 
            GROUP BY m.id, m.name, m.created_at 
            ORDER BY m.name";
    $stmt_members = $conn->prepare($sql);
    if (!$stmt_members) {
        error_log("Members query prepare failed: " . $conn->error);
        die("Error preparing members query: " . $conn->error);
    }
    $stmt_members->bind_param("ii", $group['id'], $group['id']);
    $stmt_members->execute();
    $members_result = $stmt_members->get_result();
    $members = $members_result->fetch_all(MYSQLI_ASSOC);
    $stmt_members->close();

    // Fetch short-term loans for each member
    foreach ($members as &$member) {
        $member['loans'] = [];
        $sql = "SELECT id, loan_amount, current_balance, created_at, updated_at 
                FROM short_term_loan 
                WHERE member_id = ? AND group_id = ? AND status = 'active'";
        $stmt_loans = $conn->prepare($sql);
        if (!$stmt_loans) {
            error_log("Loans query prepare failed: " . $conn->error);
            die("Error preparing loans query: " . $conn->error);
        }
        $stmt_loans->bind_param("ii", $member['id'], $group['id']);
        $stmt_loans->execute();
        $result = $stmt_loans->get_result();
        while ($loan = $result->fetch_assoc()) {
            $member['loans'][] = $loan;
        }
        $stmt_loans->close();
    }

    $group['members'] = $members;
    if (!empty($members)) {
        $group_data[] = $group;
    }
}
error_log("Prepared group_data with " . count($group_data) . " groups");

// Fetch success message from query string
$success = isset($_GET['success']) ? urldecode($_GET['success']) : $success;

// Close the database connection
$conn->close();
error_log("Rendering HTML for advance_loan.php");
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Advance Loan</title>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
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
    .sidebar ul::-webkit-scrollbar-thumb:hover {
      background: rgba(255,255,255,0.7);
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
      background: #f0f2f5;
      display: flex;
      flex-direction: column;
      min-height: 100vh;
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
      position: sticky;
      top: 0;
      z-index: 100;
      margin: 0 30px;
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
    .content-wrapper {
      flex: 1;
      padding: 30px;
      overflow-y: auto;
      scrollbar-width: thin;
      scrollbar-color: rgba(0,0,0,0.3) rgba(0,0,0,0.1);
    }
    .content-wrapper::-webkit-scrollbar {
      width: 8px;
    }
    .content-wrapper::-webkit-scrollbar-track {
      background: rgba(0,0,0,0.1);
      border-radius: 4px;
    }
    .content-wrapper::-webkit-scrollbar-thumb {
      background: rgba(0,0,0,0.3);
      border-radius: 4px;
    }
    .content-wrapper::-webkit-scrollbar-thumb:hover {
      background: rgba(0,0,0,0.5);
    }
    .group-section {
      background: white;
      padding: 25px;
      border-radius: 10px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.05);
      max-width: 1000px;
      margin: 0 auto 30px;
    }
    .group-section h2 {
      font-size: 22px;
      color: #333;
      margin-bottom: 20px;
      font-weight: 600;
    }
    .group-section .action-buttons {
      margin-bottom: 20px;
      display: flex;
      gap: 10px;
      align-items: center;
    }
    .group-section .action-buttons button {
      padding: 10px 20px;
      border: none;
      border-radius: 8px;
      background: #1a2a6c;
      color: white;
      font-size: 14px;
      font-weight: 500;
      cursor: pointer;
      transition: background 0.3s, transform 0.1s;
    }
    .group-section .action-buttons button:hover {
      background: #4b6cb7;
      transform: translateY(-2px);
    }
    .table-container {
      max-height: 400px;
      overflow-y: auto;
      position: relative;
      margin-top: 20px;
      border: 1px solid #e0e0e0;
      border-radius: 8px;
    }
    .group-section table {
      width: 100%;
      border-collapse: collapse;
    }
    .group-section table th, .group-section table td {
      padding: 15px;
      border: 1px solid #e0e0e0;
      text-align: left;
      font-size: 14px;
    }
    .group-section table th {
      background: #1a2a6c;
      color: white;
      font-weight: 600;
      position: sticky;
      top: 0;
      z-index: 10;
    }
    .group-section table tr:nth-child(even) {
      background: #f8f9fa;
    }
    .group-section table .action-buttons button {
      display: inline-block;
      padding: 8px 20px;
      min-width: 120px;
      border-radius: 5px;
      font-size: 13px;
      font-weight: 500;
      text-align: center;
      margin-right: 10px;
      transition: background 0.3s, transform 0.1s;
      border: none;
      cursor: pointer;
      background: #1a2a6c;
      color: #ffffff;
    }
    .group-section table .action-buttons button:hover {
      background: #4b6cb7;
      transform: translateY(-2px);
    }
    .group-section table .action-buttons button:disabled {
      background: #cccccc;
      cursor: not-allowed;
      transform: none;
    }
    .status-active {
      color: #721c24;
      background: #f8d7da;
      padding: 5px 10px;
      border-radius: 5px;
      display: inline-block;
    }
    .modal {
      display: none;
      position: fixed;
      z-index: 1000;
      left: 0;
      top: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.5);
      justify-content: center;
      align-items: center;
    }
    .modal-content {
      background: white;
      padding: 25px;
      border-radius: 10px;
      max-width: 600px;
      width: 90%;
      box-shadow: 0 4px 15px rgba(0,0,0,0.2);
      max-height: 80vh;
      overflow-y: auto;
    }
    .modal-content h2 {
      font-size: 22px;
      color: #333;
      margin-bottom: 20px;
      font-weight: 600;
    }
    .modal-content .close {
      float: right;
      font-size: 24px;
      cursor: pointer;
      color: #ff4d4d;
    }
    .modal-content .close:hover {
      color: #cc0000;
    }
    .modal-content .form-group {
      margin-bottom: 20px;
    }
    .modal-content .form-group label {
      display: block;
      margin-bottom: 8px;
      font-weight: 500;
      color: #333;
    }
    .modal-content .form-group select,
    .modal-content .form-group input {
      width: 100%;
      padding: 12px;
      border: 1px solid #ddd;
      border-radius: 8px;
      font-size: 14px;
      transition: border-color 0.3s;
    }
    .modal-content .form-group select:focus,
    .modal-content .form-group input:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
    }
    .modal-content .form-group input[readonly] {
      background: #f8f9fa;
    }
    .modal-content button {
      width: 100%;
      padding: 12px;
      border: none;
      border-radius: 8px;
      background: #1a2a6c;
      color: white;
      font-size: 16px;
      font-weight: 500;
      cursor: pointer;
      transition: background 0.3s, transform 0.1s;
    }
    .modal-content button:hover {
      background: #4b6cb7;
      transform: translateY(-2px);
    }
    .message {
      text-align: center;
      margin-bottom: 20px;
      padding: 10px;
      border-radius: 5px;
      font-size: 14px;
    }
    .error {
      color: #721c24;
      background: #f8d7da;
      border: 1px solid #f5c6cb;
    }
    .success {
      color: #155724;
      background: #d4edda;
      border: 1px solid #c3e6cb;
    }
    .no-results {
      text-align: center;
      padding: 20px;
      color: #721c24;
      font-size: 14px;
      background: #f8f9fa;
    }
    .group-search, .member-search {
      position: relative;
    }
    .group-search input, .member-search input {
      padding: 10px;
      border: 1px solid #ddd;
      border-radius: 8px;
      font-size: 14px;
      width: 100%;
    }
    .group-search input {
      max-width: 1000px;
    }
    .member-search input {
      max-width: 200px;
    }
    .group-search input:focus, .member-search input:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
    }
    @media (max-width: 768px) {
      .sidebar {
        width: 200px;
      }
      .main-content {
        margin-left: 200px;
      }
      .header {
        flex-direction: column;
        gap: 15px;
        text-align: center;
        margin: 0 20px;
      }
      .header .user-info {
        flex-wrap: wrap;
        justify-content: center;
      }
      .content-wrapper {
        padding: 20px;
      }
      .table-container {
        max-height: 300px;
      }
      .group-section table {
        font-size: 12px;
      }
      .group-section table th, .group-section table td {
        padding: 10px;
      }
      .group-section table .action-buttons button {
        min-width: 100px;
        padding: 6px 12px;
        font-size: 12px;
      }
      .sidebar ul {
        max-height: calc(100vh - 110px);
      }
      .group-search input, .member-search input {
        max-width: 100%;
      }
      .action-buttons {
        flex-direction: column;
        align-items: flex-start;
      }
      .member-search {
        width: 100%;
      }
      .member-search input {
        width: 100%;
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
      .header {
        margin: 0 10px;
      }
      .content-wrapper {
        padding: 10px;
      }
      .table-container {
        max-height: 250px;
      }
      .group-section table .action-buttons button {
        min-width: 90px;
        padding: 5px 10px;
        font-size: 11px;
      }
      .sidebar ul {
        max-height: 300px;
      }
      .group-search input, .member-search input {
        padding: 8px;
        font-size: 12px;
      }
    }
  </style>
</head>
<body>
  <!-- Sidebar -->
  <div class="sidebar">
    <h2>WEMA EMPOWERMENT</h2>
    <ul>
      <li><a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
      <li><a href="registergroup.php"><i class="fas fa-users"></i> Groups</a></li>
      <li><a href="grouplists.php"><i class="fas fa-list"></i> Group Lists</a></li>
      <li><a href="booster.php"><i class="fas fa-rocket"></i> Booster</a></li>
      <li><a href="shorttermloans.php"><i class="fas fa-money-bill-wave"></i> Short-Term Loans</a></li>
      <li><a href="longtermloans.php"><i class="fas fa-hand-holding-usd"></i> Long-Term Loans</a></li>
      <li><a href="loan_payments.php"><i class="fas fa-credit-card"></i> Loan Payments</a></li>
      <li><a href="advance_loan.php"><i class="fas fa-arrow-right"></i> Advance → Loan</a></li>
      <li><a href="project.php"><i class="fas fa-user-cog"></i> Project</a></li>
      <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
    </ul>
  </div>

  <!-- Main Content -->
  <div class="main-content">
    <!-- Header -->
    <div class="header">
      <h1>Advance Loan</h1>
      <div class="user-info">
        <i class="fas fa-calendar-alt"></i>
        <span></span>
        <i class="fas fa-bell"></i>
        <a href="settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
        <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        <span class="status">online</span>
        <a href="dashboard.php?logout=true" class="logout">Logout</a>
      </div>
    </div>

    <!-- Content Wrapper for Scrollable Area -->
    <div class="content-wrapper">
      <!-- Group Search -->
      <div class="group-search" style="margin-bottom: 20px; max-width: 1000px; margin-left: auto; margin-right: auto;">
        <input type="text" id="groupSearch" placeholder="Search groups..." style="padding: 10px; width: 100%; border: 1px solid #ddd; border-radius: 8px; font-size: 14px;">
      </div>
      <div id="noGroupResults" class="no-results" style="display: none;">No groups found.</div>

      <!-- Display Groups and Members -->
      <?php if (count($group_data) > 0): ?>
        <?php foreach ($group_data as $group): ?>
          <div class="group-section" data-group-id="<?php echo $group['id']; ?>">
            <h2>Short-Term Loans for Members in <?php echo htmlspecialchars($group['group_name']); ?></h2>
            <div class="action-buttons">
              <input type="text" class="member-search" data-group-id="<?php echo $group['id']; ?>" placeholder="Search members..." style="padding: 10px; width: 200px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px;">
            </div>
            <div class="table-container">
              <table>
                <thead>
                  <tr>
                    <th>Member Name</th>
                    <th>Loan Amount</th>
                    <th>Current Balance</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody id="memberTableBody-<?php echo $group['id']; ?>" class="member-table-body">
                  <?php foreach ($group['members'] as $member): ?>
                    <?php foreach ($member['loans'] as $loan): ?>
                      <tr data-member-id="<?php echo $member['id']; ?>" data-member-name="<?php echo htmlspecialchars(strtolower($member['name'])); ?>">
                        <td><?php echo htmlspecialchars($member['name']); ?></td>
                        <td><?php echo number_format($loan['loan_amount'], 2); ?></td>
                        <td><?php echo number_format($loan['current_balance'], 2); ?></td>
                        <td>
                          <span class="status-active">Active</span>
                        </td>
                        <td class="action-buttons">
                          <button class="convert-loan-btn" 
                                  data-loan-id="<?php echo $loan['id']; ?>" 
                                  data-member-id="<?php echo $member['id']; ?>" 
                                  data-group-id="<?php echo $group['id']; ?>" 
                                  data-loan-amount="<?php echo $loan['current_balance']; ?>">
                            Convert to Long-Term
                          </button>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endforeach; ?>
                </tbody>
              </table>
              <div class="no-results" id="noMemberResults-<?php echo $group['id']; ?>" style="display: none;">No members found.</div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="group-section">
          <p>No active short-term loans found in your groups.</p>
        </div>
      <?php endif; ?>
      <?php if (isset($error)): ?>
        <div class="message error"><?php echo htmlspecialchars($error); ?></div>
      <?php elseif (isset($success)): ?>
        <div class="message success"><?php echo htmlspecialchars($success); ?></div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Modal for Converting Loan -->
  <div id="convertModal" class="modal">
    <div class="modal-content">
      <span class="close">×</span>
      <h2>Convert Short-Term to Long-Term Loan</h2>
      <form method="POST" action="">
        <input type="hidden" name="short_loan_id" id="short_loan_id">
        <input type="hidden" name="member_id" id="member_id">
        <input type="hidden" name="group_id" id="group_id">
        <div class="form-group">
          <label for="loan_amount">Loan Amount (Short-Term Current Balance)</label>
          <input type="number" name="loan_amount" id="loan_amount" step="0.01" readonly>
        </div>
        <div class="form-group">
          <label for="payment_time">Payment Time (Months, minimum 6)</label>
          <input type="number" name="payment_time" id="payment_time" min="6" required>
        </div>
        <div class="form-group">
          <label for="interest_rate">Interest Rate (% per month)</label>
          <select name="interest_rate" id="interest_rate" required>
            <option value="1.0">1.0%</option>
            <option value="1.5">1.5%</option>
          </select>
        </div>
        <div class="form-group">
          <label for="total_due">Total Payable (Long-Term)</label>
          <input type="text" id="total_due" readonly>
        </div>
        <button type="submit" name="convert_loan">Convert Loan</button>
      </form>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      // Get modal elements
      const convertModal = document.getElementById("convertModal");
      const convertCloseModal = convertModal.getElementsByClassName("close")[0];
      const shortLoanIdInput = document.getElementById("short_loan_id");
      const memberIdInput = document.getElementById("member_id");
      const groupIdInput = document.getElementById("group_id");
      const loanAmountInput = document.getElementById("loan_amount");
      const paymentTimeInput = document.getElementById("payment_time");
      const interestRateSelect = document.getElementById("interest_rate");
      const totalDueInput = document.getElementById("total_due");

      // Get all convert loan buttons
      const convertLoanButtons = document.querySelectorAll(".convert-loan-btn");

      // Debug: Log number of buttons found
      console.log(`Found ${convertLoanButtons.length} convert-loan-btn elements`);

      // Convert Loan Button: Open the Convert Loan modal
      convertLoanButtons.forEach(btn => {
        btn.addEventListener("click", function(event) {
          event.preventDefault();
          console.log("Convert button clicked:", this);
          const loanId = this.getAttribute("data-loan-id");
          const memberId = this.getAttribute("data-member-id");
          const groupId = this.getAttribute("data-group-id");
          const loanAmount = parseFloat(this.getAttribute("data-loan-amount"));

          console.log(`Loan ID: ${loanId}, Member ID: ${memberId}, Group ID: ${groupId}, Loan Amount: ${loanAmount}`);

          shortLoanIdInput.value = loanId;
          memberIdInput.value = memberId;
          groupIdInput.value = groupId;
          loanAmountInput.value = loanAmount.toFixed(2);
          paymentTimeInput.value = "";
          interestRateSelect.value = "1.5";
          calculateTotalDue();
          convertModal.style.display = "flex";
        });
      });

      // Calculate total due based on inputs
      function calculateTotalDue() {
        const loanAmount = parseFloat(loanAmountInput.value) || 0;
        const paymentTime = parseInt(paymentTimeInput.value) || 0;
        const interestRate = parseFloat(interestRateSelect.value) || 0;
        const monthlyInterestRate = interestRate / 100;
        const totalInterestRate = monthlyInterestRate * paymentTime;
        const totalDue = loanAmount * (1 + totalInterestRate);
        totalDueInput.value = totalDue.toFixed(2);
      }

      // Event listeners for real-time calculation
      paymentTimeInput.addEventListener("input", calculateTotalDue);
      interestRateSelect.addEventListener("change", calculateTotalDue);

      // Close Modal
      convertCloseModal.addEventListener("click", function() {
        console.log("Close modal clicked");
        convertModal.style.display = "none";
      });

      // Close modal when clicking outside
      window.addEventListener("click", function(event) {
        if (event.target === convertModal) {
          console.log("Clicked outside modal");
          convertModal.style.display = "none";
        }
      });

      // Group Search Functionality
      const groupSearch = document.getElementById("groupSearch");
      const noGroupResults = document.getElementById("noGroupResults");
      groupSearch.addEventListener('input', function() {
        const searchTerm = this.value.trim().toLowerCase();
        const groupSections = document.getElementsByClassName('group-section');
        let hasResults = false;

        Array.from(groupSections).forEach(section => {
          const groupName = section.querySelector('h2').textContent.toLowerCase();
          if (groupName.includes(searchTerm)) {
            section.style.display = 'block';
            hasResults = true;
          } else {
            section.style.display = 'none';
          }
        });

        noGroupResults.style.display = hasResults ? 'none' : 'block';
      });

      // Member Search Functionality
      const memberSearchInputs = document.getElementsByClassName("member-search");
      for (let input of memberSearchInputs) {
        input.addEventListener('input', function() {
          const groupId = this.getAttribute('data-group-id');
          const searchTerm = this.value.trim().toLowerCase();
          const groupSection = document.querySelector(`.group-section[data-group-id="${groupId}"]`);
          const rows = groupSection.querySelectorAll('.member-table-body tr');
          const noMemberResults = groupSection.querySelector(`#noMemberResults-${groupId}`);
          let hasResults = false;

          Array.from(rows).forEach(row => {
            const memberName = row.getAttribute('data-member-name').toLowerCase();
            if (memberName.includes(searchTerm)) {
              row.style.display = '';
              hasResults = true;
            } else {
              row.style.display = 'none';
            }
          });

          noMemberResults.style.display = hasResults ? 'none' : 'block';
        });
      }
    });
  </script>
</body>
</html>