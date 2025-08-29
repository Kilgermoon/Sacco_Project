<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Log start of script
error_log("Starting longtermloans.php");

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
$servername = "localhost";
$username = "u736339932_root";
$password = "Masaka@966";
$dbname = "u736339932_sacco";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");
error_log("Database connected successfully");

// Set max loan multiplier to 3
$long_term_max_loan_multiplier = 3;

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

// Handle loan assignment
$error = null;
$success = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_loan'])) {
    error_log("Assign Loan POST: " . print_r($_POST, true));
    $member_id = (int)$_POST['member_id'];
    $group_id = (int)$_POST['group_id'];
    $loan_amount = (float)$_POST['loan_amount'];
    $payable_months = (int)$_POST['payable_months'];
    $interest_rate = (float)$_POST['interest_rate'];

    // Validate inputs
    if ($loan_amount <= 0 || $loan_amount > 1000000) {
        $error = "Loan amount must be between 0 and 1,000,000!";
    } elseif ($payable_months < 6) {
        $error = "Payable months must be at least 6!";
    } elseif (!in_array($interest_rate, [1.0, 1.5])) {
        $error = "Invalid interest rate selected!";
    } else {
        // Check if member is eligible and has no active loans
        $sql = "SELECT m.created_at, COALESCE(SUM(sp.savings_paid), 0) as total_savings,
                (SELECT COUNT(*) FROM long_term_loan ltl WHERE ltl.member_id = m.id AND ltl.group_id = m.group_id AND ltl.status = 'active') as active_loans
                FROM members m 
                LEFT JOIN savings_paid sp ON m.id = sp.member_id 
                WHERE m.id = ? AND m.group_id = ?
                GROUP BY m.id";
        $stmt_eligibility = $conn->prepare($sql);
        if (!$stmt_eligibility) {
            error_log("Eligibility query prepare failed: " . $conn->error);
            die("Error preparing eligibility query: " . $conn->error);
        }
        $stmt_eligibility->bind_param("ii", $member_id, $group_id);
        $stmt_eligibility->execute();
        $result = $stmt_eligibility->get_result();
        $eligibility = $result->fetch_assoc();
        $stmt_eligibility->close();

        $member_since = new DateTime($eligibility['created_at']);
        $current_date = new DateTime();
        $interval = $member_since->diff($current_date);
        $months = ($interval->y * 12) + $interval->m;

        $max_loan_amount = $eligibility['total_savings'] * $long_term_max_loan_multiplier;

        if ($months < 3) {
            $error = "Member must be registered for at least 3 months!";
        } elseif ($eligibility['total_savings'] <= 0) {
            $error = "Member must have positive savings balance!";
        } elseif ($loan_amount > $max_loan_amount) {
            $error = "Loan amount exceeds maximum allowed (" . number_format($max_loan_amount, 2) . ") based on savings!";
        } elseif ($eligibility['active_loans'] > 0) {
            $error = "Member already has an active long-term loan!";
            error_log("Duplicate loan attempt detected for member ID $member_id in group ID $group_id");
        } else {
            // Assign loan
            $conn->begin_transaction();
            try {
                // Calculate total_due with selected interest rate
                $monthly_interest_rate = $interest_rate / 100;
                $total_interest_rate = $monthly_interest_rate * $payable_months;
                $total_due = $loan_amount * (1 + $total_interest_rate);
                if ($total_due > 1000000) {
                    throw new Exception("Total due exceeds maximum allowed limit of 1,000,000!");
                }
                $payment_time = $current_date->modify("+$payable_months months")->format('Y-m-d');
                $sql = "INSERT INTO long_term_loan (member_id, group_id, loan_amount, interest_rate, payment_time, payable_months, current_balance, total_due, status, created_at, updated_at) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW(), NOW())";
                $stmt_insert = $conn->prepare($sql);
                if (!$stmt_insert) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                $current_balance = $total_due; // Initial balance is total_due
                $stmt_insert->bind_param("iiddsidd", $member_id, $group_id, $loan_amount, $interest_rate, $payment_time, $payable_months, $current_balance, $total_due);
                if (!$stmt_insert->execute()) {
                    throw new Exception("Failed to assign loan: " . $stmt_insert->error);
                }
                $stmt_insert->close();

                // Commit transaction
                $conn->commit();
                $success = "Long-term loan of " . number_format($loan_amount, 2) . " assigned successfully! Total due: " . number_format($total_due, 2);
                logActivity($conn, $user_id, 'assign_loan', "Assigned long-term loan of " . number_format($loan_amount, 2) . " with interest rate $interest_rate% to member ID $member_id", $member_id);
                header("Location: longtermloans.php?success=" . urlencode($success));
                exit();
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Failed to assign loan: " . $e->getMessage();
                error_log("Loan assignment failed: " . $e->getMessage());
            }
        }
    }
}

// Handle loan update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_loan'])) {
    error_log("Update Loan POST: " . print_r($_POST, true));
    $loan_id = (int)$_POST['loan_id'];
    $member_id = (int)$_POST['member_id'];
    $group_id = (int)$_POST['group_id'];
    $loan_amount = (float)$_POST['loan_amount'];
    $payable_months = (int)$_POST['payable_months'];
    $interest_rate = (float)$_POST['interest_rate'];

    // Validate inputs
    if ($loan_amount <= 0 || $loan_amount > 1000000) {
        $error = "Loan amount must be between 0 and 1,000,000!";
    } elseif ($payable_months < 6) {
        $error = "Payable months must be at least 6!";
    } elseif (!in_array($interest_rate, [1.0, 1.5])) {
        $error = "Invalid interest rate selected!";
    } else {
        // Check if loan exists and user has permission
        $sql = "SELECT l.id 
                FROM long_term_loan l 
                JOIN groups g ON l.group_id = g.id 
                WHERE l.id = ? AND l.member_id = ? AND l.group_id = ? AND g.created_by = ?";
        $stmt_verify = $conn->prepare($sql);
        if (!$stmt_verify) {
            error_log("Verify loan query prepare failed: " . $conn->error);
            die("Error preparing verify loan query: " . $conn->error);
        }
        $stmt_verify->bind_param("iiii", $loan_id, $member_id, $group_id, $user_id);
        $stmt_verify->execute();
        $result = $stmt_verify->get_result();
        if ($result->num_rows == 0) {
            $error = "Loan not found or you do not have permission to update it!";
        } else {
            $conn->begin_transaction();
            try {
                // Calculate total_due with selected interest rate
                $monthly_interest_rate = $interest_rate / 100;
                $total_interest_rate = $monthly_interest_rate * $payable_months;
                $total_due = $loan_amount * (1 + $total_interest_rate);
                if ($total_due > 1000000) {
                    throw new Exception("Total due exceeds maximum allowed limit of 1,000,000!");
                }
                $current_date = new DateTime();
                $payment_time = $current_date->modify("+$payable_months months")->format('Y-m-d');
                $current_balance = $total_due; // Reset current_balance to total_due on update

                // Update loan details
                $sql = "UPDATE long_term_loan 
                        SET loan_amount = ?, interest_rate = ?, payment_time = ?, payable_months = ?, 
                            current_balance = ?, total_due = ?, updated_at = NOW() 
                        WHERE id = ?";
                $stmt_update = $conn->prepare($sql);
                if (!$stmt_update) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                $stmt_update->bind_param("ddsidid", $loan_amount, $interest_rate, $payment_time, $payable_months, $current_balance, $total_due, $loan_id);
                if (!$stmt_update->execute()) {
                    throw new Exception("Failed to update loan: " . $stmt_update->error);
                }
                $stmt_update->close();

                // Commit transaction
                $conn->commit();
                $success = "Long-term loan updated successfully! Total due: " . number_format($total_due, 2);
                logActivity($conn, $user_id, 'update_loan', "Updated long-term loan ID $loan_id for member ID $member_id with amount " . number_format($loan_amount, 2), $member_id);
                header("Location: longtermloans.php?success=" . urlencode($success));
                exit();
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Failed to update loan: " . $e->getMessage();
                error_log("Loan update failed: " . $e->getMessage());
            }
        }
        $stmt_verify->close();
    }
}

// Handle loan removal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_loan'])) {
    $loan_id = (int)$_POST['loan_id'];
    $member_id = (int)$_POST['member_id'];
    $group_id = (int)$_POST['group_id'];

    // Verify permission
    $sql = "SELECT l.id 
            FROM long_term_loan l 
            JOIN groups g ON l.group_id = g.id 
            WHERE l.id = ? AND l.member_id = ? AND l.group_id = ? AND g.created_by = ?";
    $stmt_verify = $conn->prepare($sql);
    if (!$stmt_verify) {
        error_log("Verify loan query prepare failed: " . $conn->error);
        die("Error preparing verify loan query: " . $conn->error);
    }
    $stmt_verify->bind_param("iiii", $loan_id, $member_id, $group_id, $user_id);
    $stmt_verify->execute();
    $result = $stmt_verify->get_result();
    if ($result->num_rows == 0) {
        $error = "Loan not found or you do not have permission to remove it!";
    } else {
        $conn->begin_transaction();
        try {
            // Delete associated payments
            $sql = "DELETE FROM long_term_loan_payments WHERE loan_id = ?";
            $stmt_delete_payments = $conn->prepare($sql);
            if (!$stmt_delete_payments) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            $stmt_delete_payments->bind_param("i", $loan_id);
            if (!$stmt_delete_payments->execute()) {
                throw new Exception("Failed to delete loan payments: " . $stmt_delete_payments->error);
            }
            $stmt_delete_payments->close();

            // Delete the loan
            $sql = "DELETE FROM long_term_loan WHERE id = ?";
            $stmt_delete_loan = $conn->prepare($sql);
            if (!$stmt_delete_loan) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            $stmt_delete_loan->bind_param("i", $loan_id);
            if (!$stmt_delete_loan->execute()) {
                throw new Exception("Failed to delete loan: " . $stmt_delete_loan->error);
            }
            $stmt_delete_loan->close();

            // Commit transaction
            $conn->commit();
            $success = "Long-term loan removed successfully!";
            logActivity($conn, $user_id, 'remove_loan', "Removed long-term loan ID $loan_id for member ID $member_id", $member_id);
            header("Location: longtermloans.php?success=" . urlencode($success));
            exit();
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Failed to remove loan: " . $e->getMessage();
            error_log("Loan removal failed: " . $e->getMessage());
        }
    }
    $stmt_verify->close();
}

// Fetch all groups created by the user
$sql = "SELECT DISTINCT id, group_name FROM groups WHERE created_by = ? ORDER BY group_name";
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

// Fetch members and loans for each group
$group_data = [];
$seen_member_ids = [];
$seen_loan_ids = [];
foreach ($groups as &$group) {
    // Fetch members for this group
    $sql = "SELECT DISTINCT m.id, m.name, m.created_at, COALESCE(SUM(sp.savings_paid), 0) as total_savings 
            FROM members m 
            LEFT JOIN savings_paid sp ON m.id = sp.member_id 
            WHERE m.group_id = ? 
            GROUP BY m.id 
            ORDER BY m.name";
    $stmt_members = $conn->prepare($sql);
    if (!$stmt_members) {
        error_log("Members query prepare failed: " . $conn->error);
        die("Error preparing members query: " . $conn->error);
    }
    $stmt_members->bind_param("i", $group['id']);
    $stmt_members->execute();
    $members_result = $stmt_members->get_result();
    $members = $members_result->fetch_all(MYSQLI_ASSOC);
    $stmt_members->close();

    // Fetch loans and eligibility for each member
    foreach ($members as &$member) {
        if (isset($seen_member_ids[$member['id']])) {
            error_log("Duplicate member ID {$member['id']} skipped for group ID {$group['id']}");
            continue; // Skip duplicate members
        }
        $seen_member_ids[$member['id']] = true;
        $member['loans'] = [];
        $member['is_eligible'] = false;

        // Fetch long-term loans (only active, enforce unique constraint)
        $sql = "SELECT DISTINCT id, loan_amount, interest_rate, payment_time, payable_months, current_balance, total_due, status, created_at, updated_at 
                FROM long_term_loan 
                WHERE member_id = ? AND group_id = ? AND status = 'active'
                ORDER BY created_at DESC LIMIT 1";
        $stmt_loans = $conn->prepare($sql);
        if (!$stmt_loans) {
            error_log("Loans query prepare failed: " . $conn->error);
            die("Error preparing loans query: " . $conn->error);
        }
        $stmt_loans->bind_param("ii", $member['id'], $group['id']);
        $stmt_loans->execute();
        $result = $stmt_loans->get_result();
        $loans = [];
        while ($loan = $result->fetch_assoc()) {
            if (!isset($seen_loan_ids[$loan['id']])) {
                // Calculate total payments from payment history
                $sql_payments = "SELECT SUM(payment_amount) as total_payments 
                                 FROM long_term_loan_payments 
                                 WHERE loan_id = ?";
                $stmt_payments = $conn->prepare($sql_payments);
                $stmt_payments->bind_param("i", $loan['id']);
                $stmt_payments->execute();
                $payment_result = $stmt_payments->get_result();
                $payment_data = $payment_result->fetch_assoc();
                $total_payments = (float)($payment_data['total_payments'] ?? 0);
                $stmt_payments->close();

                // Validate and calculate loan_plus_interest
                $monthly_interest_rate = (float)$loan['interest_rate'] / 100;
                $total_interest = $loan['loan_amount'] * $monthly_interest_rate * $loan['payable_months'];
                $loan['loan_plus_interest'] = $loan['loan_amount'] + $total_interest - $total_payments;

                // Validate loan_plus_interest
                if ($loan['loan_plus_interest'] < 0 || $loan['loan_plus_interest'] > 1000000) {
                    error_log("Invalid loan_plus_interest for loan ID {$loan['id']}: {$loan['loan_plus_interest']}");
                    $loan['loan_plus_interest'] = $loan['total_due']; // Fallback to total_due
                }

                // Calculate payable months (for display only, not stored)
                if ($loan['interest_rate'] > 0 && $loan['loan_amount'] > 0) {
                    $payable_months = ($loan['loan_plus_interest'] / $loan['loan_amount'] - 1) / $monthly_interest_rate;
                    $loan['payable_months'] = round($payable_months); // Round to nearest whole number
                    if ($loan['payable_months'] < 0 || $loan['payable_months'] > 120) {
                        $loan['payable_months'] = '-'; // Invalid case
                    }
                } else {
                    $loan['payable_months'] = '-'; // Placeholder for invalid cases
                }

                $loans[] = $loan;
                $seen_loan_ids[$loan['id']] = true;
            } else {
                error_log("Duplicate loan ID {$loan['id']} skipped for member ID {$member['id']} in group ID {$group['id']}");
            }
        }
        $member['loans'] = $loans;
        $stmt_loans->close();

        // Check eligibility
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
    $group_data[] = $group;
}
error_log("Prepared group_data with " . count($group_data) . " groups");

// Fetch success message from query string
$success = isset($_GET['success']) ? urldecode($_GET['success']) : $success;

// Close the database connection
$conn->close();
error_log("Rendering HTML for longtermloans.php");
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Long-Term Loans</title>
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
    .group-section table .action-buttons button.remove-loan-btn {
      background: #ff4d4d;
      color: #ffffff;
    }
    .group-section table .action-buttons button.remove-loan-btn:hover {
      background: #cc0000;
      transform: translateY(-2px);
    }
    .group-section table .action-buttons button.reenter-loan-btn {
      background: #28a745;
      color: #ffffff;
    }
    .group-section table .action-buttons button.reenter-loan-btn:hover {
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
    .search-bar {
      position: relative;
    }
    .search-bar input {
      width: 100%;
      padding: 12px 40px 12px 15px;
      border: 1px solid #ddd;
      border-radius: 8px;
      font-size: 14px;
      transition: border-color 0.3s;
    }
    .search-bar input:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
    }
    .search-bar::before {
      content: '\f002';
      font-family: 'Font Awesome 6 Free';
      font-weight: 900;
      position: absolute;
      right: 15px;
      top: 50%;
      transform: translateY(-50%);
      color: #999;
    }
    .status-dot {
      display: inline-block;
      width: 10px;
      height: 10px;
      border-radius: 50%;
      margin-right: 5px;
    }
    .status-dot.green {
      background-color: #28a745;
    }
    .status-dot.red {
      background-color: #dc3545;
    }
    .balance-label {
      color: #dc3545;
      font-weight: bold;
      margin-left: 5px;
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
      .search-bar input {
        padding: 10px 35px 10px 12px;
        font-size: 13px;
      }
      .search-bar::before {
        right: 12px;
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
      .search-bar input {
        padding: 8px 30px 8px 10px;
        font-size: 12px;
      }
      .search-bar::before {
        right: 10px;
      }
    }
  </style>
</head>
<body>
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

  <div class="main-content">
    <div class="header">
      <h1>Long-Term Loans</h1>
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

    <div class="content-wrapper">
      <div class="search-bar" style="max-width: 1000px; margin: 20px auto;">
        <input type="text" id="groupSearch" placeholder="Search for a group..." style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px;">
      </div>

      <?php if (count($group_data) > 0): ?>
        <?php foreach ($group_data as $group): ?>
          <div class="group-section" data-group-name="<?php echo htmlspecialchars(strtolower($group['group_name'])); ?>">
            <h2>Long-Term Loans for Members in <?php echo htmlspecialchars($group['group_name']); ?></h2>
            <div class="action-buttons">
              <button class="assign-loan-btn" data-group-id="<?php echo $group['id']; ?>">Assign Loan</button>
            </div>
            <?php
            $has_loans = false;
            foreach ($group['members'] as $member) {
                if (!empty($member['loans'])) {
                    $has_loans = true;
                    break;
                }
            }
            ?>
            <?php if ($has_loans): ?>
              <div class="search-bar" style="margin-bottom: 20px;">
                <input type="text" class="memberSearch" placeholder="Search for a member in <?php echo htmlspecialchars($group['group_name']); ?>..." style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px;" data-group-id="<?php echo $group['id']; ?>">
              </div>
              <div class="table-container">
                <table>
                  <thead>
                    <tr>
                      <th>Member Name</th>
                      <th>Loan Amount</th>
                      <th>Interest Rate (%)</th>
                      <th>Payment Time</th>
                      <th>Payable Months</th>
                      <th>Total Due <span class="balance-label">(BALANCE)</span></th>
                      <th>Loan+Interest</th>
                      <th>Status</th>
                      <th>Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($group['members'] as $member): ?>
                      <?php foreach ($member['loans'] as $loan): ?>
                        <?php
                          $payment_time = new DateTime($loan['payment_time']);
                          $current_date = new DateTime();
                          $is_overdue = $current_date > $payment_time;
                        ?>
                        <tr data-member-name="<?php echo htmlspecialchars(strtolower($member['name'])); ?>" data-loan-id="<?php echo $loan['id']; ?>">
                          <td><?php echo htmlspecialchars($member['name']); ?></td>
                          <td><?php echo number_format($loan['loan_amount'], 2); ?></td>
                          <td><?php echo number_format($loan['interest_rate'], 2); ?></td>
                          <td>
                            <span class="status-dot <?php echo $is_overdue ? 'red' : 'green'; ?>"></span>
                            <?php echo htmlspecialchars($loan['payment_time']); ?>
                          </td>
                          <td><?php echo htmlspecialchars($loan['payable_months']); ?></td>
                          <td><?php echo number_format($loan['total_due'], 2); ?></td>
                          <td><?php echo number_format($loan['loan_plus_interest'], 2); ?></td>
                          <td>
                            <span class="<?php echo $loan['status'] == 'paid' ? 'status-paid' : 'status-active'; ?>">
                              <?php echo ucfirst($loan['status']); ?>
                            </span>
                          </td>
                          <td class="action-buttons">
                            <a href="#" class="view-history-btn" data-loan-id="<?php echo $loan['id']; ?>" data-loan-type="long_term">View History</a>
                            <button class="reenter-loan-btn" data-loan-id="<?php echo $loan['id']; ?>" data-member-id="<?php echo $member['id']; ?>" data-group-id="<?php echo $group['id']; ?>" data-loan-amount="<?php echo $loan['loan_amount']; ?>" data-payable-months="<?php echo $loan['payable_months']; ?>" data-interest-rate="<?php echo $loan['interest_rate']; ?>">Reenter Loan</button>
                            <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to remove this loan?');">
                              <input type="hidden" name="loan_id" value="<?php echo $loan['id']; ?>">
                              <input type="hidden" name="member_id" value="<?php echo $member['id']; ?>">
                              <input type="hidden" name="group_id" value="<?php echo $group['id']; ?>">
                              <button type="submit" name="remove_loan" class="remove-loan-btn">Remove Loan</button>
                            </form>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php else: ?>
              <p>No active long-term loans found for members in this group.</p>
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

  <div id="loanModal" class="modal">
    <div class="modal-content">
      <span class="close">&times;</span>
      <h2>Assign Long-Term Loan</h2>
      <?php if (isset($error)): ?>
        <div class="message error"><?php echo htmlspecialchars($error); ?></div>
      <?php elseif (isset($success)): ?>
        <div class="message success"><?php echo htmlspecialchars($success); ?></div>
      <?php endif; ?>
      <form method="POST" action="">
        <div class="form-group">
          <label for="group_id">Select Group</label>
          <select name="group_id" id="group_id" required>
            <option value="">-- Select Group --</option>
            <?php foreach ($group_data as $group): ?>
              <option value="<?php echo $group['id']; ?>"><?php echo htmlspecialchars($group['group_name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="member_id">Select Member</label>
          <select name="member_id" id="member_id" required>
            <option value="">-- Select Member --</option>
          </select>
        </div>
        <div class="form-group">
          <label for="loan_amount">Loan Amount</label>
          <input type="number" name="loan_amount" id="loan_amount" step="0.01" min="0" max="1000000" required>
        </div>
        <div class="form-group">
          <label for="payable_months">Payable Months (minimum 6)</label>
          <input type="number" name="payable_months" id="payable_months" min="6" max="120" required>
        </div>
        <div class="form-group">
          <label for="interest_rate">Interest Rate (% per month)</label>
          <select name="interest_rate" id="interest_rate" required>
            <option value="1.5">1.5%</option>
            <option value="1.0">1.0%</option>
          </select>
        </div>
        <button type="submit" name="assign_loan">Assign Loan</button>
      </form>
    </div>
  </div>

  <div id="reenterLoanModal" class="modal">
    <div class="modal-content">
      <span class="close">&times;</span>
      <h2>Reenter Long-Term Loan</h2>
      <?php if (isset($error)): ?>
        <div class="message error"><?php echo htmlspecialchars($error); ?></div>
      <?php elseif (isset($success)): ?>
        <div class="message success"><?php echo htmlspecialchars($success); ?></div>
      <?php endif; ?>
      <form method="POST" action="">
        <input type="hidden" name="loan_id" id="reenter_loan_id">
        <input type="hidden" name="member_id" id="reenter_member_id">
        <input type="hidden" name="group_id" id="reenter_group_id">
        <div class="form-group">
          <label for="reenter_loan_amount">Loan Amount</label>
          <input type="number" name="loan_amount" id="reenter_loan_amount" step="0.01" min="0" max="1000000" required>
        </div>
        <div class="form-group">
          <label for="reenter_payable_months">Payable Months (minimum 6)</label>
          <input type="number" name="payable_months" id="reenter_payable_months" min="6" max="120" required>
        </div>
        <div class="form-group">
          <label for="reenter_interest_rate">Interest Rate (% per month)</label>
          <select name="interest_rate" id="reenter_interest_rate" required>
            <option value="1.5">1.5%</option>
            <option value="1.0">1.0%</option>
          </select>
        </div>
        <button type="submit" name="update_loan">Update Loan</button>
      </form>
    </div>
  </div>

  <div id="historyModal" class="modal">
    <div class="modal-content">
      <span class="close">&times;</span>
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
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <script>
    const loanModal = document.getElementById("loanModal");
    const loanCloseModal = loanModal.getElementsByClassName("close")[0];
    const groupSelect = document.getElementById("group_id");
    const memberSelect = document.getElementById("member_id");
    const reenterLoanModal = document.getElementById("reenterLoanModal");
    const reenterCloseModal = reenterLoanModal.getElementsByClassName("close")[0];
    const historyModal = document.getElementById("historyModal");
    const historyCloseModal = historyModal.getElementsByClassName("close")[0];
    const historyTableBody = document.getElementById("historyTableBody");
    const assignLoanButtons = document.getElementsByClassName("assign-loan-btn");
    const reenterLoanButtons = document.getElementsByClassName("reenter-loan-btn");
    const viewHistoryButtons = document.getElementsByClassName("view-history-btn");
    const groupData = <?php echo json_encode($group_data); ?>;
    const displayedLoanIds = new Set();

    for (let btn of assignLoanButtons) {
        btn.addEventListener("click", function() {
            const groupId = this.getAttribute("data-group-id");
            groupSelect.value = groupId;
            updateMembers(groupId);
            loanModal.style.display = "flex";
        });
    }

    for (let btn of reenterLoanButtons) {
        btn.addEventListener("click", function() {
            const loanId = this.getAttribute("data-loan-id");
            const memberId = this.getAttribute("data-member-id");
            const groupId = this.getAttribute("data-group-id");
            const loanAmount = this.getAttribute("data-loan-amount");
            const payableMonths = this.getAttribute("data-payable-months");
            const interestRate = this.getAttribute("data-interest-rate");

            document.getElementById("reenter_loan_id").value = loanId;
            document.getElementById("reenter_member_id").value = memberId;
            document.getElementById("reenter_group_id").value = groupId;
            document.getElementById("reenter_loan_amount").value = parseFloat(loanAmount).toFixed(2);
            document.getElementById("reenter_payable_months").value = payableMonths;
            document.getElementById("reenter_interest_rate").value = interestRate;

            reenterLoanModal.style.display = "flex";
        });
    }

    function updateMembers(groupId) {
        memberSelect.innerHTML = '<option value="">-- Select Member --</option>';
        const group = groupData.find(g => parseInt(g.id) === parseInt(groupId));
        const seenMembers = new Set();
        if (group && group.members) {
            group.members.forEach(member => {
                if (member.is_eligible && !seenMembers.has(member.id)) {
                    const option = document.createElement("option");
                    option.value = member.id;
                    option.textContent = `${member.name} (Max Loan: ${parseFloat(member.max_loan_amount).toFixed(2)})`;
                    memberSelect.appendChild(option);
                    seenMembers.add(member.id);
                }
            });
        }
        if (memberSelect.options.length === 1) {
            memberSelect.innerHTML = '<option value="" disabled>No eligible members available</option>';
        }
    }

    groupSelect.addEventListener("change", function() {
        updateMembers(this.value);
    });

    function closeModal(modal) {
        modal.style.display = "none";
    }

    loanCloseModal.addEventListener("click", function() {
        closeModal(loanModal);
    });

    reenterCloseModal.addEventListener("click", function() {
        closeModal(reenterLoanModal);
    });

    window.addEventListener("click", function(event) {
        if (event.target == loanModal) {
            closeModal(loanModal);
        }
        if (event.target == reenterLoanModal) {
            closeModal(reenterLoanModal);
        }
        if (event.target == historyModal) {
            closeModal(historyModal);
        }
    });

    for (let btn of viewHistoryButtons) {
        btn.addEventListener("click", function(e) {
            e.preventDefault();
            const loanId = this.getAttribute("data-loan-id");
            const loanType = this.getAttribute("data-loan-type");
            fetchPaymentHistory(loanId, loanType);
        });
    }

    function fetchPaymentHistory(loanId, loanType) {
        fetch('fetch_payment_history.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `loan_id=${loanId}&loan_type=${loanType}`
        })
        .then(response => response.json())
        .then(data => {
            historyTableBody.innerHTML = '';
            const seenPayments = new Set();
            if (data.length > 0) {
                data.forEach(payment => {
                    const paymentKey = `${payment.payment_amount}-${payment.payment_date}-${payment.created_at}`;
                    if (!seenPayments.has(paymentKey)) {
                        const row = document.createElement('tr');
                        row.innerHTML = `
                            <td>${parseFloat(payment.payment_amount).toFixed(2)}</td>
                            <td>${payment.payment_date}</td>
                            <td>${payment.created_at}</td>
                        `;
                        historyTableBody.appendChild(row);
                        seenPayments.add(paymentKey);
                    }
                });
            } else {
                const row = document.createElement('tr');
                row.innerHTML = '<tr><td colspan="3">No payment history found.</td></tr>';
                historyTableBody.appendChild(row);
            }
            historyModal.style.display = "flex";
        })
        .catch(error => {
            console.error('Error fetching payment history:', error);
            historyTableBody.innerHTML = '<tr><td colspan="3">Error loading payment history. Please try again.</td></tr>';
            historyModal.style.display = "flex";
        });
    }

    historyCloseModal.addEventListener("click", function() {
        closeModal(historyModal);
    });

    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    const groupSearch = document.getElementById("groupSearch");
    groupSearch.addEventListener("input", debounce(function() {
        const searchValue = this.value.toLowerCase();
        fetch('fetch_groups.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `search=${encodeURIComponent(searchValue)}&user_id=<?php echo $user_id; ?>`
        })
        .then(response => response.json())
        .then(data => {
            const contentWrapper = document.querySelector('.content-wrapper');
            contentWrapper.innerHTML = `
                <div class="search-bar" style="max-width: 1000px; margin: 20px auto;">
                    <input type="text" id="groupSearch" placeholder="Search for a group..." style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px;" value="${searchValue}">
                </div>
            `;
            if (data.groups.length > 0) {
                data.groups.forEach(group => {
                    const groupSection = document.createElement('div');
                    groupSection.className = 'group-section';
                    groupSection.setAttribute('data-group-name', group.group_name.toLowerCase());
                    groupSection.innerHTML = `
                        <h2>Long-Term Loans for Members in ${group.group_name}</h2>
                        <div class="action-buttons">
                            <button class="assign-loan-btn" data-group-id="${group.id}">Assign Loan</button>
                        </div>
                    `;
                    if (group.has_loans) {
                        groupSection.innerHTML += `
                            <div class="search-bar" style="margin-bottom: 20px;">
                                <input type="text" class="memberSearch" placeholder="Search for a member in ${group.group_name}..." style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px;" data-group-id="${group.id}">
                            </div>
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Member Name</th>
                                            <th>Loan Amount</th>
                                            <th>Interest Rate (%)</th>
                                            <th>Payment Time</th>
                                            <th>Payable Months</th>
                                            <th>Total Due <span class="balance-label">(BALANCE)</span></th>
                                            <th>Loan+Interest</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${group.members.map(member => 
                                            member.loans.map(loan => {
                                                const paymentTime = new Date(loan.payment_time);
                                                const currentDate = new Date();
                                                const isOverdue = currentDate > paymentTime;
                                                return `
                                                <tr data-member-name="${member.name.toLowerCase()}" data-loan-id="${loan.id}">
                                                    <td>${member.name}</td>
                                                    <td>${parseFloat(loan.loan_amount).toFixed(2)}</td>
                                                    <td>${parseFloat(loan.interest_rate).toFixed(2)}</td>
                                                    <td>
                                                        <span class="status-dot ${isOverdue ? 'red' : 'green'}"></span>
                                                        ${loan.payment_time}
                                                    </td>
                                                    <td>${loan.payable_months || '-'}</td>
                                                    <td>${parseFloat(loan.total_due).toFixed(2)}</td>
                                                    <td>${parseFloat(loan.loan_plus_interest).toFixed(2)}</td>
                                                    <td>
                                                        <span class="${loan.status == 'paid' ? 'status-paid' : 'status-active'}">
                                                            ${loan.status.charAt(0).toUpperCase() + loan.status.slice(1)}
                                                        </span>
                                                    </td>
                                                    <td class="action-buttons">
                                                        <a href="#" class="view-history-btn" data-loan-id="${loan.id}" data-loan-type="long_term">View History</a>
                                                        <button class="reenter-loan-btn" data-loan-id="${loan.id}" data-member-id="${member.id}" data-group-id="${group.id}" data-loan-amount="${loan.loan_amount}" data-payable-months="${loan.payable_months}" data-interest-rate="${loan.interest_rate}">Reenter Loan</button>
                                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to remove this loan?');">
                                                            <input type="hidden" name="loan_id" value="${loan.id}">
                                                            <input type="hidden" name="member_id" value="${member.id}">
                                                            <input type="hidden" name="group_id" value="${group.id}">
                                                            <button type="submit" name="remove_loan" class="remove-loan-btn">Remove Loan</button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            `}).join('')
                                        ).join('')}
                                    </tbody>
                                </table>
                            </div>
                        `;
                    } else {
                        groupSection.innerHTML += `<p>No active long-term loans found for members in this group.</p>`;
                    }
                    contentWrapper.appendChild(groupSection);
                });
            } else {
                contentWrapper.innerHTML += `
                    <div class="group-section">
                        <p>No groups found. Register a group to get started.</p>
                    </div>
                `;
            }
            // Re-attach event listeners
            attachEventListeners();
        })
        .catch(error => {
            console.error('Error fetching groups:', error);
            contentWrapper.innerHTML += `
                <div class="message error">Error loading groups. Please try again.</div>
            `;
        });
    }, 300));

    const memberSearchInputs = document.getElementsByClassName("memberSearch");
    for (let input of memberSearchInputs) {
        input.addEventListener("input", debounce(function() {
            const searchValue = this.value.toLowerCase();
            const groupId = this.getAttribute("data-group-id");
            const groupSection = document.querySelector(`.group-section[data-group-name*="${groupId}"]`);
            const tableBody = groupSection.querySelector('table tbody');
            const rows = tableBody.querySelectorAll('tr');
            
            let hasVisibleRows = false;
            rows.forEach(row => {
                const memberName = row.getAttribute('data-member-name');
                if (memberName.includes(searchValue)) {
                    row.style.display = '';
                    hasVisibleRows = true;
                } else {
                    row.style.display = 'none';
                }
            });

            if (!hasVisibleRows) {
                tableBody.innerHTML = '<tr><td colspan="9">No matching members found.</td></tr>';
            } else {
                // Restore original rows if search is cleared
                if (searchValue === '') {
                    tableBody.innerHTML = ''; // Clear current rows
                    const group = groupData.find(g => parseInt(g.id) === parseInt(groupId));
                    if (group && group.members) {
                        group.members.forEach(member => {
                            member.loans.forEach(loan => {
                                const paymentTime = new Date(loan.payment_time);
                                const currentDate = new Date();
                                const isOverdue = currentDate > paymentTime;
                                const row = document.createElement('tr');
                                row.setAttribute('data-member-name', member.name.toLowerCase());
                                row.setAttribute('data-loan-id', loan.id);
                                row.innerHTML = `
                                    <td>${member.name}</td>
                                    <td>${parseFloat(loan.loan_amount).toFixed(2)}</td>
                                    <td>${parseFloat(loan.interest_rate).toFixed(2)}</td>
                                    <td>
                                        <span class="status-dot ${isOverdue ? 'red' : 'green'}"></span>
                                        ${loan.payment_time}
                                    </td>
                                    <td>${loan.payable_months || '-'}</td>
                                    <td>${parseFloat(loan.total_due).toFixed(2)}</td>
                                    <td>${parseFloat(loan.loan_plus_interest).toFixed(2)}</td>
                                    <td>
                                        <span class="${loan.status == 'paid' ? 'status-paid' : 'status-active'}">
                                            ${loan.status.charAt(0).toUpperCase() + loan.status.slice(1)}
                                        </span>
                                    </td>
                                    <td class="action-buttons">
                                        <a href="#" class="view-history-btn" data-loan-id="${loan.id}" data-loan-type="long_term">View History</a>
                                        <button class="reenter-loan-btn" data-loan-id="${loan.id}" data-member-id="${member.id}" data-group-id="${groupId}" data-loan-amount="${loan.loan_amount}" data-payable-months="${loan.payable_months}" data-interest-rate="${loan.interest_rate}">Reenter Loan</button>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to remove this loan?');">
                                            <input type="hidden" name="loan_id" value="${loan.id}">
                                            <input type="hidden" name="member_id" value="${member.id}">
                                            <input type="hidden" name="group_id" value="${groupId}">
                                            <button type="submit" name="remove_loan" class="remove-loan-btn">Remove Loan</button>
                                        </form>
                                    </td>
                                `;
                                tableBody.appendChild(row);
                            });
                        });
                    }
                }
            }
            attachViewHistoryListeners();
            attachReenterLoanListeners();
        }, 300));
    }

    function attachEventListeners() {
        const assignLoanButtons = document.getElementsByClassName("assign-loan-btn");
        for (let btn of assignLoanButtons) {
            btn.addEventListener("click", function() {
                const groupId = this.getAttribute("data-group-id");
                groupSelect.value = groupId;
                updateMembers(groupId);
                loanModal.style.display = "flex";
            });
        }

        const newMemberSearchInputs = document.getElementsByClassName("memberSearch");
        for (let input of newMemberSearchInputs) {
            input.addEventListener("input", debounce(function() {
                const searchValue = this.value.toLowerCase();
                const groupId = this.getAttribute("data-group-id");
                const groupSection = document.querySelector(`.group-section[data-group-name*="${groupId}"]`);
                const tableBody = groupSection.querySelector('table tbody');
                const rows = tableBody.querySelectorAll('tr');
                
                let hasVisibleRows = false;
                rows.forEach(row => {
                    const memberName = row.getAttribute('data-member-name');
                    if (memberName.includes(searchValue)) {
                        row.style.display = '';
                        hasVisibleRows = true;
                    } else {
                        row.style.display = 'none';
                    }
                });

                if (!hasVisibleRows) {
                    tableBody.innerHTML = '<tr><td colspan="9">No matching members found.</td></tr>';
                } else if (searchValue === '') {
                    // Restore original rows when search is cleared
                    tableBody.innerHTML = '';
                    const group = groupData.find(g => parseInt(g.id) === parseInt(groupId));
                    if (group && group.members) {
                        group.members.forEach(member => {
                            member.loans.forEach(loan => {
                                const paymentTime = new Date(loan.payment_time);
                                const currentDate = new Date();
                                const isOverdue = currentDate > paymentTime;
                                const row = document.createElement('tr');
                                row.setAttribute('data-member-name', member.name.toLowerCase());
                                row.setAttribute('data-loan-id', loan.id);
                                row.innerHTML = `
                                    <td>${member.name}</td>
                                    <td>${parseFloat(loan.loan_amount).toFixed(2)}</td>
                                    <td>${parseFloat(loan.interest_rate).toFixed(2)}</td>
                                    <td>
                                        <span class="status-dot ${isOverdue ? 'red' : 'green'}"></span>
                                        ${loan.payment_time}
                                    </td>
                                    <td>${loan.payable_months || '-'}</td>
                                    <td>${parseFloat(loan.total_due).toFixed(2)}</td>
                                    <td>${parseFloat(loan.loan_plus_interest).toFixed(2)}</td>
                                    <td>
                                        <span class="${loan.status == 'paid' ? 'status-paid' : 'status-active'}">
                                            ${loan.status.charAt(0).toUpperCase() + loan.status.slice(1)}
                                        </span>
                                    </td>
                                    <td class="action-buttons">
                                        <a href="#" class="view-history-btn" data-loan-id="${loan.id}" data-loan-type="long_term">View History</a>
                                        <button class="reenter-loan-btn" data-loan-id="${loan.id}" data-member-id="${member.id}" data-group-id="${groupId}" data-loan-amount="${loan.loan_amount}" data-payable-months="${loan.payable_months}" data-interest-rate="${loan.interest_rate}">Reenter Loan</button>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to remove this loan?');">
                                            <input type="hidden" name="loan_id" value="${loan.id}">
                                            <input type="hidden" name="member_id" value="${member.id}">
                                            <input type="hidden" name="group_id" value="${groupId}">
                                            <button type="submit" name="remove_loan" class="remove-loan-btn">Remove Loan</button>
                                        </form>
                                    </td>
                                `;
                                tableBody.appendChild(row);
                            });
                        });
                    }
                }
                attachViewHistoryListeners();
                attachReenterLoanListeners();
            }, 300));
        }

        attachViewHistoryListeners();
        attachReenterLoanListeners();
    }

    function attachViewHistoryListeners() {
        const viewHistoryButtons = document.getElementsByClassName("view-history-btn");
        for (let btn of viewHistoryButtons) {
            btn.addEventListener("click", function(e) {
                e.preventDefault();
                const loanId = this.getAttribute("data-loan-id");
                const loanType = this.getAttribute("data-loan-type");
                fetchPaymentHistory(loanId, loanType);
            });
        }
    }

    function attachReenterLoanListeners() {
        const reenterLoanButtons = document.getElementsByClassName("reenter-loan-btn");
        for (let btn of reenterLoanButtons) {
            btn.addEventListener("click", function() {
                const loanId = this.getAttribute("data-loan-id");
                const memberId = this.getAttribute("data-member-id");
                const groupId = this.getAttribute("data-group-id");
                const loanAmount = this.getAttribute("data-loan-amount");
                const payableMonths = this.getAttribute("data-payable-months");
                const interestRate = this.getAttribute("data-interest-rate");

                document.getElementById("reenter_loan_id").value = loanId;
                document.getElementById("reenter_member_id").value = memberId;
                document.getElementById("reenter_group_id").value = groupId;
                document.getElementById("reenter_loan_amount").value = parseFloat(loanAmount).toFixed(2);
                document.getElementById("reenter_payable_months").value = payableMonths;
                document.getElementById("reenter_interest_rate").value = interestRate;

                reenterLoanModal.style.display = "flex";
            });
        }
    }

    document.querySelectorAll('.group-section table tbody tr').forEach(row => {
        const loanId = row.getAttribute('data-loan-id');
        if (loanId) {
            if (displayedLoanIds.has(loanId)) {
                console.warn(`Duplicate loan ID ${loanId} detected in UI, removing row`);
                row.remove();
            } else {
                displayedLoanIds.add(loanId);
            }
        }
    });
  </script>
</body>
</html>