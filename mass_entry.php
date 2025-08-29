<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Log start of script
error_log("Starting mass_entry.php");

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    error_log("Redirecting to index.php: User not logged in");
    header("Location: index.php");
    exit();
}

// Include the helper function for logging activities
if (!file_exists('utils.php')) {
    error_log("utils.php not found");
}
include 'utils.php';

// Database connection (XAMPP defaults)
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
error_log("Successfully connected to database");

// Fetch profile picture and full name
$user_id = (int)$_SESSION['user_id'];
$sql = "SELECT profile_picture, full_name, role FROM users WHERE id = ?";
$stmt_profile = $conn->prepare($sql);
if (!$stmt_profile) {
    error_log("Profile query prepare failed: " . $conn->error);
    die("Failed to prepare query: " . $conn->error);
}
$stmt_profile->bind_param("i", $user_id);
$stmt_profile->execute();
$result = $stmt_profile->get_result();
$user = $result->fetch_assoc();
$stmt_profile->close();
if (!$user) {
    error_log("User not found for ID: $user_id");
    header("Location: index.php");
    exit();
}
$profile_picture = $user['profile_picture'] ? htmlspecialchars($user['profile_picture']) : 'https://via.placeholder.com/30';
$_SESSION['full_name'] = $user['full_name'];
$_SESSION['role'] = $user['role'] ?? '';

// Handle logout
if (isset($_GET['logout']) && $_GET['logout'] == 'true') {
    if (file_exists('utils.php')) {
        logActivity($conn, $user_id, 'logout', "User logged out");
    }
    session_destroy();
    error_log("User logged out");
    header("Location: index.php");
    exit();
}

// Fetch groups for the user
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

// Fetch all users for the meeting popup
$sql = "SELECT id, full_name FROM users ORDER BY full_name";
$stmt_users = $conn->prepare($sql);
if (!$stmt_users) {
    error_log("Users query prepare failed: " . $conn->error);
    die("Error preparing users query: " . $conn->error);
}
$stmt_users->execute();
$users_result = $stmt_users->get_result();
$users = $users_result->fetch_all(MYSQLI_ASSOC);
$stmt_users->close();

// Fetch all next meetings for display
$sql = "SELECT nm.id, nm.group_id, g.group_name, u.full_name AS officer_name, nm.meeting_date, nm.venue, nm.time, nm.created_at 
        FROM next_meeting nm 
        JOIN groups g ON nm.group_id = g.id 
        LEFT JOIN users u ON nm.user_id = u.id 
        WHERE g.created_by = ? 
        ORDER BY nm.meeting_date ASC";
$stmt_meetings = $conn->prepare($sql);
if (!$stmt_meetings) {
    error_log("Meetings query prepare failed: " . $conn->error);
    die("Error preparing meetings query: " . $conn->error);
}
$stmt_meetings->bind_param("i", $user_id);
$stmt_meetings->execute();
$meetings_result = $stmt_meetings->get_result();
$meetings = $meetings_result->fetch_all(MYSQLI_ASSOC);
$stmt_meetings->close();

// Handle next meeting form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['schedule_meeting'])) {
    header('Content-Type: application/json');
    $group_id = (int)$_POST['group_id'];
    $user_id = (int)$_POST['user_id'];
    $meeting_date = $_POST['meeting_date'];
    $meeting_id = isset($_POST['meeting_id']) ? (int)$_POST['meeting_id'] : null;
    $venue = trim($_POST['venue']) ?: '';
    $time = trim($_POST['time']) ?: '';

    if (empty($group_id) || empty($user_id) || empty($meeting_date)) {
        echo json_encode(['success' => false, 'message' => 'Group, officer, and meeting date are required.']);
        exit();
    }

    // Verify group and user exist
    $sql = "SELECT id FROM groups WHERE id = ? AND created_by = ?";
    $stmt_verify_group = $conn->prepare($sql);
    $stmt_verify_group->bind_param("ii", $group_id, $_SESSION['user_id']);
    $stmt_verify_group->execute();
    if ($stmt_verify_group->get_result()->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid group selected.']);
        exit();
    }
    $stmt_verify_group->close();

    $sql = "SELECT id FROM users WHERE id = ?";
    $stmt_verify_user = $conn->prepare($sql);
    $stmt_verify_user->bind_param("i", $user_id);
    $stmt_verify_user->execute();
    if ($stmt_verify_user->get_result()->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid officer selected.']);
        exit();
    }
    $stmt_verify_user->close();

    if ($meeting_id) {
        // Update existing meeting
        $sql = "UPDATE next_meeting SET group_id = ?, user_id = ?, meeting_date = ?, venue = ?, time = ?, updated_at = NOW() WHERE id = ? AND EXISTS (SELECT 1 FROM groups WHERE id = ? AND created_by = ?)";
        $stmt_meeting = $conn->prepare($sql);
        $stmt_meeting->bind_param("iisssiii", $group_id, $user_id, $meeting_date, $venue, $time, $meeting_id, $group_id, $_SESSION['user_id']);
        if ($stmt_meeting->execute()) {
            if ($stmt_meeting->affected_rows > 0) {
                logActivity($conn, $_SESSION['user_id'], 'edit_meeting', "Edited meeting ID $meeting_id for group ID $group_id with officer ID $user_id on $meeting_date at $venue ($time)");
                echo json_encode(['success' => true, 'message' => 'Meeting updated successfully.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'No meeting found or unauthorized.']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update meeting: ' . $stmt_meeting->error]);
        }
        $stmt_meeting->close();
    } else {
        // Insert new meeting
        $sql = "INSERT INTO next_meeting (group_id, user_id, meeting_date, venue, time, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                meeting_date = VALUES(meeting_date),
                venue = VALUES(venue),
                time = VALUES(time),
                updated_at = NOW()";
        $stmt_meeting = $conn->prepare($sql);
        $stmt_meeting->bind_param("iisss", $group_id, $user_id, $meeting_date, $venue, $time);
        if ($stmt_meeting->execute()) {
            logActivity($conn, $_SESSION['user_id'], 'schedule_meeting', "Scheduled meeting for group ID $group_id with officer ID $user_id on $meeting_date at $venue ($time)");
            echo json_encode(['success' => true, 'message' => 'Meeting scheduled successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to schedule meeting: ' . $stmt_meeting->error]);
        }
        $stmt_meeting->close();
    }
    exit();
}

// Handle delete meeting request
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_meeting'])) {
    header('Content-Type: application/json');
    $meeting_id = (int)$_POST['meeting_id'];

    // Verify the meeting belongs to the user's group
    $sql = "DELETE FROM next_meeting WHERE id = ? AND EXISTS (SELECT 1 FROM groups g WHERE g.id = next_meeting.group_id AND g.created_by = ?)";
    $stmt_delete = $conn->prepare($sql);
    if (!$stmt_delete) {
        error_log("Delete query prepare failed: " . $conn->error);
        echo json_encode(['success' => false, 'message' => 'Failed to prepare delete query.']);
        exit();
    }
    $stmt_delete->bind_param("ii", $meeting_id, $user_id);
    if ($stmt_delete->execute()) {
        if ($stmt_delete->affected_rows > 0) {
            logActivity($conn, $user_id, 'delete_meeting', "Deleted meeting ID $meeting_id");
            echo json_encode(['success' => true, 'message' => 'Meeting deleted successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'No meeting found or unauthorized.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to delete meeting: ' . $stmt_delete->error]);
    }
    $stmt_delete->close();
    exit();
}

// Handle member update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_member'])) {
    header('Content-Type: application/json');
    $member_id = (int)$_POST['member_id'];
    $group_id = (int)$_POST['group_id'];
    $entry_date = $_POST['entry_date'];
    $savings_paid = floatval($_POST['savings_paid'] ?? 0);
    $booster_paid = floatval($_POST['booster_paid'] ?? 0);
    $short_term_loan_payment = floatval($_POST['short_term_loan'] ?? 0);
    $long_term_loan_payment = floatval($_POST['long_term_loan'] ?? 0);

    if (empty($entry_date)) {
        echo json_encode(['success' => false, 'message' => 'Entry date is required.']);
        exit();
    }

    // Validate inputs
    if ($savings_paid < 0) {
        echo json_encode(['success' => false, 'message' => 'Savings payment cannot be negative.']);
        exit();
    }
    if ($booster_paid < 0) {
        echo json_encode(['success' => false, 'message' => 'Booster payment cannot be negative.']);
        exit();
    }
    if ($short_term_loan_payment < 0) {
        echo json_encode(['success' => false, 'message' => 'Short-term loan payment cannot be negative.']);
        exit();
    }
    if ($long_term_loan_payment < 0) {
        echo json_encode(['success' => false, 'message' => 'Long-term loan payment cannot be negative.']);
        exit();
    }

    // Verify member and group
    $sql = "SELECT m.id FROM members m JOIN groups g ON m.group_id = g.id WHERE m.id = ? AND g.id = ? AND g.created_by = ?";
    $stmt_verify = $conn->prepare($sql);
    if (!$stmt_verify) {
        error_log("Member verification failed: " . $conn->error);
        echo json_encode(['success' => false, 'message' => 'Verification failed.']);
        exit();
    }
    $stmt_verify->bind_param("iii", $member_id, $group_id, $user_id);
    $stmt_verify->execute();
    if ($stmt_verify->get_result()->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid member or group selected.']);
        exit();
    }
    $stmt_verify->close();

    $conn->begin_transaction();
    $updated_sections = [];
    $errors = [];

    try {
        // Savings
        if ($savings_paid > 0) {
            $sql = "SELECT COALESCE(SUM(savings_balance), 0) as total_savings FROM savings_paid WHERE member_id = ?";
            $stmt_savings_balance = $conn->prepare($sql);
            $stmt_savings_balance->bind_param("i", $member_id);
            $stmt_savings_balance->execute();
            $total_savings = $stmt_savings_balance->get_result()->fetch_assoc()['total_savings'];
            $stmt_savings_balance->close();

            $savings_balance = $total_savings + $savings_paid;
            $sql = "INSERT INTO savings_paid (member_id, date, savings_paid, savings_balance, created_at)
                    VALUES (?, ?, ?, ?, NOW())";
            $stmt_savings = $conn->prepare($sql);
            $stmt_savings->bind_param("isdd", $member_id, $entry_date, $savings_paid, $savings_balance);
            if (!$stmt_savings->execute()) {
                throw new Exception("Failed to save savings: " . $stmt_savings->error);
            }
            $stmt_savings->close();
            $updated_sections[] = 'Savings';
        }
?>
<?php
        // Booster
        if ($booster_paid > 0) {
            // Get the latest booster balance for this member
            $sql = "SELECT booster_balance 
                    FROM boosters 
                    WHERE member_id = ? 
                    ORDER BY date DESC, id DESC 
                    LIMIT 1";
            $stmt_booster_balance = $conn->prepare($sql);
            if (!$stmt_booster_balance) {
                throw new Exception("Failed to prepare booster balance query: " . $conn->error);
            }
            $stmt_booster_balance->bind_param("i", $member_id);
            $stmt_booster_balance->execute();
            $result = $stmt_booster_balance->get_result();
            $current_balance = $result->num_rows > 0 ? $result->fetch_assoc()['booster_balance'] : 0.00;
            $stmt_booster_balance->close();

            // Calculate new balance
            $booster_balance = $current_balance + $booster_paid;

            // Insert new booster record
            $sql = "INSERT INTO boosters (member_id, date, booster_paid, booster_balance, created_at)
                    VALUES (?, ?, ?, ?, NOW())";
            $stmt_booster = $conn->prepare($sql);
            if (!$stmt_booster) {
                throw new Exception("Failed to prepare booster insert query: " . $conn->error);
            }
            $stmt_booster->bind_param("isdd", $member_id, $entry_date, $booster_paid, $booster_balance);
            if (!$stmt_booster->execute()) {
                throw new Exception("Failed to save booster: " . $stmt_booster->error);
            }
            $stmt_booster->close();
            $updated_sections[] = 'Booster';
        }

        // Short-Term Loan Payment
        if ($short_term_loan_payment > 0) {
            $sql = "SELECT id, current_balance, loan_amount, interest_rate FROM short_term_loan WHERE member_id = ? AND status = 'active' LIMIT 1";
            $stmt_check = $conn->prepare($sql);
            $stmt_check->bind_param("i", $member_id);
            $stmt_check->execute();
            $short_loan = $stmt_check->get_result()->fetch_assoc();
            $stmt_check->close();

            if ($short_loan) {
                if ($short_term_loan_payment > $short_loan['current_balance']) {
                    $errors[] = "Short-term loan payment (" . number_format($short_term_loan_payment, 2) . ") exceeds current balance (" . number_format($short_loan['current_balance'], 2) . ")";
                } else {
                    // Check for existing payment on this date
                    $sql = "SELECT id, payment_amount FROM short_term_loan_payments WHERE loan_id = ? AND payment_date = ?";
                    $stmt_check_payment = $conn->prepare($sql);
                    $stmt_check_payment->bind_param("is", $short_loan['id'], $entry_date);
                    $stmt_check_payment->execute();
                    $existing_payment = $stmt_check_payment->get_result()->fetch_assoc();
                    $stmt_check_payment->close();

                    if ($existing_payment) {
                        $new_payment_amount = $existing_payment['payment_amount'] + $short_term_loan_payment;
                        $sql = "UPDATE short_term_loan_payments SET payment_amount = ? WHERE id = ?";
                        $stmt_payment = $conn->prepare($sql);
                        $stmt_payment->bind_param("di", $new_payment_amount, $existing_payment['id']);
                    } else {
                        $sql = "INSERT INTO short_term_loan_payments (loan_id, member_id, group_id, payment_amount, payment_date, created_at)
                                VALUES (?, ?, ?, ?, ?, NOW())";
                        $stmt_payment = $conn->prepare($sql);
                        $stmt_payment->bind_param("iiids", $short_loan['id'], $member_id, $group_id, $short_term_loan_payment, $entry_date);
                    }
                    if (!$stmt_payment->execute()) {
                        throw new Exception("Failed to save short-term loan payment: " . $stmt_payment->error);
                    }
                    $stmt_payment->close();

                    $new_balance = $short_loan['current_balance'] - $short_term_loan_payment;
                    $status = ($new_balance <= 0) ? 'paid' : 'active';
                    $sql = "UPDATE short_term_loan SET current_balance = ?, status = ? WHERE id = ?";
                    $stmt_short_term = $conn->prepare($sql);
                    $stmt_short_term->bind_param("dsi", $new_balance, $status, $short_loan['id']);
                    if (!$stmt_short_term->execute()) {
                        throw new Exception("Failed to update short-term loan: " . $stmt_short_term->error);
                    }
                    $stmt_short_term->close();
                    $updated_sections[] = 'Short-Term Loan (deducted)';
                }
            } else {
                $errors[] = 'Member does not have an active short-term loan';
            }
        }

        // Long-Term Loan Payment
        if ($long_term_loan_payment > 0) {
            $sql = "SELECT id, current_balance, total_due FROM long_term_loan WHERE member_id = ? AND status = 'active' LIMIT 1";
            $stmt_check = $conn->prepare($sql);
            $stmt_check->bind_param("i", $member_id);
            $stmt_check->execute();
            $long_loan = $stmt_check->get_result()->fetch_assoc();
            $stmt_check->close();

            if ($long_loan) {
                if ($long_term_loan_payment > $long_loan['current_balance']) {
                    $errors[] = "Long-term loan payment (" . number_format($long_term_loan_payment, 2) . ") exceeds current balance (" . number_format($long_loan['current_balance'], 2) . ")";
                } else {
                    // Check for existing payment on this date
                    $sql = "SELECT id, payment_amount FROM long_term_loan_payments WHERE loan_id = ? AND payment_date = ?";
                    $stmt_check_payment = $conn->prepare($sql);
                    $stmt_check_payment->bind_param("is", $long_loan['id'], $entry_date);
                    $stmt_check_payment->execute();
                    $existing_payment = $stmt_check_payment->get_result()->fetch_assoc();
                    $stmt_check_payment->close();

                    if ($existing_payment) {
                        $new_payment_amount = $existing_payment['payment_amount'] + $long_term_loan_payment;
                        $sql = "UPDATE long_term_loan_payments SET payment_amount = ? WHERE id = ?";
                        $stmt_payment = $conn->prepare($sql);
                        $stmt_payment->bind_param("di", $new_payment_amount, $existing_payment['id']);
                    } else {
                        $sql = "INSERT INTO long_term_loan_payments (loan_id, member_id, group_id, payment_amount, payment_date, created_at)
                                VALUES (?, ?, ?, ?, ?, NOW())";
                        $stmt_payment = $conn->prepare($sql);
                        $stmt_payment->bind_param("iiids", $long_loan['id'], $member_id, $group_id, $long_term_loan_payment, $entry_date);
                    }
                    if (!$stmt_payment->execute()) {
                        throw new Exception("Failed to save long-term loan payment: " . $stmt_payment->error);
                    }
                    $stmt_payment->close();

                    $new_balance = $long_loan['current_balance'] - $long_term_loan_payment;
                    $new_total_due = $long_loan['total_due'] - $long_term_loan_payment;
                    $status = ($new_balance <= 0) ? 'paid' : 'active';
                    $sql = "UPDATE long_term_loan SET current_balance = ?, total_due = ?, status = ? WHERE id = ?";
                    $stmt_long_term = $conn->prepare($sql);
                    $stmt_long_term->bind_param("ddsi", $new_balance, $new_total_due, $status, $long_loan['id']);
                    if (!$stmt_long_term->execute()) {
                        throw new Exception("Failed to update long-term loan: " . $stmt_long_term->error);
                    }
                    $stmt_long_term->close();
                    $updated_sections[] = 'Long-Term Loan (deducted)';
                }
            } else {
                $errors[] = 'Member does not have an active long-term loan';
            }
        }

        // Log to mass_entry_history
        if (!empty($updated_sections) || !empty($errors)) {
            $sql = "INSERT INTO mass_entry_history (member_id, group_id, user_id, savings_paid, booster_paid, short_term_loan, long_term_loan, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                    ON DUPLICATE KEY UPDATE
                    savings_paid = savings_paid + VALUES(savings_paid),
                    booster_paid = booster_paid + VALUES(booster_paid),
                    short_term_loan = short_term_loan + VALUES(short_term_loan),
                    long_term_loan = long_term_loan + VALUES(long_term_loan)";
            $stmt_history = $conn->prepare($sql);
            $stmt_history->bind_param("iiidddd", $member_id, $group_id, $user_id, $savings_paid, $booster_paid, $short_term_loan_payment, $long_term_loan_payment);
            if (!$stmt_history->execute()) {
                throw new Exception("Failed to save history: " . $stmt_history->error);
            }
            $stmt_history->close();
        }

        // Log activity
        if (file_exists('utils.php') && !empty($updated_sections)) {
            $description = "Updated details for member ID $member_id in group ID $group_id: " . implode(", ", $updated_sections);
            logActivity($conn, $user_id, 'update_member', $description, $member_id);
        }

        $conn->commit();
        $message = "Update successful!";
        if (!empty($errors)) {
            $message .= " " . implode(". ", $errors) . ".";
        }
        if (!empty($updated_sections)) {
            $message .= " Updated: " . implode(", ", $updated_sections) . ".";
        }
        echo json_encode(['success' => true, 'message' => $message]);
    } catch (Exception $e) {
        $conn->rollback();
        error_log("Member update failed: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => "Failed to update: " . $e->getMessage()]);
    }
    exit();
}

// Handle AJAX request for group members
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['fetch_members'])) {
    header('Content-Type: application/json');
    $group_id = (int)$_POST['group_id'];

    error_log("Fetching members for group_id: $group_id, user_id: $user_id");

    // Verify group belongs to user
    $sql = "SELECT id FROM groups WHERE id = ? AND created_by = ?";
    $stmt_verify = $conn->prepare($sql);
    if (!$stmt_verify) {
        error_log("Group verification query failed: " . $conn->error);
        echo json_encode(['error' => 'Failed to verify group']);
        exit();
    }
    $stmt_verify->bind_param("ii", $group_id, $user_id);
    $stmt_verify->execute();
    $result = $stmt_verify->get_result();
    if ($result->num_rows === 0) {
        error_log("Invalid group selected: group_id $group_id not found for user_id $user_id");
        echo json_encode(['error' => 'Invalid group selected']);
        exit();
    }
    $stmt_verify->close();

    // Fetch group members
    $sql = "SELECT m.id, mn.member_no, m.name, m.id_no,
                   (SELECT COUNT(*) FROM short_term_loan stl WHERE stl.member_id = m.id AND stl.status = 'active') as has_short_term_loan,
                   (SELECT COUNT(*) FROM long_term_loan ltl WHERE ltl.member_id = m.id AND ltl.status = 'active') as has_long_term_loan
            FROM members m
            LEFT JOIN member_numbers mn ON m.id = mn.member_id AND m.group_id = mn.group_id
            WHERE m.group_id = ?
            ORDER BY mn.member_no ASC";
    $stmt_members = $conn->prepare($sql);
    if (!$stmt_members) {
        error_log("Members query prepare failed: " . $conn->error);
        echo json_encode(['error' => 'Failed to fetch members']);
        exit();
    }
    $stmt_members->bind_param("i", $group_id);
    $stmt_members->execute();
    $result = $stmt_members->get_result();
    $members = $result->fetch_all(MYSQLI_ASSOC);
    $stmt_members->close();

    error_log("Fetched " . count($members) . " members for group_id: $group_id");

    echo json_encode(['members' => $members]);
    $conn->close();
    exit();
}

// Fetch success/error message from query string
$success = isset($_GET['success']) ? urldecode($_GET['success']) : '';
$error = isset($_GET['error']) ? urldecode($_GET['error']) : '';

$conn->close();
error_log("Rendering HTML for mass_entry.php");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mass Entry - Wema Empowerment</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://code.jquery.com/ui/1.12.1/themes/base/jquery-ui.css" rel="stylesheet">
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
        .group-section, .meetings-section {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            max-width: 1000px;
            margin: 0 auto 30px;
        }
        .group-section h2, .meetings-section h2 {
            font-size: 22px;
            color: #333;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .search-bar {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
            flex-wrap: wrap;
            max-width: 1000px;
            margin-left: auto;
            margin-right: auto;
        }
        .search-bar .next-meeting-btn {
            background: #1a2a6c;
        }
        .search-bar .next-meeting-btn:hover {
            background: #4b6cb7;
        }
        .search-input-container {
            position: relative;
            flex: 1;
            min-width: 200px;
        }
        .search-input-container input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
        }
        .search-input-container input:focus {
            outline: none;
            border-color: #1a2a6c;
            box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #333;
            font-size: 14px;
        }
        .form-group select, .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s;
        }
        .form-group select:focus, .form-group input:focus {
            outline: none;
            border-color: #1a2a6c;
            box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
        }
        .update-all-btn, .next-meeting-btn, .edit-meeting-btn, .delete-meeting-btn {
            padding: 8px 15px;
            border: none;
            border-radius: 5px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.3s, transform 0.1s;
            margin: 2px 0;
        }
        .update-all-btn {
            background: #1a2a6c;
            color: white;
        }
        .update-all-btn:hover {
            background: #4b6cb7;
            transform: translateY(-2px);
        }
        .next-meeting-btn {
            background: #1a2a6c;
            color: white;
            width: auto;
            min-width: 120px;
        }
        .next-meeting-btn:hover {
            background: #4b6cb7;
            transform: translateY(-2px);
        }
        .edit-meeting-btn {
            background: #1a2a6c;
            color: white;
        }
        .edit-meeting-btn:hover {
            background: #4b6cb7;
            transform: translateY(-2px);
        }
        .delete-meeting-btn {
            background: #dc3545;
            color: white;
        }
        .delete-meeting-btn:hover {
            background: #c82333;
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
        .group-section table, .meetings-section table {
            width: 100%;
            border-collapse: collapse;
        }
        .group-section table th, .group-section table td, .meetings-section table th, .meetings-section table td {
            padding: 15px;
            border: 1px solid #e0e0e0;
            text-align: left;
            font-size: 14px;
        }
        .group-section table th, .meetings-section table th {
            background: #1a2a6c;
            color: white;
            font-weight: 600;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        .group-section table tr:nth-child(even), .meetings-section table tr:nth-child(even) {
            background: #f8f9fa;
        }
        .group-section table input {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
        }
        .group-section table input:focus {
            outline: none;
            border-color: #1a2a6c;
            box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
        }
        .group-section table .action-buttons button {
            background: #1a2a6c;
            color: white;
            padding: 8px 20px;
            border: none;
            border-radius: 5px;
            font-size: 13px;
            cursor: pointer;
            transition: background 0.3s, transform 0.1s;
        }
        .group-section table .action-buttons button:hover {
            background: #4b6cb7;
            transform: translateY(-2px);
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
        .modal-content .close-btn {
            float: right;
            font-size: 24px;
            cursor: pointer;
            color: #ff4d4d;
        }
        .modal-content .close-btn:hover {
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
            font-size: 14px;
        }
        .modal-content .form-group select, .modal-content .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s;
        }
        .modal-content .form-group input[type="text"] {
            cursor: text;
        }
        .modal-content .form-group select:focus, .modal-content .form-group input:focus {
            outline: none;
            border-color: #1a2a6c;
            box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
        }
        .modal-content .submit-btn {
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
        .modal-content .submit-btn:hover {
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
        .ui-datepicker {
            background: white;
            border: 1px solid #ddd;
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            width: 400px;
            padding: 15px;
            font-size: 18px;
        }
        .ui-datepicker-header {
            background: #1a2a6c;
            color: white;
            border: none;
            border-radius: 8px 8px 0 0;
            padding: 12px;
            font-size: 16px;
        }
        .ui-datepicker-title {
            font-weight: 500;
            font-size: 18px;
        }
        .ui-datepicker-prev, .ui-datepicker-next {
            cursor: pointer;
            padding: 8px;
            color: white;
        }
        .ui-datepicker-prev::before, .ui-datepicker-next::before {
            color: white;
        }
        .ui-datepicker-prev:hover, .ui-datepicker-next:hover {
            background: #4b6cb7;
        }
        .ui-datepicker-calendar th {
            color: #333;
            font-weight: 500;
            font-size: 16px;
            padding: 8px;
        }
        .ui-datepicker-calendar td {
            padding: 8px;
        }
        .ui-datepicker-calendar td a {
            text-decoration: none;
            color: #333;
            display: block;
            padding: 10px;
            border-radius: 4px;
            text-align: center;
            font-size: 16px;
        }
        .ui-datepicker-calendar td a:hover {
            background: #f8f9fa;
        }
        .ui-datepicker-calendar .ui-state-active {
            background: #1a2a6c;
            color: white;
        }
        .ui-datepicker select.ui-datepicker-month, .ui-datepicker select.ui-datepicker-year {
            font-size: 16px;
            padding: 5px;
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
            .group-section table, .meetings-section table {
                font-size: 12px;
            }
            .group-section table th, .group-section table td, .meetings-section table th, .meetings-section table td {
                padding: 10px;
            }
            .group-section table input {
                font-size: 12px;
            }
            .group-section table .action-buttons button {
                min-width: 100px;
                padding: 6px 12px;
                font-size: 12px;
            }
            .search-input-container input {
                max-width: 100%;
            }
            .sidebar ul {
                max-height: calc(100vh - 110px);
            }
            .search-bar {
                flex-direction: column;
                align-items: stretch;
            }
            .next-meeting-btn {
8            width: 100%;
            }
            .ui-datepicker {
                width: 320px;
                font-size: 16px;
            }
            .ui-datepicker-header {
                font-size: 14px;
            }
            .ui-datepicker-title {
                font-size: 16px;
            }
            .ui-datepicker-calendar th {
                font-size: 14px;
                padding: 6px;
            }
            .ui-datepicker-calendar td a {
                font-size: 14px;
                padding: 8px;
            }
            .ui-datepicker select.ui-datepicker-month, .ui-datepicker select.ui-datepicker-year {
                font-size: 14px;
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
            .ui-datepicker {
                width: 280px;
                font-size: 14px;
            }
            .ui-datepicker-header {
                font-size: 12px;
            }
            .ui-datepicker-title {
                font-size: 14px;
            }
            .ui-datepicker-calendar th {
                font-size: 12px;
                padding: 4px;
            }
            .ui-datepicker-calendar td a {
                font-size: 12px;
                padding: 6px;
            }
            .ui-datepicker select.ui-datepicker-month, .ui-datepicker select.ui-datepicker-year {
                font-size: 12px;
                font-weight: bold;
            }
        }
        @media print {
            .sidebar, .header, .search-bar, .group-section, .modal {
                display: none;
            }
            .main-content {
                margin-left: 0;
            }
            .meetings-section {
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
            .meetings-section h2 {
                font-size: 16pt;
                margin-bottom: 10px;
            }
            .meetings-section table {
                width: 100%;
                border-collapse: collapse;
            }
            .meetings-section table th, .meetings-section table td {
                border: 1px solid #000;
                padding: 8px;
                font-size: 12pt;
                min-width: 120px;
            }
            .meetings-section table th {
                background: #f0f0f0;
                color: #000;
            }
            .meetings-section table td:empty::after {
                content: "____________________";
                color: #000;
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
            <li><a href="project.php"><i class="fas fa-project-diagram"></i> Projects</a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h1>Mass Entry</h1>
            <div class="user-info">
                <i class="fas fa-calendar-alt"></i>
                <span></span>
                <i class="fas fa-bell"></i>
                <a href="settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
                <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                <span class="status">online</span>
                <a href="mass_entry.php?logout=true" class="logout">Logout</a>
            </div>
        </div>

        <!-- Content Wrapper -->
        <div class="content-wrapper">
            <!-- Group Search Bar -->
            <div class="search-bar">
                <div class="search-input-container">
                    <input type="text" id="groupSearch" placeholder="Search for a group...">
                </div>
                <button type="button" id="nextMeetingBtn" class="next-meeting-btn">Next Meeting</button>
            </div>

            <!-- Group Selection and Members Section -->
            <div class="group-section">
                <h2>Update Member Details</h2>
                <?php if ($error): ?>
                    <div class="message error"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="message success"><?php echo htmlspecialchars($success); ?></div>
                <?php endif; ?>
                <?php if (count($groups) > 0): ?>
                    <div class="form-group">
                        <label for="group_id">Select Group</label>
                        <select name="group_id" id="group_id" required>
                            <option value="">-- Select Group --</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?php echo $group['id']; ?>" data-group-name="<?php echo htmlspecialchars(strtolower($group['group_name'])); ?>">
                                    <?php echo htmlspecialchars($group['group_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="entry_date">Entry Date</label>
                        <input type="text" name="entry_date" id="entry_date" readonly required placeholder="Select a date">
                    </div>
                    <div id="members-section" style="display: none;">
                        <div class="search-bar">
                            <div class="search-input-container">
                                <input type="text" id="memberSearch" placeholder="Search for a member...">
                            </div>
                            <button type="button" id="updateAllBtn" class="update-all-btn">Update All</button>
                        </div>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Member ID/No</th>
                                        <th>Name</th>
                                        <th>Savings Paid</th>
                                        <th>Booster Paid</th>
                                        <th>Short-Term Loan Payment</th>
                                        <th>Long-Term Loan Payment</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="members-table-body"></tbody>
                            </table>
                        </div>
                    </div>
                <?php else: ?>
                    <p>No groups found.</p>
                <?php endif; ?>
            </div>

            <!-- Next Meetings Section -->
            <div class="meetings-section">
                <h2>All Details of Next Meeting</h2>
                <?php if (count($meetings) > 0): ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Group Name</th>
                                    <th>Venue</th>
                                    <th>Time</th>
                                    <th>Officer</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($meetings as $meeting): ?>
                                    <tr>
                                        <td><?php 
                                            $date = new DateTime($meeting['meeting_date']);
                                            echo htmlspecialchars($date->format('l Y-m-d')); 
                                        ?></td>
                                        <td><?php echo htmlspecialchars($meeting['group_name']); ?></td>
                                        <td><?php echo htmlspecialchars($meeting['venue'] ?? '____________________'); ?></td>
                                        <td><?php echo htmlspecialchars($meeting['time'] ?? '____________________'); ?></td>
                                        <td><?php echo htmlspecialchars($meeting['officer_name'] ?? 'N/A'); ?></td>
                                        <td>
                                            <?php
                                            $user_id_value = $meeting['user_id'] ?? '0';
                                            $meeting_id = htmlspecialchars($meeting['id']);
                                            $group_id = htmlspecialchars($meeting['group_id'] ?? '0');
                                            $meeting_date = htmlspecialchars($meeting['meeting_date']);
                                            $venue = htmlspecialchars($meeting['venue'] ?? '');
                                            $time = htmlspecialchars($meeting['time'] ?? '');
                                            ?>
                                            <button class="edit-meeting-btn" 
                                                    data-meeting-id="<?php echo $meeting_id; ?>"
                                                    data-group-id="<?php echo $group_id; ?>"
                                                    data-user-id="<?php echo $user_id_value; ?>"
                                                    data-meeting-date="<?php echo $meeting_date; ?>"
                                                    data-venue="<?php echo $venue; ?>"
                                                    data-time="<?php echo $time; ?>">
                                                Edit
                                            </button>
                                            <button class="delete-meeting-btn" 
                                                    data-meeting-id="<?php echo $meeting_id; ?>">
                                                Delete
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p>No meetings scheduled.</p>
                <?php endif; ?>
            </div>

            <!-- Next Meeting Modal -->
            <div id="nextMeetingModal" class="modal">
                <div class="modal-content">
                    <span class="close-btn">×</span>
                    <h2>Schedule Next Meeting</h2>
                    <form id="nextMeetingForm">
                        <div class="form-group">
                            <label for="meeting_group_id">Select Group</label>
                            <select name="group_id" id="meeting_group_id" required>
                                <option value="">-- Select Group --</option>
                                <?php foreach ($groups as $group): ?>
                                    <option value="<?php echo htmlspecialchars($group['id']); ?>" data-group-name="<?php echo htmlspecialchars(strtolower($group['group_name'])); ?>">
                                        <?php echo htmlspecialchars($group['group_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="meeting_user_id">Select Officer</label>
                            <select name="user_id" id="meeting_user_id" required>
                                <option value="">-- Select Officer --</option>
                                <?php foreach ($users as $user): ?>
                                    <option value="<?php echo htmlspecialchars($user['id']); ?>" data-user-name="<?php echo htmlspecialchars(strtolower($user['full_name'])); ?>">
                                        <?php echo htmlspecialchars($user['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="meeting_date">Meeting Date</label>
                            <input type="text" name="meeting_date" id="meeting_date" readonly required placeholder="Select a date">
                        </div>
                        <div class="form-group">
                            <label for="venue">Venue</label>
                            <input type="text" name="venue" id="venue" placeholder="Enter venue">
                        </div>
                        <div class="form-group">
                            <label for="time">Time</label>
                            <input type="text" name="time" id="time" placeholder="e.g., 9:00 AM or 14:30">
                        </div>
                        <input type="hidden" name="schedule_meeting" value="1">
                        <button type="submit" class="submit-btn">Schedule Meeting</button>
                    </form>
                </div>
            </div>

            <!-- Edit Meeting Modal -->
            <div id="editMeetingModal" class="modal">
                <div class="modal-content">
                    <span class="close-btn">×</span>
                    <h2>Edit Meeting</h2>
                    <form id="editMeetingForm">
                        <div class="form-group">
                            <label for="edit_meeting_group_id">Select Group</label>
                            <select name="group_id" id="edit_meeting_group_id" required>
                                <option value="">-- Select Group --</option>
                                <?php foreach ($groups as $group): ?>
                                    <option value="<?php echo htmlspecialchars($group['id']); ?>" data-group-name="<?php echo htmlspecialchars(strtolower($group['group_name'])); ?>">
                                        <?php echo htmlspecialchars($group['group_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="edit_meeting_user_id">Select Officer</label>
                            <select name="user_id" id="edit_meeting_user_id" required>
                                <option value="">-- Select Officer --</option>
                                <?php foreach ($users as $user): ?>
                                    <option value="<?php echo htmlspecialchars($user['id']); ?>" data-user-name="<?php echo htmlspecialchars(strtolower($user['full_name'])); ?>">
                                        <?php echo htmlspecialchars($user['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="edit_meeting_date">Meeting Date</label>
                            <input type="text" name="meeting_date" id="edit_meeting_date" readonly required placeholder="Select a date">
                        </div>
                        <div class="form-group">
                            <label for="edit_venue">Venue</label>
                            <input type="text" name="venue" id="edit_venue" placeholder="Enter venue">
                        </div>
                        <div class="form-group">
                            <label for="edit_time">Time</label>
                            <input type="text" name="time" id="edit_time" placeholder="e.g., 9:00 AM or 14:30">
                        </div>
                        <input type="hidden" name="schedule_meeting" value="1">
                        <input type="hidden" name="meeting_id" id="edit_meeting_id">
                        <button type="submit" class="submit-btn">Update Meeting</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://code.jquery.com/ui/1.12.1/jquery-ui.min.js"></script>
    <script>
        // Initialize jQuery UI Datepicker for all date inputs
        const meetingDateInput = document.getElementById('meeting_date');
        const editMeetingDateInput = document.getElementById('edit_meeting_date');
        const entryDateInput = document.getElementById('entry_date');
        [meetingDateInput, editMeetingDateInput, entryDateInput].forEach(input => {
            $(input).datepicker({
                dateFormat: 'yy-mm-dd',
                showAnim: 'fadeIn'
            });
        });

        // Update calendar and time
        const calendarSpan = document.querySelector('.user-info span');
        const updateDateTime = () => {
            const now = new Date();
            const options = { 
                weekday: 'long', 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric',
                hour: 'numeric',
                minute: 'numeric',
                second: 'numeric',
                timeZone: 'Africa/Nairobi'
            };
            calendarSpan.textContent = now.toLocaleString('en-US', options);
        };
        updateDateTime();
        setInterval(updateDateTime, 1000);

        // Group Search Functionality
        const groupSearchBar = document.getElementById("groupSearch");
        groupSearchBar.addEventListener("input", function() {
            const searchValue = this.value.toLowerCase().trim();
            const groupSelect = document.getElementById("group_id");
            const groupOptions = groupSelect.querySelectorAll("option:not([value=''])");
            groupOptions.forEach(option => {
                const groupName = option.getAttribute("data-group-name");
                option.hidden = groupName && !groupName.includes(searchValue);
            });
            groupSelect.value = "";
            groupSelect.dispatchEvent(new Event("change"));
        });

        // Fetch group members on group selection change
        const groupSelect = document.getElementById("group_id");
        const membersSection = document.getElementById("members-section");
        const membersTableBody = document.getElementById("members-table-body");
        const entryDate = document.getElementById("entry_date");

        groupSelect.addEventListener("change", function() {
            const groupId = this.value;
            console.log("Group selected: ", groupId);
            if (groupId) {
                if (!entryDate.value) {
                    const messageDiv = document.createElement('div');
                    messageDiv.className = 'message error';
                    messageDiv.textContent = "Please select an entry date before selecting a group.";
                    document.querySelector('.group-section').prepend(messageDiv);
                    setTimeout(() => messageDiv.remove(), 5000);
                    groupSelect.value = "";
                    membersSection.style.display = 'none';
                    membersTableBody.innerHTML = '';
                    return;
                }
                fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `fetch_members=1&group_id=${groupId}`
                })
                .then(response => {
                    console.log("Fetch response status: ", response.status);
                    if (!response.ok) {
                        throw new Error(`HTTP error! Status: ${response.status}`);
                    }
                    return response.json();
                })
                .then(data => {
                    console.log("Fetch response data: ", data);
                    membersTableBody.innerHTML = '';
                    if (data.error) {
                        membersSection.style.display = 'block';
                        membersTableBody.innerHTML = `<tr><td colspan="7">${data.error}</td></tr>`;
                        const messageDiv = document.createElement('div');
                        messageDiv.className = 'message error';
                        messageDiv.textContent = data.error;
                        document.querySelector('.group-section').prepend(messageDiv);
                        setTimeout(() => messageDiv.remove(), 5000);
                    } else if (data.members && data.members.length > 0) {
                        data.members.forEach(member => {
                            const row = document.createElement('tr');
                            row.setAttribute('data-member-name', member.name.toLowerCase());
                            row.setAttribute('data-member-no', (member.member_no || '').toString().toLowerCase());
                            row.innerHTML = `
                                <td>${member.member_no || 'N/A'}</td>
                                <td>${member.name}</td>
                                <td><input type="number" step="0.01" min="0" name="savings_paid" form="update-${member.id}"></td>
                                <td><input type="number" step="0.01" min="0" name="booster_paid" form="update-${member.id}"></td>
                                <td><input type="number" step="0.01" min="0" name="short_term_loan" form="update-${member.id}" ${member.has_short_term_loan == 0 ? 'title="No active short-term loan" disabled' : ''}></td>
                                <td><input type="number" step="0.01" min="0" name="long_term_loan" form="update-${member.id}" ${member.has_long_term_loan == 0 ? 'title="No active long-term loan" disabled' : ''}></td>
                                <td class="action-buttons">
                                    <form id="update-${member.id}" class="update-form" data-member-id="${member.id}">
                                        <input type="hidden" name="update_member" value="1">
                                        <input type="hidden" name="member_id" value="${member.id}">
                                        <input type="hidden" name="group_id" value="${groupId}">
                                        <input type="hidden" name="entry_date" class="entry-date" value="${entryDate.value}">
                                        <button type="submit" class="update-btn">Update</button>
                                    </form>
                                </td>
                            `;
                            membersTableBody.appendChild(row);
                        });
                        membersSection.style.display = 'block';

                        // Attach form submit handlers
                        document.querySelectorAll('.update-form').forEach(form => {
                            form.addEventListener('submit', function(e) {
                                e.preventDefault();
                                const formData = new FormData(this);
                                const boosterPaid = formData.get("booster_paid") || "";
                                if (boosterPaid && parseFloat(boosterPaid) < 0) {
                                    const messageDiv = document.createElement('div');
                                    messageDiv.className = 'message error';
                                    messageDiv.textContent = `Booster amount for member ID ${formData.get('member_id')} cannot be negative.`;
                                    document.querySelector('.group-section').prepend(messageDiv);
                                    setTimeout(() => messageDiv.remove(), 5000);
                                    return;
                                }
                                console.log("Submitting form for member: ", formData.get('member_id'));
                                fetch('', {
                                    method: 'POST',
                                    body: formData
                                })
                                .then(response => response.json())
                                .then(data => {
                                    console.log("Form submission response: ", data);
                                    const messageDiv = document.createElement('div');
                                    messageDiv.className = data.success ? 'message success' : 'message error';
                                    messageDiv.textContent = data.message;
                                    document.querySelector('.group-section').prepend(messageDiv);
                                    setTimeout(() => messageDiv.remove(), 5000);
                                    if (data.success) {
                                        groupSelect.dispatchEvent(new Event('change'));
                                    }
                                })
                                .catch(error => {
                                    console.error('Form submission error:', error);
                                    const messageDiv = document.createElement('div');
                                    messageDiv.className = 'message error';
                                    messageDiv.textContent = 'Failed to update: ' + error.message;
                                    document.querySelector('.group-section').prepend(messageDiv);
                                    setTimeout(() => messageDiv.remove(), 5000);
                                });
                            });
                        });
                    } else {
                        membersSection.style.display = 'block';
                        membersTableBody.innerHTML = '<tr><td colspan="7">No members found for this group.</td></tr>';
                    }
                })
                .catch(error => {
                    console.error('Error fetching members:', error);
                    membersSection.style.display = 'block';
                    membersTableBody.innerHTML = '<tr><td colspan="7">Failed to load members. Please try again.</td></tr>';
                    const messageDiv = document.createElement('div');
                    messageDiv.className = 'message error';
                    messageDiv.textContent = 'Failed to load group members: ' + error.message;
                    document.querySelector('.group-section').prepend(messageDiv);
                    setTimeout(() => messageDiv.remove(), 5000);
                });
            } else {
                membersSection.style.display = 'none';
                membersTableBody.innerHTML = '';
            }
        });

        // Update entry_date in all forms when changed
        entryDate.addEventListener("change", function() {
            const forms = document.querySelectorAll(".update-form");
            forms.forEach(form => {
                const dateInput = form.querySelector(".entry-date");
                if (dateInput) {
                    dateInput.value = this.value;
                }
            });
        });

        // Member Search Bar Functionality
        const memberSearchBar = document.getElementById("memberSearch");
        memberSearchBar.addEventListener("input", function() {
            const searchValue = this.value.toLowerCase();
            const memberRows = document.querySelectorAll("#members-table-body tr");

            memberRows.forEach(row => {
                const memberName = row.getAttribute("data-member-name");
                const memberNo = row.getAttribute("data-member-no");
                if ((memberName && memberName.includes(searchValue)) || (memberNo && memberNo.includes(searchValue))) {
                    row.style.display = "";
                } else {
                    row.style.display = "none";
                }
            });
        });

        // Update All Button Functionality
        const updateAllBtn = document.getElementById("updateAllBtn");
        updateAllBtn.addEventListener("click", function() {
            if (!entryDate.value) {
                const messageDiv = document.createElement('div');
                messageDiv.className = 'message error';
                messageDiv.textContent = "Please select an entry date before updating members.";
                document.querySelector('.group-section').prepend(messageDiv);
                setTimeout(() => messageDiv.remove(), 5000);
                return;
            }
            const forms = document.querySelectorAll(".update-form");
            let updates = 0;
            const promises = [];

            forms.forEach(form => {
                const formData = new FormData(form);
                const savingsPaid = formData.get("savings_paid") || "";
                const boosterPaid = formData.get("booster_paid") || "";
                const shortTermLoan = formData.get("short_term_loan") || "";
                const longTermLoan = formData.get("long_term_loan") || "";

                if (boosterPaid && parseFloat(boosterPaid) < 0) {
                    const messageDiv = document.createElement('div');
                    messageDiv.className = 'message error';
                    messageDiv.textContent = `Booster amount for member ID ${formData.get('member_id')} cannot be negative.`;
                    document.querySelector('.group-section').prepend(messageDiv);
                    setTimeout(() => messageDiv.remove(), 5000);
                    return;
                }

                if (savingsPaid || boosterPaid || shortTermLoan || longTermLoan) {
                    updates++;
                    promises.push(
                        fetch('', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => ({
                            memberId: formData.get('member_id'),
                            success: data.success,
                            message: data.message
                        }))
                        .catch(error => ({
                            memberId: formData.get('member_id'),
                            success: false,
                            message: `Failed to update: ${error.message}`
                        }))
                    );
                }
            });

            if (updates === 0) {
                const messageDiv = document.createElement('div');
                messageDiv.className = 'message error';
                messageDiv.textContent = "No updates to submit. Please enter values for at least one member.";
                document.querySelector('.group-section').prepend(messageDiv);
                setTimeout(() => messageDiv.remove(), 5000);
                return;
            }

            Promise.all(promises).then(results => {
                let successCount = 0;
                let errorMessages = [];

                results.forEach(result => {
                    if (result.success) {
                        successCount++;
                    } else {
                        errorMessages.push(`Member ID ${result.memberId}: ${result.message}`);
                    }
                });

                let message = `${successCount} member(s) updated successfully.`;
                if (errorMessages.length > 0) {
                    message += `\nErrors occurred:\n${errorMessages.join("\n")}`;
                }

                const messageDiv = document.createElement('div');
                messageDiv.className = successCount > 0 ? 'message success' : 'message error';
                messageDiv.textContent = message;
                document.querySelector('.group-section').prepend(messageDiv);
                setTimeout(() => messageDiv.remove(), 5000);
                if (successCount > 0) {
                    groupSelect.dispatchEvent(new Event("change"));
                }
            }).catch(error => {
                console.error('Update All error:', error);
                const messageDiv = document.createElement('div');
                messageDiv.className = 'message error';
                messageDiv.textContent = 'Failed to process updates. Please try again.';
                document.querySelector('.group-section').prepend(messageDiv);
                setTimeout(() => messageDiv.remove(), 5000);
            });
        });

        // Modal Functionality
        const nextMeetingBtn = document.getElementById('nextMeetingBtn');
        const nextMeetingModal = document.getElementById('nextMeetingModal');
        const editMeetingModal = document.getElementById('editMeetingModal');
        const closeBtns = document.querySelectorAll('.close-btn');
        const nextMeetingForm = document.getElementById('nextMeetingForm');
        const editMeetingForm = document.getElementById('editMeetingForm');
        const meetingGroupSelect = document.getElementById('meeting_group_id');
        const meetingUserSelect = document.getElementById('meeting_user_id');
        const editMeetingGroupSelect = document.getElementById('edit_meeting_group_id');
        const editMeetingUserSelect = document.getElementById('edit_meeting_user_id');

        // Open Next Meeting Modal
        nextMeetingBtn.addEventListener('click', () => {
            nextMeetingModal.style.display = 'flex';
        });

        // Close Modals
        closeBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                nextMeetingModal.style.display = 'none';
                editMeetingModal.style.display = 'none';
                nextMeetingForm.reset();
                editMeetingForm.reset();
            });
        });

        // Close Modals when clicking outside
        window.addEventListener('click', (e) => {
            if (e.target === nextMeetingModal) {
                nextMeetingModal.style.display = 'none';
                nextMeetingForm.reset();
            }
            if (e.target === editMeetingModal) {
                editMeetingModal.style.display = 'none';
                editMeetingForm.reset();
            }
        });

        // Group Search in Modals
        [meetingGroupSelect, editMeetingGroupSelect].forEach(select => {
            select.addEventListener('input', function() {
                const searchValue = this.value.toLowerCase();
                const groupOptions = this.querySelectorAll('option:not([value=""])');
                groupOptions.forEach(option => {
                    const groupName = option.getAttribute('data-group-name');
                    option.hidden = groupName && !groupName.includes(searchValue);
                });
            });
        });

        // User Search in Modals
        [meetingUserSelect, editMeetingUserSelect].forEach(select => {
            select.addEventListener('input', function() {
                const searchValue = this.value.toLowerCase();
                const userOptions = this.querySelectorAll('option:not([value=""])');
                userOptions.forEach(option => {
                    const userName = option.getAttribute('data-user-name');
                    option.hidden = userName && !userName.includes(searchValue);
                });
            });
        });

        // Handle Next Meeting Form Submission with Time Validation
        nextMeetingForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const timeInput = document.getElementById('time').value;
            if (timeInput) {
                const timeRegex = /^(?:\d{1,2}:\d{2}\s?(?:AM|PM)|\d{1,2}:\d{2})$/i;
                if (!timeRegex.test(timeInput)) {
                    const messageDiv = document.createElement('div');
                    messageDiv.className = 'message error';
                    messageDiv.textContent = 'Please enter a valid time (e.g., 9:00 AM or 14:30) or leave blank.';
                    document.querySelector('.modal-content').prepend(messageDiv);
                    setTimeout(() => messageDiv.remove(), 5000);
                    return;
                }
            }
            if (!document.getElementById('meeting_date').value) {
                const messageDiv = document.createElement('div');
                messageDiv.className = 'message error';
                messageDiv.textContent = 'Please select a meeting date.';
                document.querySelector('.modal-content').prepend(messageDiv);
                setTimeout(() => messageDiv.remove(), 5000);
                return;
            }
            const formData = new FormData(nextMeetingForm);
            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                const messageDiv = document.createElement('div');
                messageDiv.className = data.success ? 'message success' : 'message error';
                messageDiv.textContent = data.message;
                document.querySelector('.modal-content').prepend(messageDiv);
                setTimeout(() => messageDiv.remove(), 5000);
                if (data.success) {
                    nextMeetingModal.style.display = 'none';
                    nextMeetingForm.reset();
                    window.location.reload();
                }
            })
            .catch(error => {
                console.error('Error scheduling meeting:', error);
                const messageDiv = document.createElement('div');
                messageDiv.className = 'message error';
                messageDiv.textContent = 'Failed to schedule meeting.';
                document.querySelector('.modal-content').prepend(messageDiv);
                setTimeout(() => messageDiv.remove(), 5000);
            });
        });

        // Handle Edit Meeting Form Submission with Time Validation
        editMeetingForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const timeInput = document.getElementById('edit_time').value;
            if (timeInput) {
                const timeRegex = /^(?:\d{1,2}:\d{2}\s?(?:AM|PM)|\d{1,2}:\d{2})$/i;
                if (!timeRegex.test(timeInput)) {
                    const messageDiv = document.createElement('div');
                    messageDiv.className = 'message error';
                    messageDiv.textContent = 'Please enter a valid time (e.g., 9:00 AM or 14:30) or leave blank.';
                    document.querySelector('.modal-content').prepend(messageDiv);
                    setTimeout(() => messageDiv.remove(), 5000);
                    return;
                }
            }
            if (!document.getElementById('edit_meeting_date').value) {
                const messageDiv = document.createElement('div');
                messageDiv.className = 'message error';
                messageDiv.textContent = 'Please select a meeting date.';
                document.querySelector('.modal-content').prepend(messageDiv);
                setTimeout(() => messageDiv.remove(), 5000);
                return;
            }
            const formData = new FormData(editMeetingForm);
            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                const messageDiv = document.createElement('div');
                messageDiv.className = data.success ? 'message success' : 'message error';
                messageDiv.textContent = data.message;
                document.querySelector('.modal-content').prepend(messageDiv);
                setTimeout(() => messageDiv.remove(), 5000);
                if (data.success) {
                    editMeetingModal.style.display = 'none';
                    editMeetingForm.reset();
                    window.location.reload();
                }
            })
            .catch(error => {
                console.error('Error updating meeting:', error);
                const messageDiv = document.createElement('div');
                messageDiv.className = 'message error';
                messageDiv.textContent = 'Failed to update meeting.';
                document.querySelector('.modal-content').prepend(messageDiv);
                setTimeout(() => messageDiv.remove(), 5000);
            });
        });

        // Handle Edit Meeting Button Click
        document.querySelectorAll('.edit-meeting-btn').forEach(button => {
            button.addEventListener('click', function() {
                const meetingId = this.getAttribute('data-meeting-id');
                const groupId = this.getAttribute('data-group-id');
                const userId = this.getAttribute('data-user-id');
                const meetingDate = this.getAttribute('data-meeting-date');
                const venue = this.getAttribute('data-venue');
                const time = this.getAttribute('data-time');

                // Populate the edit meeting form
                document.getElementById('edit_meeting_id').value = meetingId;
                document.getElementById('edit_meeting_group_id').value = groupId;
                document.getElementById('edit_meeting_user_id').value = userId;
                document.getElementById('edit_meeting_date').value = meetingDate;
                document.getElementById('edit_venue').value = venue;
                document.getElementById('edit_time').value = time;

                editMeetingModal.style.display = 'flex';
            });
        });

        // Handle Delete Meeting Button Click
        document.querySelectorAll('.delete-meeting-btn').forEach(button => {
            button.addEventListener('click', function() {
                const meetingId = this.getAttribute('data-meeting-id');
                if (confirm('Are you sure you want to delete this meeting?')) {
                    fetch('', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `delete_meeting=1&meeting_id=${meetingId}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        const messageDiv = document.createElement('div');
                        messageDiv.className = data.success ? 'message success' : 'message error';
                        messageDiv.textContent = data.message;
                        document.querySelector('.meetings-section').prepend(messageDiv);
                        setTimeout(() => messageDiv.remove(), 5000);
                        if (data.success) {
                            window.location.reload();
                        }
                    })
                    .catch(error => {
                        console.error('Error deleting meeting:', error);
                        const messageDiv = document.createElement('div');
                        messageDiv.className = 'message error';
                        messageDiv.textContent = 'Failed to delete meeting.';
                        document.querySelector('.meetings-section').prepend(messageDiv);
                        setTimeout(() => messageDiv.remove(), 5000);
                    });
                }
            });
        });
    </script>
</body>
</html>