<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

// Include the helper function for logging activities
include 'utils.php';

// Database connection
$servername = "localhost";
$username = "u736339932_root";
$password = "Masaka@966";
$dbname = "u736339932_sacco";
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

$user_id = (int)$_SESSION['user_id'];

// Fetch profile picture and full name
$sql = "SELECT profile_picture, full_name FROM users WHERE id = ?";
$stmt_profile = $conn->prepare($sql);
$stmt_profile->bind_param("i", $user_id);
$stmt_profile->execute();
$result = $stmt_profile->get_result();
$user = $result->fetch_assoc();
$stmt_profile->close();
$profile_picture = $user['profile_picture'] ? htmlspecialchars($user['profile_picture']) : 'https://via.placeholder.com/30';
$_SESSION['full_name'] = $user['full_name'];

// Function to fetch loans for a member
function fetchLoans($conn, $member_id, $group_id, $loan_type) {
    $table = $loan_type == 'short_term' ? 'short_term_loan' : 'long_term_loan';
    $payment_table = $loan_type == 'short_term' ? 'short_term_loan_payments' : 'long_term_loan_payments';
    $sql = $loan_type == 'short_term' ?
        "SELECT id, loan_amount, interest_rate, payment_time, current_balance, status 
         FROM $table 
         WHERE member_id = ? AND group_id = ? AND status = 'active'" :
        "SELECT id, loan_amount, interest_rate, payment_time, payable_months, current_balance, total_due, status 
         FROM $table 
         WHERE member_id = ? AND group_id = ? AND status = 'active'";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $member_id, $group_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $loans = [];
    while ($loan = $result->fetch_assoc()) {
        // Calculate total payments from payment history
        $sql_payments = "SELECT SUM(payment_amount) as total_payments 
                         FROM $payment_table 
                         WHERE loan_id = ?";
        $stmt_payments = $conn->prepare($sql_payments);
        $stmt_payments->bind_param("i", $loan['id']);
        $stmt_payments->execute();
        $payment_result = $stmt_payments->get_result();
        $payment_data = $payment_result->fetch_assoc();
        $total_payments = (float)($payment_data['total_payments'] ?? 0);
        $stmt_payments->close();

        // Set display_balance
        $loan['display_balance'] = (float)($loan_type == 'short_term' ? $loan['current_balance'] : $loan['total_due']);

        // Corrected loan_plus_interest calculation
        if ($loan_type == 'long_term') {
            $monthly_interest_rate = (float)$loan['interest_rate'] / 100;
            $total_interest = $loan['loan_amount'] * $monthly_interest_rate * $loan['payable_months'];
            $loan['loan_plus_interest'] = round(max(0, $loan['loan_amount'] + $total_interest - $total_payments), 2);
        } else {
            // For short-term, assume fixed interest or adjust as per your logic
            $loan['loan_plus_interest'] = round(max(0, $loan['loan_amount'] * (1 + ((float)$loan['interest_rate'] / 100)) - $total_payments), 2);
        }

        // Validate loan_plus_interest
        if ($loan['loan_plus_interest'] > 1000000) {
            error_log("Anomalous loan_plus_interest for loan_id={$loan['id']}: {$loan['loan_plus_interest']}");
            $loan['loan_plus_interest'] = $loan['display_balance']; // Fallback
        }

        // Corrected payable months for long-term loans
        if ($loan_type == 'long_term' && $loan['interest_rate'] > 0 && $loan['loan_amount'] > 0) {
            $interest_rate = (float)$loan['interest_rate'] / 100;
            $payable_months = ($loan['loan_plus_interest'] / $loan['loan_amount'] - 1) / $interest_rate;
            $loan['payable_months'] = ($payable_months >= 0 && $payable_months <= 120) ? round($payable_months) : '-';
        } else {
            $loan['payable_months'] = '-'; // Placeholder for short-term loans or invalid cases
        }

        $loan['type'] = $loan_type;

        $loans[] = $loan;
    }
    $stmt->close();
    return $loans;
}

// Handle payment submission
$error = null;
$success = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_payment'])) {
    // Safely retrieve and validate inputs
    $payment_amount = filter_input(INPUT_POST, 'payment_amount', FILTER_VALIDATE_FLOAT);
    $payment_date = trim(htmlspecialchars($_POST['payment_date'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    $loan_type = trim(htmlspecialchars($_POST['loan_type'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    $loan_id = (int)$_POST['loan_id'];
    $group_id = (int)$_POST['group_id'];
    $member_id = (int)$_POST['member_id'];

    // Validate payment_date format (YYYY-MM-DD)
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payment_date) || !strtotime($payment_date)) {
        $error = "Invalid payment date format!";
    } elseif ($payment_amount === false || $payment_amount <= 0) {
        $error = "Payment amount must be a valid number greater than 0!";
    } elseif (empty($loan_type) || !in_array($loan_type, ['short_term', 'long_term'])) {
        $error = "Invalid loan type!";
    } else {
        // Determine table based on loan type
        $table = $loan_type == 'short_term' ? 'short_term_loan' : 'long_term_loan';
        $payment_table = $loan_type == 'short_term' ? 'short_term_loan_payments' : 'long_term_loan_payments';

        // Verify loan exists and user has permission
        $sql = $loan_type == 'short_term' ?
            "SELECT l.current_balance, l.status, l.member_id, l.group_id 
             FROM $table l 
             JOIN groups g ON l.group_id = g.id 
             WHERE l.id = ? AND l.group_id = ? AND l.member_id = ? AND g.created_by = ? AND l.status = 'active'" :
            "SELECT l.current_balance, l.total_due, l.status, l.member_id, l.group_id, l.loan_amount, l.interest_rate, l.payable_months 
             FROM $table l 
             JOIN groups g ON l.group_id = g.id 
             WHERE l.id = ? AND l.group_id = ? AND l.member_id = ? AND g.created_by = ? AND l.status = 'active'";
        $stmt_verify = $conn->prepare($sql);
        $stmt_verify->bind_param("iiii", $loan_id, $group_id, $member_id, $user_id);
        $stmt_verify->execute();
        $result = $stmt_verify->get_result();
        if ($result->num_rows === 0) {
            $error = "Loan not found, already paid, or you do not have permission!";
        } else {
            $loan = $result->fetch_assoc();
            $current_balance = (float)$loan['current_balance'];
            $total_due = $loan_type == 'long_term' ? (float)$loan['total_due'] : null;

            // Check for duplicate payment
            $sql_check = "SELECT COUNT(*) as count FROM $payment_table 
                          WHERE loan_id = ? AND payment_amount = ? AND payment_date = ?";
            $stmt_check = $conn->prepare($sql_check);
            $stmt_check->bind_param("ids", $loan_id, $payment_amount, $payment_date);
            $stmt_check->execute();
            $check_result = $stmt_check->get_result()->fetch_assoc();
            $stmt_check->close();
            if ($check_result['count'] > 0) {
                $error = "Duplicate payment detected!";
            } else {
                $conn->begin_transaction();
                try {
                    // Calculate total payments including the new one
                    $sql_payments = "SELECT SUM(payment_amount) as total_payments 
                                     FROM $payment_table WHERE loan_id = ?";
                    $stmt_payments = $conn->prepare($sql_payments);
                    $stmt_payments->bind_param("i", $loan_id);
                    $stmt_payments->execute();
                    $existing_payments = (float)$stmt_payments->get_result()->fetch_assoc()['total_payments'];
                    $stmt_payments->close();
                    $new_total_payments = $existing_payments + $payment_amount;

                    if ($loan_type == 'long_term') {
                        // Recalculate total_due based on original loan + interest - total payments
                        $monthly_interest_rate = (float)$loan['interest_rate'] / 100;
                        $total_interest = $loan['loan_amount'] * $monthly_interest_rate * $loan['payable_months'];
                        $new_total_due = round(max(0, $loan['loan_amount'] + $total_interest - $new_total_payments), 2);
                        $new_balance = $current_balance; // Preserve current_balance
                        $new_status = $new_total_due <= 0 ? 'paid' : 'active';

                        // Validate new_total_due
                        if ($new_total_due > 1000000) {
                            throw new Exception("Total due exceeds maximum allowed limit of 1,000,000!");
                        }
                    } else {
                        $new_balance = round(max(0, $current_balance - $payment_amount), 2);
                        $new_total_due = null;
                        $new_status = $new_balance <= 0 ? 'paid' : 'active';

                        // Validate new_balance
                        if ($new_balance > 1000000) {
                            throw new Exception("Current balance exceeds maximum allowed limit of 1,000,000!");
                        }
                    }

                    // Update loan balance/status
                    $sql = $loan_type == 'long_term' ?
                        "UPDATE $table SET total_due = ?, status = ?, updated_at = NOW() WHERE id = ?" :
                        "UPDATE $table SET current_balance = ?, status = ?, updated_at = NOW() WHERE id = ?";
                    $stmt_update = $conn->prepare($sql);
                    if ($loan_type == 'long_term') {
                        $stmt_update->bind_param("dsi", $new_total_due, $new_status, $loan_id);
                    } else {
                        $stmt_update->bind_param("dsi", $new_balance, $new_status, $loan_id);
                    }
                    if (!$stmt_update->execute()) {
                        throw new Exception("Failed to update loan: " . $stmt_update->error);
                    }
                    $stmt_update->close();

                    // Insert payment record
                    $sql = "INSERT INTO $payment_table (loan_id, group_id, member_id, payment_amount, payment_date, created_at) 
                            VALUES (?, ?, ?, ?, ?, NOW())";
                    $stmt_insert = $conn->prepare($sql);
                    $stmt_insert->bind_param("iiids", $loan_id, $group_id, $member_id, $payment_amount, $payment_date);
                    if (!$stmt_insert->execute()) {
                        throw new Exception("Failed to record payment: " . $stmt_insert->error);
                    }
                    $stmt_insert->close();

                    // Commit transaction
                    $conn->commit();
                    $success = "Payment of " . number_format($payment_amount, 2) . " recorded successfully!";
                    logActivity($conn, $user_id, 'add_payment', "Added payment of " . number_format($payment_amount, 2) . " for loan ID $loan_id ($loan_type)", $member_id);
                    header("Location: loan_payments.php?success=" . urlencode($success));
                    exit();
                } catch (Exception $e) {
                    $conn->rollback();
                    $error = $e->getMessage();
                    error_log("Payment processing failed: " . $e->getMessage());
                }
            }
        }
        $stmt_verify->close();
    }
}

// Fetch success message from query string
$success = isset($_GET['success']) ? urldecode($_GET['success']) : $success;

// Fetch all groups created by the user
$sql = "SELECT id, group_name FROM groups WHERE created_by = ? ORDER BY group_name";
$stmt_groups = $conn->prepare($sql);
$stmt_groups->bind_param("i", $user_id);
$stmt_groups->execute();
$groups_result = $stmt_groups->get_result();
$groups = $groups_result->fetch_all(MYSQLI_ASSOC);
$stmt_groups->close();

// Fetch members and loans for each group
$group_data = [];
foreach ($groups as &$group) {
    // Fetch members for this group
    $sql = "SELECT m.id, m.name FROM members m WHERE m.group_id = ? ORDER BY m.name";
    $stmt_members = $conn->prepare($sql);
    $stmt_members->bind_param("i", $group['id']);
    $stmt_members->execute();
    $members_result = $stmt_members->get_result();
    $members = $members_result->fetch_all(MYSQLI_ASSOC);
    $stmt_members->close();

    // Fetch loans for each member
    foreach ($members as &$member) {
        $member['short_term_loans'] = fetchLoans($conn, $member['id'], $group['id'], 'short_term');
        $member['long_term_loans'] = fetchLoans($conn, $member['id'], $group['id'], 'long_term');
    }
    $group['members'] = $members;
    $group_data[] = $group;
}

// Close the database connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Loan Payments</title>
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
    .group-section table .action-buttons a, .group-section table .action-buttons button {
      display: inline-block;
      padding: 8px 20px;
      min-width: 120px;
      border-radius: 5px;
      font-size: 13px;
      font-weight: 500;
      text-decoration: none;
      text-align: center;
      margin-right: 10px;
      transition: background 0.3s, transform 0.1s;
      white-space: nowrap;
      border: none;
      cursor: pointer;
    }
    .group-section table .action-buttons a.view-history-btn {
      background: #1a2a6c;
      color: #ffffff;
    }
    .group-section table .action-buttons a.view-history-btn:hover {
      background: #4b6cb7;
      transform: translateY(-2px);
    }
    .group-section table .action-buttons button.add-payment-btn {
      background: #28a745;
      color: #ffffff;
    }
    .group-section table .action-buttons button.add-payment-btn:hover {
      background: #218838;
      transform: translateY(-2px);
    }
    .status-paid {
      color: #155724;
      background: #d4edda;
      padding: 5px 10px;
      border-radius: 5px;
      display: inline-block;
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
    .modal-content .table-container {
      max-height: 300px;
      overflow-y: auto;
      position: relative;
      margin-top: 20px;
      border: 1px solid #e0e0e0;
      border-radius: 8px;
    }
    .modal-content table {
      width: 100%;
      border-collapse: collapse;
    }
    .modal-content table th, .modal-content table td {
      padding: 10px;
      border: 1px solid #e0e0e0;
      text-align: left;
      font-size: 14px;
    }
    .modal-content table th {
      background: #1a2a6c;
      color: white;
      font-weight: 600;
      position: sticky;
      top: 0;
      z-index: 10;
    }
    .modal-content table tr:nth-child(even) {
      background: #f8f9fa;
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
    .group-search, .member-search {
      position: relative;
    }
    .group-search input, .member-search input {
      padding: 10px;
      border: 1px solid #ddd;
      border-radius: 8px;
      font-size: 14px;
      width: 100%;
      max-width: 300px;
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
      .group-section table .action-buttons a, .group-section table .action-buttons button {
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
      .group-section table .action-buttons a, .group-section table .action-buttons button {
        min-width: 90px;
        padding: 5px 10px;
        font-size: 11px;
      }
      .sidebar ul {
        max-height: 300px;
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
      <li><a href="mass_entry.php"><i class="fas fa-file-import"></i> Mass Entry</a></li>
      <li><a href="mass_entry_history.php"><i class="fas fa-history"></i> Entry History</a></li>
      <li><a href="booster.php"><i class="fas fa-rocket"></i> Booster</a></li>
      <li><a href="shorttermloans.php"><i class="fas fa-money-bill-wave"></i> Short-Term Loans</a></li>
      <li><a href="longtermloans.php"><i class="fas fa-hand-holding-usd"></i> Long-Term Loans</a></li>
      <li><a href="loan_payments.php"><i class="fas fa-credit-card"></i> Loan Payments</a></li>
      <li><a href="advance_loan.php"><i class="fas fa-arrow-right"></i> Advance → Loan</a></li>
      <li><a href="project.php"><i class="fas fa-project-diagram"></i> Projects</a></li>
      <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
    </ul>
  </div>

  <!-- Main Content -->
  <div class="main-content">
    <!-- Header -->
    <div class="header">
      <h1>Loan Payments</h1>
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
      <!-- Display Groups and Members -->
      <?php if (count($group_data) > 0): ?>
        <?php foreach ($group_data as $group): ?>
          <div class="group-section" data-group-id="<?php echo $group['id']; ?>">
            <h2>Loan Payments for Members in <?php echo htmlspecialchars($group['group_name']); ?></h2>
            <div class="action-buttons">
              <button class="add-payment-btn" data-group-id="<?php echo $group['id']; ?>">Add Payment</button>
              <input type="text" class="member-search" data-group-id="<?php echo $group['id']; ?>" placeholder="Search members..." style="padding: 10px; width: 200px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px;">
            </div>
            <?php
            $has_loans = false;
            foreach ($group['members'] as $member) {
                if (!empty($member['short_term_loans']) || !empty($member['long_term_loans'])) {
                    $has_loans = true;
                    break;
                }
            }
            ?>
            <?php if ($has_loans): ?>
              <div class="table-container">
                <table>
                  <thead>
                    <tr>
                      <th>Member Name</th>
                      <th>Loan Type</th>
                      <th>Loan Amount</th>
                      <th>Loan+Interest</th>
                      <th>Balance</th>
                      <th>Payable Months</th>
                      <th>Status</th>
                      <th>Actions</th>
                    </tr>
                  </thead>
                  <tbody class="member-table-body">
                    <?php foreach ($group['members'] as $member): ?>
                      <?php foreach ($member['short_term_loans'] as $loan): ?>
                        <tr data-member-id="<?php echo $member['id']; ?>" data-member-name="<?php echo strtolower(htmlspecialchars($member['name'])); ?>">
                          <td><?php echo htmlspecialchars($member['name']); ?></td>
                          <td>Short-Term</td>
                          <td><?php echo number_format($loan['loan_amount'], 2); ?></td>
                          <td><?php echo number_format($loan['loan_plus_interest'], 2); ?></td>
                          <td><?php echo number_format($loan['display_balance'], 2); ?></td>
                          <td><?php echo htmlspecialchars($loan['payable_months']); ?></td>
                          <td>
                            <span class="<?php echo $loan['status'] == 'paid' ? 'status-paid' : 'status-active'; ?>">
                              <?php echo ucfirst($loan['status']); ?>
                            </span>
                          </td>
                          <td class="action-buttons">
                            <a href="#" class="view-history-btn" data-loan-id="<?php echo $loan['id']; ?>" data-loan-type="<?php echo $loan['type']; ?>">View History</a>
                            <button class="add-payment-btn" 
                                    data-loan-id="<?php echo $loan['id']; ?>" 
                                    data-group-id="<?php echo $group['id']; ?>" 
                                    data-member-id="<?php echo $member['id']; ?>" 
                                    data-loan-type="<?php echo $loan['type']; ?>">Add Payment</button>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                      <?php foreach ($member['long_term_loans'] as $loan): ?>
                        <tr data-member-id="<?php echo $member['id']; ?>" data-member-name="<?php echo strtolower(htmlspecialchars($member['name'])); ?>">
                          <td><?php echo htmlspecialchars($member['name']); ?></td>
                          <td>Long-Term</td>
                          <td><?php echo number_format($loan['loan_amount'], 2); ?></td>
                          <td><?php echo number_format($loan['loan_plus_interest'], 2); ?></td>
                          <td><?php echo number_format($loan['display_balance'], 2); ?></td>
                          <td><?php echo htmlspecialchars($loan['payable_months']); ?></td>
                          <td>
                            <span class="<?php echo $loan['status'] == 'paid' ? 'status-paid' : 'status-active'; ?>">
                              <?php echo ucfirst($loan['status']); ?>
                            </span>
                          </td>
                          <td class="action-buttons">
                            <a href="#" class="view-history-btn" data-loan-id="<?php echo $loan['id']; ?>" data-loan-type="<?php echo $loan['type']; ?>">View History</a>
                            <button class="add-payment-btn" 
                                    data-loan-id="<?php echo $loan['id']; ?>" 
                                    data-group-id="<?php echo $group['id']; ?>" 
                                    data-member-id="<?php echo $member['id']; ?>" 
                                    data-loan-type="<?php echo $loan['type']; ?>">Add Payment</button>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php else: ?>
              <p>No active loans found for members in this group.</p>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="group-section">
          <p>No groups found. Register a group to get started.</p>
        </div>
      <?php endif; ?>
      <?php if (isset($error)): ?>
        <div class="message error"><?php echo htmlspecialchars($error); ?></div>
      <?php elseif (isset($success)): ?>
        <div class="message success"><?php echo htmlspecialchars($success); ?></div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Modal for Adding Payment -->
  <div id="paymentModal" class="modal">
    <div class="modal-content">
      <span class="close">×</span>
      <h2>Add Loan Payment</h2>
      <?php if (isset($error)): ?>
        <div class="message error"><?php echo htmlspecialchars($error); ?></div>
      <?php elseif (isset($success)): ?>
        <div class="message success"><?php echo htmlspecialchars($success); ?></div>
      <?php endif; ?>
      <form method="POST" action="" id="paymentForm">
        <input type="hidden" name="loan_id" id="modal_loan_id">
        <input type="hidden" name="group_id" id="modal_group_id">
        <input type="hidden" name="member_id" id="modal_member_id">
        <input type="hidden" name="loan_type" id="modal_loan_type">
        <div class="form-group">
          <label for="payment_amount">Payment Amount</label>
          <input type="number" name="payment_amount" id="payment_amount" step="0.01" min="0.01" required>
        </div>
        <div class="form-group">
          <label for="payment_date">Payment Date</label>
          <input type="date" name="payment_date" id="payment_date" required>
        </div>
        <button type="submit" name="add_payment">Add Payment</button>
      </form>
    </div>
  </div>

  <!-- Modal for Viewing Payment History -->
  <div id="historyModal" class="modal">
    <div class="modal-content">
      <span class="close">×</span>
      <h2>Payment History</h2>
      <div class="table-container">
        <table id="historyTable">
          <thead>
            <tr>
              <th>Payment Amount</th>
              <th>Payment Date</th>
              <th>Recorded At</th>
            </tr>
          </thead>
          <tbody id="historyTableBody">
            <!-- Payment history will be populated via fetch_payment_history.php -->
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <script>
    // Modal elements
    const paymentModal = document.getElementById("paymentModal");
    const paymentCloseModal = paymentModal.getElementsByClassName("close")[0];
    const historyModal = document.getElementById("historyModal");
    const historyCloseModal = historyModal.getElementsByClassName("close")[0];
    const historyTableBody = document.getElementById("historyTableBody");
    const paymentForm = document.getElementById("paymentForm");

    // Search elements
    const groupSearch = document.getElementById("groupSearch");
    const memberSearchInputs = document.getElementsByClassName("member-search");

    // Button elements
    const addPaymentButtons = document.getElementsByClassName("add-payment-btn");
    const viewHistoryButtons = document.getElementsByClassName("view-history-btn");

    // Function to open payment modal
    function openPaymentModal({ groupId, loanId = '', memberId = '', loanType = '' }) {
        document.getElementById("modal_loan_id").value = loanId;
        document.getElementById("modal_group_id").value = groupId;
        document.getElementById("modal_member_id").value = memberId;
        document.getElementById("modal_loan_type").value = loanType;
        document.getElementById("payment_amount").value = '';
        document.getElementById("payment_date").value = '';
        paymentModal.style.display = "flex";
    }

    // Function to close modals
    function closeModal(modal) {
        modal.style.display = "none";
    }

    // Add event listeners for add payment buttons
    Array.from(addPaymentButtons).forEach(btn => {
        btn.addEventListener("click", function() {
            openPaymentModal({
                groupId: this.getAttribute("data-group-id"),
                loanId: this.getAttribute("data-loan-id"),
                memberId: this.getAttribute("data-member-id"),
                loanType: this.getAttribute("data-loan-type")
            });
        });
    });

    // Validate form before submission
    paymentForm.addEventListener("submit", function(event) {
        const paymentAmount = parseFloat(document.getElementById("payment_amount").value);
        const paymentDate = document.getElementById("payment_date").value;
        const loanType = document.getElementById("modal_loan_type").value;

        if (isNaN(paymentAmount) || paymentAmount <= 0) {
            event.preventDefault();
            alert("Payment amount must be a number greater than 0!");
            return;
        }
        if (!paymentDate || !/^\d{4}-\d{2}-\d{2}$/.test(paymentDate)) {
            event.preventDefault();
            alert("Invalid payment date format!");
            return;
        }
        if (!loanType || !['short_term', 'long_term'].includes(loanType)) {
            event.preventDefault();
            alert("Invalid loan type!");
            return;
        }
    });

    // Close modals
    paymentCloseModal.addEventListener("click", () => closeModal(paymentModal));
    historyCloseModal.addEventListener("click", () => closeModal(historyModal));
    window.addEventListener("click", function(event) {
        if (event.target === paymentModal) closeModal(paymentModal);
        if (event.target === historyModal) closeModal(historyModal);
    });

    // Fetch and display payment history
    Array.from(viewHistoryButtons).forEach(btn => {
        btn.addEventListener("click", function(e) {
            e.preventDefault();
            const loanId = this.getAttribute("data-loan-id");
            const loanType = this.getAttribute("data-loan-type");
            fetch('fetch_payment_history.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `loan_id=${loanId}&loan_type=${loanType}`
            })
            .then(response => response.json())
            .then(data => {
                historyTableBody.innerHTML = data.length > 0 ? 
                    data.map(payment => `
                        <tr>
                            <td>${parseFloat(payment.payment_amount).toFixed(2)}</td>
                            <td>${payment.payment_date}</td>
                            <td>${payment.created_at}</td>
                        </tr>
                    `).join('') : 
                    '<tr><td colspan="3">No payment history found.</td></tr>';
                historyModal.style.display = "flex";
            })
            .catch(error => {
                console.error('Error fetching payment history:', error);
                historyTableBody.innerHTML = '<tr><td colspan="3">Error loading payment history.</td></tr>';
                historyModal.style.display = "flex";
            });
        });
    });

    // Group Search Functionality
    groupSearch.addEventListener('input', function() {
        const searchTerm = this.value.toLowerCase();
        Array.from(document.getElementsByClassName('group-section')).forEach(section => {
            const groupName = section.querySelector('h2').textContent.toLowerCase();
            section.style.display = groupName.includes(searchTerm) ? 'block' : 'none';
        });
    });

    // Member Search Functionality
    Array.from(memberSearchInputs).forEach(input => {
        input.addEventListener('input', function() {
            const groupId = this.getAttribute('data-group-id');
            const searchTerm = this.value.toLowerCase();
            const rows = document.querySelector(`.group-section[data-group-id="${groupId}"] .member-table-body tr`);
            Array.from(rows).forEach(row => {
                const memberName = row.getAttribute('data-member-name').toLowerCase();
                row.style.display = memberName.includes(searchTerm) ? '' : 'none';
            });
        });
    });
  </script>
</body>
</html>