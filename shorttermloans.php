<?php
session_start();

// Log start of script
error_log("Starting shorttermloans.php");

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

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "u736339932_sacco";
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");
error_log("Database connected successfully");

// Fetch system settings for short-term loan interest rate
$sql = "SELECT setting_value FROM system_settings WHERE setting_name = 'short_term_loan_interest_rate'";
$result = $conn->query($sql);
$short_term_loan_interest_rate = $result->fetch_assoc()['setting_value'] ?? 10.00;
$short_term_loan_interest_rate = (float)$short_term_loan_interest_rate;

// Update existing loans to include initial 10% interest (one-time operation)
$sql = "SELECT id, loan_amount, current_balance FROM short_term_loan WHERE current_balance = loan_amount AND status = 'active'";
$result = $conn->query($sql);
if ($result->num_rows > 0) {
    $stmt_update_initial = $conn->prepare("UPDATE short_term_loan SET current_balance = ?, updated_at = NOW() WHERE id = ?");
    while ($loan = $result->fetch_assoc()) {
        $new_balance = $loan['loan_amount'] * (1 + $short_term_loan_interest_rate / 100); // Add 10% interest
        $stmt_update_initial->bind_param("di", $new_balance, $loan['id']);
        $stmt_update_initial->execute();
    }
    $stmt_update_initial->close();
}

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

// Handle loan submission (Assign Loan)
$error = null;
$success = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_loan'])) {
    error_log("Assign Loan POST: " . print_r($_POST, true));
    $member_id = (int)$_POST['member_id'];
    $group_id = (int)$_POST['group_id'];
    $loan_amount = (float)$_POST['loan_amount'];
    $payment_time = trim($_POST['payment_time']);
    $interest_rate = $short_term_loan_interest_rate;

    // Verify that the member belongs to the specified group and the group belongs to the user
    $sql = "SELECT m.id 
            FROM members m 
            JOIN groups g ON m.group_id = g.id 
            WHERE m.id = ? AND m.group_id = ? AND g.created_by = ?";
    $stmt_verify = $conn->prepare($sql);
    if (!$stmt_verify) {
        error_log("Verify query prepare failed: " . $conn->error);
        die("Error preparing verify query: " . $conn->error);
    }
    $stmt_verify->bind_param("iii", $member_id, $group_id, $user_id);
    $stmt_verify->execute();
    $result = $stmt_verify->get_result();
    if ($result->num_rows === 0) {
        $error = "Invalid member or group, or you do not have permission to assign a loan to this member.";
    } else {
        if ($loan_amount <= 0 || empty($payment_time)) {
            $error = "Loan amount must be greater than 0, and payment time is required!";
        } else {
            // Check if the member already has an active short-term loan
            $sql = "SELECT id FROM short_term_loan WHERE member_id = ? AND group_id = ? AND current_balance > 0";
            $stmt_check = $conn->prepare($sql);
            if (!$stmt_check) {
                error_log("Check active loan query prepare failed: " . $conn->error);
                die("Error preparing check active loan query: " . $conn->error);
            }
            $stmt_check->bind_param("ii", $member_id, $group_id);
            $stmt_check->execute();
            $result = $stmt_check->get_result();
            if ($result->num_rows > 0) {
                $error = "This member already has an active short-term loan!";
                error_log("Duplicate loan attempt detected for member ID $member_id in group ID $group_id");
            } else {
                // Calculate initial balance with 10% interest
                $initial_interest = $loan_amount * ($interest_rate / 100);
                $current_balance = $loan_amount + $initial_interest; // Include initial 10% interest
                $status = 'active'; // Set status to active for new loans
                $sql = "INSERT INTO short_term_loan (member_id, group_id, loan_amount, interest_rate, payment_time, current_balance, status, created_at) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
                $stmt_insert = $conn->prepare($sql);
                if (!$stmt_insert) {
                    error_log("Insert loan query prepare failed: " . $conn->error);
                    die("Error preparing insert loan query: " . $conn->error);
                }
                $stmt_insert->bind_param("iiddsds", $member_id, $group_id, $loan_amount, $interest_rate, $payment_time, $current_balance, $status);
                if ($stmt_insert->execute()) {
                    $success = "Short-term loan assigned successfully!";
                    logActivity($conn, $user_id, 'assign_loan', "Assigned short-term loan of " . number_format($loan_amount, 2) . " to member ID $member_id", $member_id);
                    header("Location: shorttermloans.php?success=" . urlencode($success));
                    exit();
                } else {
                    $error = "Failed to assign short-term loan: " . $stmt_insert->error;
                    error_log("Loan assignment failed: " . $stmt_insert->error);
                }
                $stmt_insert->close();
            }
            $stmt_check->close();
        }
    }
    $stmt_verify->close();
}

// Handle loan update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_loan'])) {
    error_log("Update Loan POST: " . print_r($_POST, true));
    $loan_id = (int)$_POST['loan_id'];
    $member_id = (int)$_POST['member_id'];
    $group_id = (int)$_POST['group_id'];
    $loan_amount = (float)$_POST['loan_amount'];
    $payment_time = trim($_POST['payment_time']);
    $interest_rate = $short_term_loan_interest_rate;

    // Verify that the loan belongs to the member and the user has permission
    $sql = "SELECT l.id, l.created_at, l.current_balance 
            FROM short_term_loan l 
            JOIN members m ON l.member_id = m.id 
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
    if ($result->num_rows === 0) {
        $error = "Invalid loan record or you do not have permission to update it.";
    } else {
        $loan = $result->fetch_assoc();

        if ($loan_amount <= 0 || empty($payment_time)) {
            $error = "Loan amount must be greater than 0, and payment time is required!";
        } else {
            // Calculate new balance with 10% interest
            $initial_interest = $loan_amount * ($interest_rate / 100);
            $current_balance = $loan_amount + $initial_interest; // Reset balance to new loan amount plus interest
            $status = 'active'; // Reset status to active since the balance is being updated
            $sql = "UPDATE short_term_loan SET loan_amount = ?, payment_time = ?, interest_rate = ?, current_balance = ?, status = ?, updated_at = NOW() WHERE id = ?";
            $stmt_update = $conn->prepare($sql);
            if (!$stmt_update) {
                error_log("Update loan query prepare failed: " . $conn->error);
                die("Error preparing update loan query: " . $conn->error);
            }
            $stmt_update->bind_param("dsddsi", $loan_amount, $payment_time, $interest_rate, $current_balance, $status, $loan_id);
            if ($stmt_update->execute()) {
                $success = "Short-term loan updated successfully!";
                logActivity($conn, $user_id, 'update_loan', "Updated short-term loan ID $loan_id for member ID $member_id", $member_id);
                header("Location: shorttermloans.php?success=" . urlencode($success));
                exit();
            } else {
                $error = "Failed to update short-term loan: " . $stmt_update->error;
                error_log("Loan update failed: " . $stmt_update->error);
            }
            $stmt_update->close();
        }
    }
    $stmt_verify->close();
}

// Handle loan removal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_loan'])) {
    error_log("Remove Loan POST: " . print_r($_POST, true));
    $loan_id = (int)$_POST['loan_id'];
    $member_id = (int)$_POST['member_id'];
    $group_id = (int)$_POST['group_id'];

    // Verify that the loan belongs to the member and the user has permission
    $sql = "SELECT l.id 
            FROM short_term_loan l 
            JOIN members m ON l.member_id = m.id 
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
    if ($result->num_rows === 0) {
        $error = "Invalid loan record or you do not have permission to remove it.";
    } else {
        // Set the loan's current_balance to 0 and status to 'paid'
        $current_balance = 0.00;
        $status = 'paid';
        $sql = "UPDATE short_term_loan SET current_balance = ?, status = ?, updated_at = NOW() WHERE id = ?";
        $stmt_remove = $conn->prepare($sql);
        if (!$stmt_remove) {
            error_log("Remove loan query prepare failed: " . $conn->error);
            die("Error preparing remove loan query: " . $conn->error);
        }
        $stmt_remove->bind_param("dsi", $current_balance, $status, $loan_id);
        if ($stmt_remove->execute()) {
            $success = "Short-term loan removed successfully!";
            logActivity($conn, $user_id, 'remove_loan', "Removed short-term loan ID $loan_id for member ID $member_id", $member_id);
            header("Location: shorttermloans.php?success=" . urlencode($success));
            exit();
        } else {
            $error = "Failed to remove short-term loan: " . $stmt_remove->error;
            error_log("Loan removal failed: " . $stmt_remove->error);
        }
        $stmt_remove->close();
    }
    $stmt_verify->close();
}

// Fetch all groups created by the user
$sql = "SELECT DISTINCT id, group_name, created_at FROM groups WHERE created_by = ? ORDER BY group_name";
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

// Fetch members and loan details for each group
$group_data = [];
$current_date = new DateTime();
$seen_loan_ids = [];
foreach ($groups as &$group) {
    $group_id = $group['id'];

    // Fetch total members in the group
    $sql = "SELECT COUNT(DISTINCT id) as total_members FROM members WHERE group_id = ?";
    $stmt_members_count = $conn->prepare($sql);
    if (!$stmt_members_count) {
        error_log("Members count query prepare failed: " . $conn->error);
        die("Error preparing members count query: " . $conn->error);
    }
    $stmt_members_count->bind_param("i", $group_id);
    $stmt_members_count->execute();
    $result = $stmt_members_count->get_result();
    $total_members = $result->fetch_assoc()['total_members'];
    $stmt_members_count->close();

    // Fetch total short-term loans for the group
    $sql = "SELECT COALESCE(SUM(loan_amount), 0) as total_group_loans 
            FROM short_term_loan l 
            JOIN members m ON l.member_id = m.id 
            WHERE m.group_id = ? AND l.current_balance > 0";
    $stmt_group_loans = $conn->prepare($sql);
    if (!$stmt_group_loans) {
        error_log("Group loans query prepare failed: " . $conn->error);
        die("Error preparing group loans query: " . $conn->error);
    }
    $stmt_group_loans->bind_param("i", $group_id);
    $stmt_group_loans->execute();
    $result = $stmt_group_loans->get_result();
    $total_group_loans = $result->fetch_assoc()['total_group_loans'];
    $stmt_group_loans->close();

    // Fetch members for this group using group_id
    $sql = "SELECT DISTINCT id, name FROM members WHERE group_id = ? ORDER BY name";
    $stmt_members = $conn->prepare($sql);
    if (!$stmt_members) {
        error_log("Members query prepare failed: " . $conn->error);
        die("Error preparing members query: " . $conn->error);
    }
    $stmt_members->bind_param("i", $group_id);
    $stmt_members->execute();
    $members_result = $stmt_members->get_result();
    $members = $members_result->fetch_all(MYSQLI_ASSOC);
    $stmt_members->close();

    // Fetch loan details for each member (only active loans with current_balance > 0)
    foreach ($members as &$member) {
        $member_id = $member['id'];

        $sql = "SELECT DISTINCT id, loan_amount, interest_rate, payment_time, current_balance, status, updated_at, created_at 
                FROM short_term_loan 
                WHERE member_id = ? AND group_id = ? AND current_balance > 0 
                ORDER BY created_at DESC LIMIT 1";
        $stmt_loan = $conn->prepare($sql);
        if (!$stmt_loan) {
            error_log("Loan query prepare failed: " . $conn->error);
            die("Error preparing loan query: " . $conn->error);
        }
        $stmt_loan->bind_param("ii", $member_id, $group_id);
        $stmt_loan->execute();
        $result = $stmt_loan->get_result();
        if ($result->num_rows > 0) {
            $loan = $result->fetch_assoc();
            if (!isset($seen_loan_ids[$loan['id']])) {
                $seen_loan_ids[$loan['id']] = true;
                error_log("Loan ID {$loan['id']} added for member ID {$member_id} in group ID {$group_id}");

                // Calculate days since last update or creation
                $last_update = $loan['updated_at'] ? new DateTime($loan['updated_at']) : new DateTime($loan['created_at']);
                $interval = $last_update->diff($current_date);
                $days = $interval->days;
                $periods = floor($days / 30); // Number of 30-day periods

                // Calculate display balance with 10% interest per 30 days
                $display_balance = (float)$loan['current_balance'];
                for ($i = 0; $i < $periods; $i++) {
                    $interest = $display_balance * ($loan['interest_rate'] / 100);
                    $display_balance += $interest;
                }

                // Update current_balance in the database if new periods have passed
                if ($periods > 0) {
                    $new_balance = (float)$loan['current_balance'];
                    for ($i = 0; $i < $periods; $i++) {
                        $interest = $new_balance * ($loan['interest_rate'] / 100);
                        $new_balance += $interest;
                    }
                    $sql_update = "UPDATE short_term_loan SET current_balance = ?, updated_at = NOW() WHERE id = ?";
                    $stmt_update_balance = $conn->prepare($sql_update);
                    if (!$stmt_update_balance) {
                        error_log("Update balance query prepare failed: " . $conn->error);
                        die("Error preparing update balance query: " . $conn->error);
                    }
                    $stmt_update_balance->bind_param("di", $new_balance, $loan['id']);
                    $stmt_update_balance->execute();
                    $stmt_update_balance->close();
                }

                $member['loan_id'] = $loan['id'];
                $member['loan_amount'] = $loan['loan_amount'];
                $member['interest_rate'] = $loan['interest_rate'];
                $member['payment_time'] = $loan['payment_time'];
                $member['current_balance'] = $new_balance ?? $loan['current_balance'];
                $member['display_balance'] = $display_balance;
                $member['status'] = ucfirst($loan['status']);
                $member['created_at'] = $loan['created_at'];

                // Fetch payment history from short_term_loan_payments
                $sql = "SELECT DISTINCT payment_amount, payment_date 
                        FROM short_term_loan_payments 
                        WHERE loan_id = ? AND member_id = ? 
                        ORDER BY payment_date DESC";
                $stmt_payments = $conn->prepare($sql);
                if (!$stmt_payments) {
                    error_log("Payments query prepare failed: " . $conn->error);
                    die("Error preparing payments query: " . $conn->error);
                }
                $stmt_payments->bind_param("ii", $loan['id'], $member_id);
                $stmt_payments->execute();
                $result = $stmt_payments->get_result();
                $member['payment_history'] = $result->fetch_all(MYSQLI_ASSOC);
                $stmt_payments->close();
            } else {
                error_log("Duplicate loan ID {$loan['id']} skipped for member ID {$member_id} in group ID {$group_id}");
            }
        } else {
            $member['loan_id'] = 0;
            $member['loan_amount'] = 0;
            $member['interest_rate'] = 0;
            $member['payment_time'] = '';
            $member['current_balance'] = 0;
            $member['display_balance'] = 0;
            $member['status'] = 'None';
            $member['created_at'] = null;
            $member['payment_history'] = [];
        }
        $stmt_loan->close();
    }

    $group['total_members'] = $total_members;
    $group['total_group_loans'] = $total_group_loans;
    $group['members'] = $members;
    $group_data[] = $group;
}

// Handle assign loan modal display
$assign_member_id = isset($_GET['assign_loan']) ? (int)$_GET['assign_loan'] : 0;
$assign_group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$assign_member = null;
if ($assign_member_id > 0 && $assign_group_id > 0) {
    // Verify that the member and group belong to the logged-in user
    $sql = "SELECT m.name 
            FROM members m 
            JOIN groups g ON m.group_id = g.id 
            WHERE m.id = ? AND m.group_id = ? AND g.created_by = ?";
    $stmt_member_details = $conn->prepare($sql);
    if (!$stmt_member_details) {
        error_log("Member details query prepare failed: " . $conn->error);
        die("Error preparing member details query: " . $conn->error);
    }
    $stmt_member_details->bind_param("iii", $assign_member_id, $assign_group_id, $user_id);
    $stmt_member_details->execute();
    $result = $stmt_member_details->get_result();
    $assign_member = $result->num_rows > 0 ? $result->fetch_assoc() : null;
    $stmt_member_details->close();

    if (!$assign_member) {
        $assign_member_id = 0;
        $assign_group_id = 0;
    }
}

// Handle edit loan modal display
$edit_member_id = isset($_GET['edit_loan']) ? (int)$_GET['edit_loan'] : 0;
$edit_group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$edit_member = null;
$edit_loan = null;
if ($edit_member_id > 0 && $edit_group_id > 0) {
    // Verify that the member and group belong to the logged-in user
    $sql = "SELECT m.name 
            FROM members m 
            JOIN groups g ON m.group_id = g.id 
            WHERE m.id = ? AND m.group_id = ? AND g.created_by = ?";
    $stmt_member_details = $conn->prepare($sql);
    if (!$stmt_member_details) {
        error_log("Member details query prepare failed: " . $conn->error);
        die("Error preparing member details query: " . $conn->error);
    }
    $stmt_member_details->bind_param("iii", $edit_member_id, $edit_group_id, $user_id);
    $stmt_member_details->execute();
    $result = $stmt_member_details->get_result();
    $edit_member = $result->num_rows > 0 ? $result->fetch_assoc() : null;
    $stmt_member_details->close();

    if ($edit_member) {
        // Fetch the loan details for editing
        $sql = "SELECT id, loan_amount, payment_time 
                FROM short_term_loan 
                WHERE member_id = ? AND group_id = ? AND current_balance > 0 
                ORDER BY created_at DESC LIMIT 1";
        $stmt_loan_details = $conn->prepare($sql);
        if (!$stmt_loan_details) {
            error_log("Loan details query prepare failed: " . $conn->error);
            die("Error preparing loan details query: " . $conn->error);
        }
        $stmt_loan_details->bind_param("ii", $edit_member_id, $edit_group_id);
        $stmt_loan_details->execute();
        $result = $stmt_loan_details->get_result();
        $edit_loan = $result->num_rows > 0 ? $result->fetch_assoc() : null;
        $stmt_loan_details->close();
    }

    if (!$edit_member || !$edit_loan) {
        $edit_member_id = 0;
        $edit_group_id = 0;
        $edit_loan = null;
    }
}

// Fetch success message from query string
$success = isset($_GET['success']) ? urldecode($_GET['success']) : $success;

// Close the database connection
$conn->close();
error_log("Rendering HTML for shorttermloans.php");
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Short-Term Loans</title>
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
      padding: 30px;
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
    .group-section {
      background: white;
      padding: 25px;
      border-radius: 10px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.05);
      max-width: 1000px;
      margin: 30px auto;
    }
    .group-section h2 {
      font-size: 22px;
      color: #333;
      margin-bottom: 20px;
      font-weight: 600;
    }
    .group-details {
      display: flex;
      flex-wrap: wrap;
      gap: 20px;
      margin-bottom: 20px;
      padding: 15px;
      background: #f8f9fa;
      border-radius: 8px;
      border-left: 4px solid #1a2a6c;
    }
    .group-details p {
      margin: 0;
      font-size: 14px;
      color: #555;
    }
    .group-details p strong {
      color: #333;
      font-weight: 600;
    }
    .group-section h3 {
      font-size: 18px;
      color: #1a2a6c;
      margin: 15px 0 10px;
      font-weight: 500;
    }
    .table-container {
      max-height: 400px; /* Adjust height as needed */
      overflow-y: auto;
      position: relative;
      margin-top: 10px;
      border: 1px solid #e0e0e0;
      border-radius: 8px;
    }
    .group-section table {
      width: 100%;
      border-collapse: collapse;
    }
    .group-section table th, .group-section table td {
      padding: 12px;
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
    .group-section .action-buttons a, .group-section .action-buttons button {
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
    .group-section .action-buttons a.assign-loan-btn {
      background: #1a2a6c;
      color: #ffffff;
    }
    .group-section .action-buttons a.assign-loan-btn:hover {
      background: #4b6cb7;
      transform: translateY(-2px);
    }
    .group-section .action-buttons a.assign-loan-btn.disabled {
      background: #cccccc;
      cursor: not-allowed;
      transform: none;
    }
    .group-section .action-buttons a.assign-loan-btn.disabled:hover {
      background: #cccccc;
    }
    .group-section .action-buttons a.edit-loan-btn {
      background: #28a745;
      color: #ffffff;
    }
    .group-section .action-buttons a.edit-loan-btn:hover {
      background: #218838;
      transform: translateY(-2px);
    }
    .group-section .action-buttons button.remove-loan-btn {
      background: #dc3545;
      color: #ffffff;
    }
    .group-section .action-buttons button.remove-loan-btn:hover {
      background: #c82333;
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
    .status-none {
      color: #666;
      background: #e9ecef;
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
      max-width: 500px;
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
    .modal-content .form-group input {
      width: 100%;
      padding: 12px;
      border: 1px solid #ddd;
      border-radius: 8px;
      font-size: 14px;
      transition: border-color 0.3s;
    }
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
      max-height: 300px; /* Adjust for modal table */
      overflow-y: auto;
      position: relative;
      margin-top: 10px;
      border: 1px solid #e0e0e0;
      border-radius: 8px;
    }
    .modal-content table {
      width: 100%;
      border-collapse: collapse;
    }
    .modal-content table th, .modal-content table td {
      padding: 12px;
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
      margin: 20px 0;
      max-width: 500px;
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
    .group-search-bar {
      margin: 15px 0;
      max-width: 400px;
      position: relative;
    }
    .group-search-bar input {
      width: 100%;
      padding: 10px 35px 10px 12px;
      border: 1px solid #ddd;
      border-radius: 8px;
      font-size: 13px;
      transition: border-color 0.3s;
    }
    .group-search-bar input:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
    }
    .group-search-bar::before {
      content: '\f002';
      font-family: 'Font Awesome 6 Free';
      font-weight: 900;
      position: absolute;
      right: 12px;
      top: 50%;
      transform: translateY(-50%);
      color: #999;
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
      .header .user-info {
        flex-wrap: wrap;
        justify-content: center;
      }
      .table-container {
        max-height: 300px; /* Adjust for smaller screens */
      }
      .group-section table {
        font-size: 12px;
      }
      .group-section table th, .group-section table td {
        padding: 10px;
      }
      .group-section .action-buttons a, .group-section .action-buttons button {
        min-width: 100px;
        padding: 6px 12px;
        font-size: 12px;
      }
      .sidebar ul {
        max-height: calc(100vh - 110px);
      }
      .search-bar input, .group-search-bar input {
        padding: 10px 35px 10px 12px;
        font-size: 13px;
      }
      .search-bar::before, .group-search-bar::before {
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
      .table-container {
        max-height: 250px; /* Adjust for smaller screens */
      }
      .group-section .action-buttons a, .group-section .action-buttons button {
        min-width: 90px;
        padding: 5px 10px;
        font-size: 11px;
      }
      .sidebar ul {
        max-height: 300px;
      }
      .search-bar input, .group-search-bar input {
        padding: 8px 30px 8px 10px;
        font-size: 12px;
      }
      .search-bar::before, .group-search-bar::before {
        right: 10px;
      }
      .group-details {
        flex-direction: column;
        gap: 10px;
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
      <h1>Short-Term Loans</h1>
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

    <!-- Global Search Bar for Groups -->
    <div class="search-bar">
      <input type="text" id="globalSearchInput" placeholder="Search groups by name or ID...">
    </div>

    <!-- Display Groups and Members -->
    <?php if (count($group_data) > 0): ?>
      <?php foreach ($group_data as $group): ?>
        <div class="group-section" data-group-id="<?php echo $group['id']; ?>">
          <h2>Members in <?php echo htmlspecialchars($group['group_name']); ?> (Group ID: <?php echo $group['id']; ?>)</h2>
          <!-- Group Details -->
          <div class="group-details">
            <p><strong>Total Members:</strong> <?php echo $group['total_members']; ?></p>
            <p><strong>Total Short-Term Loans:</strong> <?php echo number_format($group['total_group_loans'], 2); ?></p>
            <p><strong>Created On:</strong> <?php echo date('d M Y', strtotime($group['created_at'])); ?></p>
          </div>
          <!-- Group-specific Search Bar for Member Names -->
          <div class="group-search-bar">
            <input type="text" class="member-search-input" placeholder="Search members in this group..." data-group-id="<?php echo $group['id']; ?>">
          </div>
          <?php if (isset($error)): ?>
            <div class="message error"><?php echo htmlspecialchars($error); ?></div>
          <?php elseif (isset($success)): ?>
            <div class="message success"><?php echo htmlspecialchars($success); ?></div>
          <?php endif; ?>
          <?php if (count($group['members']) > 0): ?>
            <div class="table-container">
              <table>
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>Loan Amount</th>
                    <th>Balance (with Interest)</th>
                    <th>Payment Due</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($group['members'] as $member): ?>
                    <tr data-member-id="<?php echo $member['id']; ?>" data-loan-id="<?php echo $member['loan_id']; ?>">
                      <td><?php echo htmlspecialchars($member['name']); ?> (Member ID: <?php echo $member['id']; ?>)</td>
                      <td><?php echo number_format($member['loan_amount'], 2); ?></td>
                      <td><?php echo number_format($member['display_balance'], 2); ?></td>
                      <td><?php echo htmlspecialchars($member['payment_time']); ?></td>
                      <td><span class="status-<?php echo strtolower($member['status']); ?>"><?php echo $member['status']; ?></span></td>
                      <td class="action-buttons">
                        <?php if ($member['status'] === 'None'): ?>
                          <a href="?assign_loan=<?php echo $member['id']; ?>&group_id=<?php echo $group['id']; ?>" class="assign-loan-btn">Assign Loan</a>
                        <?php else: ?>
                          <a href="#" class="assign-loan-btn disabled">Assign Loan</a>
                          <a href="?edit_loan=<?php echo $member['id']; ?>&group_id=<?php echo $group['id']; ?>" class="edit-loan-btn">Edit Loan</a>
                          <form method="POST" style="display:inline;">
                            <input type="hidden" name="loan_id" value="<?php echo $member['loan_id']; ?>">
                            <input type="hidden" name="member_id" value="<?php echo $member['id']; ?>">
                            <input type="hidden" name="group_id" value="<?php echo $group['id']; ?>">
                            <button type="submit" name="remove_loan" class="remove-loan-btn" onclick="return confirm('Are you sure you want to mark this loan as paid?');">Mark as Paid</button>
                          </form>
                        <?php endif; ?>
                      </td>
                    </tr>
                    <?php if (!empty($member['payment_history'])): ?>
                      <tr class="payment-history" data-member-id="<?php echo $member['id']; ?>">
                        <td colspan="6">
                          <h3>Payment History</h3>
                          <div class="table-container">
                            <table>
                              <thead>
                                <tr>
                                  <th>Payment Date</th>
                                  <th>Amount Paid</th>
                                </tr>
                              </thead>
                              <tbody>
                                <?php foreach ($member['payment_history'] as $payment): ?>
                                  <tr>
                                    <td><?php echo htmlspecialchars($payment['payment_date']); ?></td>
                                    <td><?php echo number_format($payment['payment_amount'], 2); ?></td>
                                  </tr>
                                <?php endforeach; ?>
                              </tbody>
                            </table>
                          </div>
                        </td>
                      </tr>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <p>No members found in this group.</p>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="group-section">
        <p>No groups found. Register a group to get started.</p>
      </div>
    <?php endif; ?>

    <!-- Modal for Assigning Loan -->
    <?php if ($assign_member): ?>
      <div id="assignLoanModal" class="modal" style="display: flex;">
    <?php else: ?>
      <div id="assignLoanModal" class="modal">
    <?php endif; ?>
      <div class="modal-content">
        <span class="close">×</span>
        <h2>Assign Loan to <?php echo htmlspecialchars($assign_member['name'] ?? ''); ?></h2>
        <?php if (isset($error) && $assign_member): ?>
          <div class="message error"><?php echo htmlspecialchars($error); ?></div>
        <?php elseif (isset($success) && $assign_member): ?>
          <div class="message success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <form method="POST" action="">
          <input type="hidden" name="member_id" value="<?php echo $assign_member_id; ?>">
          <input type="hidden" name="group_id" value="<?php echo $assign_group_id; ?>">
          <div class="form-group">
            <label for="loan_amount">Loan Amount</label>
            <input type="number" name="loan_amount" id="loan_amount" step="0.01" min="0" required>
          </div>
          <div class="form-group">
            <label for="payment_time">Payment Due Date</label>
            <input type="date" name="payment_time" id="payment_time" required>
          </div>
          <button type="submit" name="assign_loan">Assign Loan</button>
        </form>
      </div>
    </div>

    <!-- Modal for Editing Loan -->
    <?php if ($edit_member && $edit_loan): ?>
      <div id="editLoanModal" class="modal" style="display: flex;">
    <?php else: ?>
      <div id="editLoanModal" class="modal">
    <?php endif; ?>
      <div class="modal-content">
        <span class="close">×</span>
        <h2>Edit Loan for <?php echo htmlspecialchars($edit_member['name'] ?? ''); ?></h2>
        <?php if (isset($error) && $edit_member): ?>
          <div class="message error"><?php echo htmlspecialchars($error); ?></div>
        <?php elseif (isset($success) && $edit_member): ?>
          <div class="message success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <form method="POST" action="">
          <input type="hidden" name="loan_id" value="<?php echo $edit_loan['id'] ?? 0; ?>">
          <input type="hidden" name="member_id" value="<?php echo $edit_member_id; ?>">
          <input type="hidden" name="group_id" value="<?php echo $edit_group_id; ?>">
          <div class="form-group">
            <label for="loan_amount">Loan Amount</label>
            <input type="number" name="loan_amount" id="loan_amount" step="0.01" min="0" value="<?php echo htmlspecialchars($edit_loan['loan_amount'] ?? 0); ?>" required>
          </div>
          <div class="form-group">
            <label for="payment_time">Payment Due Date</label>
            <input type="date" name="payment_time" id="payment_time" value="<?php echo htmlspecialchars($edit_loan['payment_time'] ?? ''); ?>" required>
          </div>
          <button type="submit" name="update_loan">Update Loan</button>
        </form>
      </div>
    </div>
  </div>

  <script>
    // Get modal elements
    const assignModal = document.getElementById("assignLoanModal");
    const editModal = document.getElementById("editLoanModal");
    const closes = document.getElementsByClassName("close");

    // Track displayed loans to prevent duplicates
    const displayedLoanIds = new Set();

    // Function to close all modals and update URL
    function closeModal(modal) {
        modal.style.display = "none";
        const urlParams = new URLSearchParams(window.location.search);
        urlParams.delete('assign_loan');
        urlParams.delete('edit_loan');
        urlParams.delete('group_id');
        window.history.replaceState({}, document.title, "shorttermloans.php?" + urlParams.toString());
    }

    // Close modals when the close button is clicked
    Array.from(closes).forEach(close => {
        close.addEventListener("click", function() {
            closeModal(this.closest('.modal'));
        });
    });

    // Close modals when clicking outside of them
    window.addEventListener("click", function(event) {
        if (event.target == assignModal) {
            closeModal(assignModal);
        }
        if (event.target == editModal) {
            closeModal(editModal);
        }
    });

    // Global search functionality for groups
    document.getElementById('globalSearchInput').addEventListener('input', function(e) {
        const searchTerm = e.target.value.toLowerCase();
        const groupSections = document.querySelectorAll('.group-section');

        groupSections.forEach(section => {
            const groupName = section.querySelector('h2').textContent.toLowerCase();
            const groupId = section.getAttribute('data-group-id');
            if (groupName.includes(searchTerm) || groupId.includes(searchTerm)) {
                section.style.display = '';
            } else {
                section.style.display = 'none';
            }
        });
    });

    // Group-specific search functionality for member names
    document.querySelectorAll('.member-search-input').forEach(input => {
        input.addEventListener('input', function(e) {
            const searchTerm = e.target.value.toLowerCase();
            const groupId = e.target.getAttribute('data-group-id');
            const groupSection = document.querySelector(`.group-section[data-group-id="${groupId}"]`);
            const memberRows = groupSection.querySelectorAll('tbody tr[data-member-id]');

            memberRows.forEach(row => {
                const memberName = row.cells[0].textContent.toLowerCase();
                const memberId = row.getAttribute('data-member-id');
                if (memberName.includes(searchTerm)) {
                    row.style.display = '';
                    // Show related payment history if it exists
                    const historyRow = groupSection.querySelector(`tr.payment-history[data-member-id="${memberId}"]`);
                    if (historyRow) {
                        historyRow.style.display = '';
                    }
                } else {
                    row.style.display = 'none';
                    // Hide related payment history
                    const historyRow = groupSection.querySelector(`tr.payment-history[data-member-id="${memberId}"]`);
                    if (historyRow) {
                        historyRow.style.display = 'none';
                    }
                }
            });
        });
    });

    // Prevent duplicate loan rows in the UI
    document.querySelectorAll('.group-section table tbody tr[data-loan-id]').forEach(row => {
        const loanId = row.getAttribute('data-loan-id');
        if (loanId && loanId !== '0') {
            if (displayedLoanIds.has(loanId)) {
                console.warn(`Duplicate loan ID ${loanId} detected in UI, removing row`);
                row.remove();
                // Also remove associated payment history row
                const memberId = row.getAttribute('data-member-id');
                const historyRow = document.querySelector(`tr.payment-history[data-member-id="${memberId}"]`);
                if (historyRow) {
                    historyRow.remove();
                }
            } else {
                displayedLoanIds.add(loanId);
            }
        }
    });
  </script>
</body>
</html>