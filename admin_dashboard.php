<?php
session_start();

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

// Include the helper function for logging activities
include 'utils.php';

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    error_log("Connection failed: " . $conn->connect_error);
    die("Database connection failed. Please try again later.");
}

// Fetch user details
$user_id = $_SESSION['user_id'];
$sql = "SELECT profile_picture, full_name FROM users WHERE id = ?";
$stmt_profile = $conn->prepare($sql);
if ($stmt_profile) {
    $stmt_profile->bind_param("i", $user_id);
    $stmt_profile->execute();
    $result = $stmt_profile->get_result();
    $user = $result->fetch_assoc();
    $stmt_profile->close();
    $profile_picture = $user['profile_picture'] ? $user['profile_picture'] : 'https://via.placeholder.com/30';
    $_SESSION['full_name'] = $user['full_name'];
} else {
    error_log("Failed to prepare statement for user details: " . $conn->error);
    $profile_picture = 'https://via.placeholder.com/30';
    $_SESSION['full_name'] = 'Unknown Admin';
}

// Handle logout
if (isset($_GET['logout']) && $_GET['logout'] == 'true') {
    logActivity($conn, $user_id, 'logout', "Admin logged out");
    session_destroy();
    header("Location: index.php");
    exit();
}

// Get current year and selected month (default to current month)
$current_year = date('Y');
$selected_month = isset($_GET['month']) ? (int)$_GET['month'] : date('m');
$selected_month = ($selected_month < 1 || $selected_month > 12) ? date('m') : $selected_month;
$month_name = date('F', mktime(0, 0, 0, $selected_month, 1));

// Get current UTC time for header display
$current_utc_time = new DateTime('now', new DateTimeZone('UTC'));
$current_utc_display = $current_utc_time->format('d M Y h:i A');

// Update current_balance, total_due, and status in long_term_loan
$sql = "UPDATE long_term_loan l
        SET 
            total_due = loan_amount * (1 + (interest_rate / 100) * (
                CAST(REGEXP_REPLACE(payment_time, '[^0-9]', '') AS DECIMAL)
            )),
            current_balance = GREATEST(
                loan_amount * (1 + (interest_rate / 100) * (
                    CAST(REGEXP_REPLACE(payment_time, '[^0-9]', '') AS DECIMAL)
                )) - (
                    SELECT COALESCE(SUM(payment_amount), 0)
                    FROM long_term_loan_payments p
                    WHERE p.loan_id = l.id
                ), 0
            ),
            status = CASE
                WHEN GREATEST(
                    loan_amount * (1 + (interest_rate / 100) * (
                        CAST(REGEXP_REPLACE(payment_time, '[^0-9]', '') AS DECIMAL)
                    )) - (
                        SELECT COALESCE(SUM(payment_amount), 0)
                        FROM long_term_loan_payments p
                        WHERE p.loan_id = l.id
                    ), 0
                ) = 0 THEN 'paid'
                ELSE 'active'
            END
        WHERE status = 'active'";
if (!$conn->query($sql)) {
    error_log("Error updating long_term_loan total_due, current_balance, and status: " . $conn->error);
}

// Fetch summary statistics
// Total groups
$sql = "SELECT COUNT(*) as total_groups FROM groups";
$result = $conn->query($sql);
if ($result) {
    $row = $result->fetch_assoc();
    $total_groups = $row['total_groups'] ?? 0;
} else {
    error_log("Error fetching total groups: " . $conn->error);
    $total_groups = 0;
}

// New groups this month
$sql = "SELECT COUNT(*) as new_groups_month 
        FROM groups 
        WHERE YEAR(created_at) = ? AND MONTH(created_at) = ?";
$stmt_new_groups_month = $conn->prepare($sql);
if ($stmt_new_groups_month) {
    $stmt_new_groups_month->bind_param("ii", $current_year, $selected_month);
    $stmt_new_groups_month->execute();
    $result = $stmt_new_groups_month->get_result();
    $row = $result->fetch_assoc();
    $new_groups_month = $row['new_groups_month'] ?? 0;
    $stmt_new_groups_month->close();
} else {
    error_log("Error preparing statement for new groups this month: " . $conn->error);
    $new_groups_month = 0;
}

// New groups this year
$sql = "SELECT COUNT(*) as new_groups_year 
        FROM groups 
        WHERE YEAR(created_at) = ?";
$stmt_new_groups_year = $conn->prepare($sql);
if ($stmt_new_groups_year) {
    $stmt_new_groups_year->bind_param("i", $current_year);
    $stmt_new_groups_year->execute();
    $result = $stmt_new_groups_year->get_result();
    $row = $result->fetch_assoc();
    $new_groups_year = $row['new_groups_year'] ?? 0;
    $stmt_new_groups_year->close();
} else {
    error_log("Error preparing statement for new groups this year: " . $conn->error);
    $new_groups_year = 0;
}

// Total members this month
$sql = "SELECT COUNT(*) as new_members_month 
        FROM members 
        WHERE YEAR(created_at) = ? AND MONTH(created_at) = ?";
$stmt_new_members_month = $conn->prepare($sql);
if ($stmt_new_members_month) {
    $stmt_new_members_month->bind_param("ii", $current_year, $selected_month);
    $stmt_new_members_month->execute();
    $result = $stmt_new_members_month->get_result();
    $row = $result->fetch_assoc();
    $new_members_month = $row['new_members_month'] ?? 0;
    $stmt_new_members_month->close();
} else {
    error_log("Error preparing statement for new members this month: " . $conn->error);
    $new_members_month = 0;
}

// Total members this year
$sql = "SELECT COUNT(*) as new_members_year 
        FROM members 
        WHERE YEAR(created_at) = ?";
$stmt_new_members_year = $conn->prepare($sql);
if ($stmt_new_members_year) {
    $stmt_new_members_year->bind_param("i", $current_year);
    $stmt_new_members_year->execute();
    $result = $stmt_new_members_year->get_result();
    $row = $result->fetch_assoc();
    $new_members_year = $row['new_members_year'] ?? 0;
    $stmt_new_members_year->close();
} else {
    error_log("Error preparing statement for new members this year: " . $conn->error);
    $new_members_year = 0;
}

// Total short-term loans (count)
$sql = "SELECT COUNT(*) as total_short_term_loans FROM short_term_loan WHERE current_balance > 0";
$result = $conn->query($sql);
if ($result) {
    $row = $result->fetch_assoc();
    $total_short_term_loans = $row['total_short_term_loans'] ?? 0;
} else {
    error_log("Error fetching total short-term loans: " . $conn->error);
    $total_short_term_loans = 0;
}

// Total short-term loans taken and paid
$sql = "SELECT 
            COALESCE(SUM(loan_amount), 0) as total_short_term_taken,
            COALESCE(SUM(loan_amount - current_balance), 0) as total_short_term_paid
        FROM short_term_loan";
$result = $conn->query($sql);
if ($result) {
    $short_term_totals = $result->fetch_assoc();
    $total_short_term_taken = $short_term_totals['total_short_term_taken'] ?? 0;
    $total_short_term_paid = $short_term_totals['total_short_term_paid'] ?? 0;
} else {
    error_log("Error fetching short-term loans totals: " . $conn->error);
    $total_short_term_taken = 0;
    $total_short_term_paid = 0;
}

// Total long-term loans (count)
$sql = "SELECT COUNT(*) as total_long_term_loans FROM long_term_loan WHERE current_balance > 0";
$result = $conn->query($sql);
if ($result) {
    $row = $result->fetch_assoc();
    $total_long_term_loans = $row['total_long_term_loans'] ?? 0;
} else {
    error_log("Error fetching total long-term loans: " . $conn->error);
    $total_long_term_loans = 0;
}

// Total long-term loans taken and paid
$sql = "SELECT 
            COALESCE(SUM(loan_amount), 0) as total_long_term_taken,
            COALESCE(SUM(total_due - current_balance), 0) as total_long_term_paid
        FROM long_term_loan";
$result = $conn->query($sql);
if ($result) {
    $long_term_totals = $result->fetch_assoc();
    $total_long_term_taken = $long_term_totals['total_long_term_taken'] ?? 0;
    $total_long_term_paid = $long_term_totals['total_long_term_paid'] ?? 0;
} else {
    error_log("Error fetching long-term loans totals: " . $conn->error);
    $total_long_term_taken = 0;
    $total_long_term_paid = 0;
}

// Fetch all users (excluding the admin)
$sql = "SELECT id, full_name, email FROM users WHERE role != 'admin'";
$stmt_users = $conn->prepare($sql);
if ($stmt_users) {
    $stmt_users->execute();
    $users_result = $stmt_users->get_result();
    $users = $users_result->fetch_all(MYSQLI_ASSOC);
    $stmt_users->close();
} else {
    error_log("Error preparing statement for users: " . $conn->error);
    $users = [];
}

// Fetch data for each user
$user_data = [];
foreach ($users as $user) {
    $current_user_id = $user['id'];

    // Fetch groups created by the user, filtered by selected month
    $sql = "SELECT id, group_name, created_at 
            FROM groups 
            WHERE created_by = ? AND YEAR(created_at) = ? AND MONTH(created_at) = ?";
    $stmt_groups = $conn->prepare($sql);
    if ($stmt_groups) {
        $stmt_groups->bind_param("iii", $current_user_id, $current_year, $selected_month);
        $stmt_groups->execute();
        $groups_result = $stmt_groups->get_result();
        $groups = $groups_result->fetch_all(MYSQLI_ASSOC);
        $stmt_groups->close();
    } else {
        error_log("Error preparing statement for groups: " . $conn->error);
        $groups = [];
    }

    // Process each group
    $processed_groups = [];
    foreach ($groups as $group) {
        // Keep created_at in UTC
        $created_at = new DateTime($group['created_at'], new DateTimeZone('UTC'));
        $group['created_at_utc'] = $created_at->format('d M Y h:i A');

        // Fetch total members in the group
        $sql = "SELECT COUNT(*) as total_members FROM members WHERE group_id = ?";
        $stmt_members_count = $conn->prepare($sql);
        if ($stmt_members_count) {
            $stmt_members_count->bind_param("i", $group['id']);
            $stmt_members_count->execute();
            $result = $stmt_members_count->get_result();
            $row = $result->fetch_assoc();
            $total_members = $row['total_members'] ?? 0;
            $stmt_members_count->close();
        } else {
            error_log("Error preparing statement for total members: " . $conn->error);
            $total_members = 0;
        }

        // Fetch total savings for the group
        $sql = "SELECT COALESCE(SUM(savings_paid - withdrawal_fines), 0) as total_group_savings 
                FROM savings_paid sp 
                JOIN members m ON sp.member_id = m.id 
                WHERE m.group_id = ?";
        $stmt_group_savings = $conn->prepare($sql);
        if ($stmt_group_savings) {
            $stmt_group_savings->bind_param("i", $group['id']);
            $stmt_group_savings->execute();
            $result = $stmt_group_savings->get_result();
            $row = $result->fetch_assoc();
            $total_group_savings = $row['total_group_savings'] ?? 0.0;
            $stmt_group_savings->close();
        } else {
            error_log("Error preparing statement for group savings: " . $conn->error);
            $total_group_savings = 0.0;
        }

        // Fetch members in the group
        $sql = "SELECT id, name, id_no, contact, next_of_kin, reg_fee, book_fee 
                FROM members WHERE group_id = ?";
        $stmt_members = $conn->prepare($sql);
        if ($stmt_members) {
            $stmt_members->bind_param("i", $group['id']);
            $stmt_members->execute();
            $members_result = $stmt_members->get_result();
            $members = $members_result->fetch_all(MYSQLI_ASSOC);
            $stmt_members->close();
        } else {
            error_log("Error preparing statement for members: " . $conn->error);
            $members = [];
        }

        // Fetch savings, loans, and payment history for each member
        $group_members = [];
        foreach ($members as $member) {
            // Validate member data
            if (!isset($member['id']) || !isset($member['name'])) {
                error_log("Skipping member with missing ID or name in group ID {$group['id']}");
                continue;
            }

            // Ensure all expected keys exist with default values
            $member_data = [
                'id' => $member['id'] ?? 0,
                'name' => $member['name'] ?? 'Unknown',
                'id_no' => $member['id_no'] ?? '-',
                'contact' => $member['contact'] ?? '-',
                'next_of_kin' => $member['next_of_kin'] ?? '-',
                'reg_fee' => $member['reg_fee'] ?? 0.0,
                'book_fee' => $member['book_fee'] ?? 0.0,
            ];

            // Total savings
            $sql = "SELECT COALESCE(SUM(savings_paid), 0) as total_savings, 
                           COALESCE(SUM(withdrawal_fines), 0) as total_withdrawal_fines, 
                           COALESCE(SUM(savings_paid - withdrawal_fines), 0) as savings_balance 
                    FROM savings_paid WHERE member_id = ?";
            $stmt_savings = $conn->prepare($sql);
            if ($stmt_savings) {
                $stmt_savings->bind_param("i", $member_data['id']);
                $stmt_savings->execute();
                $result = $stmt_savings->get_result();
                $savings = $result->fetch_assoc();
                $member_data['total_savings'] = $savings['total_savings'] ?? 0.0;
                $member_data['total_withdrawal_fines'] = $savings['total_withdrawal_fines'] ?? 0.0;
                $member_data['savings_balance'] = $savings['savings_balance'] ?? 0.0;
                $stmt_savings->close();
            } else {
                error_log("Error preparing statement for savings: " . $conn->error);
                $member_data['total_savings'] = 0.0;
                $member_data['total_withdrawal_fines'] = 0.0;
                $member_data['savings_balance'] = 0.0;
            }

            // Fetch short-term loans (only active loans)
            $sql = "SELECT id, loan_amount, interest_rate, payment_time, current_balance 
                    FROM short_term_loan 
                    WHERE member_id = ? AND group_id = ? AND current_balance > 0";
            $stmt_short_term = $conn->prepare($sql);
            if ($stmt_short_term) {
                $stmt_short_term->bind_param("ii", $member_data['id'], $group['id']);
                $stmt_short_term->execute();
                $result = $stmt_short_term->get_result();
                $short_term_loans = $result->fetch_all(MYSQLI_ASSOC);
                $stmt_short_term->close();
            } else {
                error_log("Error preparing statement for short-term loans: " . $conn->error);
                $short_term_loans = [];
            }

            // Fetch payment history for short-term loans
            foreach ($short_term_loans as &$loan) {
                $sql = "SELECT payment_amount, payment_date 
                        FROM short_term_loan_payments 
                        WHERE loan_id = ? AND member_id = ? AND group_id = ?
                        ORDER BY payment_date DESC";
                $stmt_payments = $conn->prepare($sql);
                if ($stmt_payments) {
                    $stmt_payments->bind_param("iii", $loan['id'], $member_data['id'], $group['id']);
                    $stmt_payments->execute();
                    $result = $stmt_payments->get_result();
                    $loan['payment_history'] = $result->fetch_all(MYSQLI_ASSOC);
                    foreach ($loan['payment_history'] as &$payment) {
                        $payment_date = new DateTime($payment['payment_date'], new DateTimeZone('UTC'));
                        $payment['payment_date_utc'] = $payment_date->format('d M Y h:i A');
                    }
                    $stmt_payments->close();
                    $loan['deducted_amount'] = $loan['loan_amount'] - $loan['current_balance'];
                } else {
                    error_log("Error preparing statement for short-term loan payments: " . $conn->error);
                    $loan['payment_history'] = [];
                    $loan['deducted_amount'] = 0.0;
                }
            }
            $member_data['short_term_loans'] = $short_term_loans;

            // Fetch long-term loans (only active loans)
            $sql = "SELECT id, loan_amount, interest_rate, payment_time, current_balance, total_due 
                    FROM long_term_loan 
                    WHERE member_id = ? AND group_id = ? AND current_balance > 0";
            $stmt_long_term = $conn->prepare($sql);
            if ($stmt_long_term) {
                $stmt_long_term->bind_param("ii", $member_data['id'], $group['id']);
                $stmt_long_term->execute();
                $result = $stmt_long_term->get_result();
                $long_term_loans = $result->fetch_all(MYSQLI_ASSOC);
                $stmt_long_term->close();
            } else {
                error_log("Error preparing statement for long-term loans: " . $conn->error);
                $long_term_loans = [];
            }

            // Fetch payment history for long-term loans
            foreach ($long_term_loans as &$loan) {
                $sql = "SELECT payment_amount, payment_date 
                        FROM long_term_loan_payments 
                        WHERE loan_id = ? AND member_id = ? AND group_id = ?
                        ORDER BY payment_date DESC";
                $stmt_payments = $conn->prepare($sql);
                if ($stmt_payments) {
                    $stmt_payments->bind_param("iii", $loan['id'], $member_data['id'], $group['id']);
                    $stmt_payments->execute();
                    $result = $stmt_payments->get_result();
                    $loan['payment_history'] = $result->fetch_all(MYSQLI_ASSOC);
                    foreach ($loan['payment_history'] as &$payment) {
                        $payment_date = new DateTime($payment['payment_date'], new DateTimeZone('UTC'));
                        $payment['payment_date_utc'] = $payment_date->format('d M Y h:i A');
                    }
                    $stmt_payments->close();
                    $loan['deducted_amount'] = $loan['total_due'] - $loan['current_balance'];
                } else {
                    error_log("Error preparing statement for long-term loan payments: " . $conn->error);
                    $loan['payment_history'] = [];
                    $loan['deducted_amount'] = 0.0;
                }
            }
            $member_data['long_term_loans'] = $long_term_loans;

            // Fetch booster totals
            $sql = "SELECT COALESCE(SUM(booster_paid), 0) as total_booster_paid, 
                           COALESCE(SUM(booster_balance), 0) as total_booster_balance 
                    FROM boosters WHERE member_id = ?";
            $stmt_booster = $conn->prepare($sql);
            if ($stmt_booster) {
                $stmt_booster->bind_param("i", $member_data['id']);
                $stmt_booster->execute();
                $result = $stmt_booster->get_result();
                $totals = $result->fetch_assoc();
                $member_data['total_booster_paid'] = $totals['total_booster_paid'] ?? 0.0;
                $member_data['booster_balance'] = $totals['total_booster_balance'] ?? 0.0;
                $member_data['booster_deducted'] = $member_data['total_booster_paid'] - $member_data['booster_balance'];
                $stmt_booster->close();
            } else {
                error_log("Error preparing statement for boosters: " . $conn->error);
                $member_data['total_booster_paid'] = 0.0;
                $member_data['booster_balance'] = 0.0;
                $member_data['booster_deducted'] = 0.0;
            }

            $group_members[] = $member_data;
        }

        $processed_group = $group;
        $processed_group['total_members'] = $total_members;
        $processed_group['total_group_savings'] = $total_group_savings;
        $processed_group['members'] = $group_members;
        $processed_groups[] = $processed_group;
    }

    // Fetch user activities
    $sql = "SELECT action, description, timestamp, member_id 
            FROM user_activities 
            WHERE user_id = ? 
            ORDER BY timestamp DESC";
    $stmt_activities = $conn->prepare($sql);
    if ($stmt_activities) {
        $stmt_activities->bind_param("i", $current_user_id);
        $stmt_activities->execute();
        $activities_result = $stmt_activities->get_result();
        $activities = $activities_result->fetch_all(MYSQLI_ASSOC);
        $stmt_activities->close();
    } else {
        error_log("Error preparing statement for user activities: " . $conn->error);
        $activities = [];
    }

    // Enhance activities with group and member names
    $user_activities = [];
    foreach ($activities as $activity) {
        $group_name = '-';
        $member_name = '-';
        $description = $activity['description'];

        if (preg_match('/group ID (\d+)/', $description, $matches)) {
            $group_id = $matches[1];
            $sql = "SELECT group_name FROM groups WHERE id = ?";
            $stmt_group = $conn->prepare($sql);
            if ($stmt_group) {
                $stmt_group->bind_param("i", $group_id);
                $stmt_group->execute();
                $result = $stmt_group->get_result();
                $group = $result->fetch_assoc();
                $group_name = $group['group_name'] ?? '-';
                $description = preg_replace('/group ID (\d+)/', "group $group_name", $description);
                $stmt_group->close();
            } else {
                error_log("Error preparing statement for group name in activities: " . $conn->error);
            }
        } elseif ($activity['member_id']) {
            $sql = "SELECT g.group_name 
                    FROM members m 
                    JOIN groups g ON m.group_id = g.id 
                    WHERE m.id = ?";
            $stmt_group = $conn->prepare($sql);
            if ($stmt_group) {
                $stmt_group->bind_param("i", $activity['member_id']);
                $stmt_group->execute();
                $result = $stmt_group->get_result();
                $group = $result->fetch_assoc();
                $group_name = $group['group_name'] ?? '-';
                $stmt_group->close();
            } else {
                error_log("Error preparing statement for group name in activities: " . $conn->error);
            }
        }

        if ($activity['member_id'] && preg_match('/member ID (\d+)/', $description, $matches)) {
            $member_id = $matches[1];
            $sql = "SELECT name FROM members WHERE id = ?";
            $stmt_member = $conn->prepare($sql);
            if ($stmt_member) {
                $stmt_member->bind_param("i", $member_id);
                $stmt_member->execute();
                $result = $stmt_member->get_result();
                $member = $result->fetch_assoc();
                $member_name = $member['name'] ?? '-';
                $description = preg_replace('/member ID (\d+)/', "member $member_name", $description);
                $stmt_member->close();
            } else {
                error_log("Error preparing statement for member name in activities: " . $conn->error);
            }
        } elseif ($activity['member_id']) {
            $sql = "SELECT name FROM members WHERE id = ?";
            $stmt_member = $conn->prepare($sql);
            if ($stmt_member) {
                $stmt_member->bind_param("i", $activity['member_id']);
                $stmt_member->execute();
                $result = $stmt_member->get_result();
                $member = $result->fetch_assoc();
                $member_name = $member['name'] ?? '-';
                $stmt_member->close();
            } else {
                error_log("Error preparing statement for member name in activities: " . $conn->error);
            }
        }

        if (preg_match('/officer ID (\d+)/', $description, $matches)) {
            $officer_id = $matches[1];
            $sql = "SELECT full_name FROM users WHERE id = ?";
            $stmt_officer = $conn->prepare($sql);
            if ($stmt_officer) {
                $stmt_officer->bind_param("i", $officer_id);
                $stmt_officer->execute();
                $result = $stmt_officer->get_result();
                $officer = $result->fetch_assoc();
                $officer_name = $officer['full_name'] ?? '-';
                $description = preg_replace('/officer ID (\d+)/', "officer $officer_name", $description);
                $stmt_officer->close();
            } else {
                error_log("Error preparing statement for officer name in activities: " . $conn->error);
            }
        }

        $date = new DateTime($activity['timestamp'], new DateTimeZone('UTC'));
        $activity['timestamp_utc'] = $date->format('d M Y h:i A');

        $activity['group_name'] = $group_name;
        $activity['member_name'] = $member_name;
        $activity['description'] = $description;
        $user_activities[] = $activity;
    }

    $user['groups'] = $processed_groups;
    $user['activities'] = $user_activities;
    $user_data[] = $user;
}

// Close the database connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Dashboard</title>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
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
    .filters {
      display: flex;
      gap: 20px;
      margin-bottom: 20px;
      flex-wrap: wrap;
    }
    .filter-group {
      display: flex;
      align-items: center;
      gap: 10px;
      background: white;
      padding: 12px 16px;
      border-radius: 10px;
      box-shadow: 0 4px 12px rgba(0,0,0,0.08);
      transition: transform 0.2s, box-shadow 0.2s;
    }
    .filter-group:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 16px rgba(0,0,0,0.12);
    }
    .filter-group label {
      font-size: 14px;
      color: #1a2a6c;
      font-weight: 600;
    }
    .filter-group select {
      padding: 10px 14px;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      font-size: 14px;
      width: 200px;
      background: #f8fafc;
      transition: all 0.3s ease;
    }
    .filter-group select:focus {
      outline: none;
      border-color: #4b6cb7;
      box-shadow: 0 0 0 3px rgba(75, 108, 183, 0.2);
    }
    .filter-group .search-container {
      position: relative;
      width: 200px;
    }
    .filter-group .search-container input {
      width: 100%;
      padding: 10px 14px 10px 40px;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      font-size: 14px;
      background: #f8fafc;
      transition: all 0.3s ease;
    }
    .filter-group .search-container input:focus {
      outline: none;
      border-color: #4b6cb7;
      box-shadow: 0 0 0 3px rgba(75, 108, 183, 0.2);
    }
    .search-bar {
      margin: 20px 0;
      display: flex;
      align-items: center;
      gap: 20px;
      flex-wrap: wrap;
    }
    .search-bar .search-container {
      position: relative;
      width: 100%;
      max-width: 300px;
    }
    .search-bar .search-container input {
      width: 100%;
      padding: 12px 16px 12px 40px;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      font-size: 14px;
      background: #f8fafc;
      transition: all 0.3s ease;
    }
    .search-bar .search-container input:focus {
      outline: none;
      border-color: #4b6cb7;
      box-shadow: 0 0 0 3px rgba(75, 108, 183, 0.2);
    }
    .search-bar .search-container input:hover {
      border-color: #4b6cb7;
    }
    .search-bar .search-container i {
      position: absolute;
      left: 12px;
      top: 50%;
      transform: translateY(-50%);
      color: #6b7280;
      font-size: 16px;
    }
    .stats-container {
      margin-top: 16px;
      width: 100%;
    }
    .stats-container.hidden {
      display: none;
    }
    .stats-container .stat-card {
      background: linear-gradient(180deg, #1a2a6c 0%, #4b6cb7 100%);
      color: white;
      padding: 24px;
      border-radius: 8px;
      box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
      transition: background 0.3s, transform 0.2s;
    }
    .stats-container .stat-card:hover {
      background: linear-gradient(180deg, rgba(26, 42, 108, 0.9) 0%, rgba(75, 108, 183, 0.9) 100%);
      transform: translateY(-2px);
    }
    .stats-container .stat-card h3 {
      font-size: 18px;
      font-weight: 600;
      margin-bottom: 8px;
    }
    .stats-container .stat-card p {
      font-size: 24px;
      font-weight: 700;
    }
    .stats-container .stat-card .sub-stats {
      font-size: 16px;
      font-weight: 500;
    }
    .user-section {
      background: white;
      padding: 25px;
      border-radius: 10px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.05);
      margin-bottom: 30px;
    }
    .user-section.hidden {
      display: none;
    }
    .user-section h2 {
      font-size: 22px;
      color: #333;
      margin-bottom: 20px;
      font-weight: 600;
    }
    .user-section h3 {
      font-size: 18px;
      color: #1a2a6c;
      margin: 15px 0 10px;
      font-weight: 500;
    }
    .user-section h4 {
      font-size: 16px;
      color: #333;
      margin: 10px 0;
      font-weight: 500;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 5px;
    }
    .user-section h4 i {
      transition: transform 0.3s;
    }
    .user-section h4.collapsed i {
      transform: rotate(-90deg);
    }
    .user-section table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 10px;
    }
    .user-section table th, .user-section table td {
      padding: 12px;
      border: 1px solid #e0e0e0;
      text-align: left;
      font-size: 14px;
    }
    .user-section table th {
      background: #1a2a6c;
      color: white;
      font-weight: 600;
    }
    .user-section table tr:nth-child(even) {
      background: #f8f9fa;
    }
    .group-section.hidden {
      display: none;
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
    .collapsible-content {
      display: none;
      margin-top: 10px;
    }
    .collapsible-content.active {
      display: block;
    }
    .activity-section {
      margin-top: 20px;
    }
    .activity-section.hidden {
      display: none;
    }
    .activity-section table tr.hidden {
      display: none;
    }
    .activity-search.hidden {
      display: none;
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
      .filters {
        flex-direction: column;
        gap: 12px;
      }
      .filter-group select,
      .filter-group .search-container,
      .search-bar .search-container {
        width: 100%;
        max-width: 300px;
      }
      .user-section table {
        font-size: 12px;
      }
      .user-section table th, .user-section table td {
        padding: 10px;
      }
      .group-details {
        flex-direction: column;
        gap: 10px;
      }
      .sidebar ul {
        max-height: calc(100vh - 110px);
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
      .sidebar ul {
        max-height: 300px;
      }
      .filter-group select,
      .filter-group .search-container,
      .search-bar .search-container {
        max-width: 100%;
      }
    }
  </style>
</head>
<body>
  <!-- Sidebar -->
  <div class="sidebar">
  <h2>WEMA EMPOWERMENT</h2>
 <ul>
            <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="manage_users.php"><i class="fas fa-user-cog"></i> Manage Users</a></li>
            <li><a href="edit_groups.php"><i class="fas fa-users"></i> Edit Groups</a></li>
            <li><a href="all_meetings.php"><i class="fas fa-calendar"></i> All Meetings</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
            <li><a href="admin_project_view.php"><i class="fas fa-eye"></i> View Projects</a></li>
            <li><a href="admin_settings.php"><i class="fas fa-cog"></i> Settings</a></li>
            <li><a href="userview.php"><i class="fas fa-user"></i> Profile view</a></li>
            <li><a href="give_privilege.php"><i class="fas fa-user-shield"></i> Assign Admin Privilege</a></li>
            <li><a href="active_groups.php"><i class="fas fa-users-cog"></i> Active Groups</a></li>
            <li><a href="daily_otp.php"><i class="fas fa-key"></i> Daily OTPs</a></li>
        </ul>
</div>

  <!-- Main Content -->
  <div class="main-content">
    <!-- Header -->
    <div class="header">
      <h1>Admin Dashboard</h1>
      <div class="user-info">
        <i class="fas fa-calendar-alt"></i>
        <span><?php echo htmlspecialchars($current_utc_display); ?></span>
        <i class="fas fa-bell"></i>
        <a href="admin_settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
        <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        <span class="status">online</span>
        <a href="admin_dashboard.php?logout=true" class="logout">Logout</a>
      </div>
    </div>

    <!-- Filters -->
    <div class="filters">
      <div class="filter-group">
        <label for="groupMonthSelect">Filter Groups by Month:</label>
        <select id="groupMonthSelect" onchange="filterByMonth('group')">
          <?php
          for ($m = 1; $m <= 12; $m++) {
            echo '<option value="' . $m . '" ' . ($m == $selected_month ? 'selected' : '') . '>';
            echo date('F', mktime(0, 0, 0, $m, 1));
            echo '</option>';
          }
          ?>
        </select>
      </div>
      <div class="filter-group">
        <label for="memberMonthSelect">Filter Members by Month:</label>
        <select id="memberMonthSelect" onchange="filterByMonth('member')">
          <?php
          for ($m = 1; $m <= 12; $m++) {
            echo '<option value="' . $m . '" ' . ($m == $selected_month ? 'selected' : '') . '>';
            echo date('F', mktime(0, 0, 0, $m, 1));
            echo '</option>';
          }
          ?>
        </select>
      </div>
      <div class="filter-group">
        <label for="userActivitySelect">Filter Activities by User:</label>
        <select id="userActivitySelect" onchange="filterByUser()">
          <option value="">All Users</option>
          <?php foreach ($users as $user): ?>
            <option value="<?php echo htmlspecialchars($user['id']); ?>">
              <?php echo htmlspecialchars($user['full_name'] . ' (' . $user['email'] . ')'); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div id="activitySearchBars" class="activity-search hidden">
        <div class="filter-group">
          <label for="groupActivitySearchInput">Search Activity by Group:</label>
          <div class="search-container">
            <i class="fas fa-search"></i>
            <input type="text" id="groupActivitySearchInput" placeholder="Search by group name...">
          </div>
        </div>
        <div class="filter-group">
          <label for="memberActivitySearchInput">Search Activity by Member:</label>
          <div class="search-container">
            <i class="fas fa-search"></i>
            <input type="text" id="memberActivitySearchInput" placeholder="Search by member name...">
          </div>
        </div>
      </div>
    </div>

    <!-- Search Bars -->
    <div class="search-bar">
      <div class="search-container">
        <i class="fas fa-search"></i>
        <input type="text" id="userSearchInput" placeholder="Search by user...">
      </div>
      <div class="search-container">
        <i class="fas fa-search"></i>
        <input type="text" id="groupSearchInput" placeholder="Search by group...">
      </div>
    </div>

    <!-- Stats Container -->
    <div class="stats-container mt-4 w-full">
      <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
        <div class="stat-card">
          <h3 class="text-lg font-semibold mb-2">Total Groups</h3>
          <p class="text-2xl font-bold"><?php echo htmlspecialchars($total_groups); ?></p>
        </div>
        <div class="stat-card">
          <h3 class="text-lg font-semibold mb-2">New Groups in <?php echo htmlspecialchars($month_name); ?></h3>
          <p class="text-2xl font-bold"><?php echo htmlspecialchars($new_groups_month); ?></p>
        </div>
        <div class="stat-card">
          <h3 class="text-lg font-semibold mb-2">New Groups in <?php echo htmlspecialchars($current_year); ?></h3>
          <p class="text-2xl font-bold"><?php echo htmlspecialchars($new_groups_year); ?></p>
        </div>
        <div class="stat-card">
          <h3 class="text-lg font-semibold mb-2">New Members in <?php echo htmlspecialchars($month_name); ?></h3>
          <p class="text-2xl font-bold"><?php echo htmlspecialchars($new_members_month); ?></p>
        </div>
        <div class="stat-card">
          <h3 class="text-lg font-semibold mb-2">New Members in <?php echo htmlspecialchars($current_year); ?></h3>
          <p class="text-2xl font-bold"><?php echo htmlspecialchars($new_members_year); ?></p>
        </div>
        <div class="stat-card">
          <h3 class="text-lg font-semibold mb-4">Short-Term Loans</h3>
          <div class="sub-stats space-y-2">
            <div class="flex justify-between">
              <span class="text-base">Active</span>
              <span class="text-base font-semibold"><?php echo htmlspecialchars($total_short_term_loans); ?></span>
            </div>
            <div class="flex justify-between">
              <span class="text-base">Taken</span>
              <span class="text-base font-semibold"><?php echo number_format($total_short_term_taken, 2); ?></span>
            </div>
            <div class="flex justify-between">
              <span class="text-base">Deducted</span>
              <span class="text-base font-semibold"><?php echo number_format($total_short_term_paid, 2); ?></span>
            </div>
          </div>
        </div>
        <div class="stat-card">
          <h3 class="text-lg font-semibold mb-4">Long-Term Loans</h3>
          <div class="sub-stats space-y-2">
            <div class="flex justify-between">
              <span class="text-base">Active</span>
              <span class="text-base font-semibold"><?php echo htmlspecialchars($total_long_term_loans); ?></span>
            </div>
            <div class="flex justify-between">
              <span class="text-base">Taken</span>
              <span class="text-base font-semibold"><?php echo number_format($total_long_term_taken, 2); ?></span>
            </div>
            <div class="flex justify-between">
              <span class="text-base">Deducted</span>
              <span class="text-base font-semibold"><?php echo number_format($total_long_term_paid, 2); ?></span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Users and Their Data -->
    <?php if (count($user_data) > 0): ?>
      <?php foreach ($user_data as $user): ?>
        <div class="user-section" data-user="<?php echo htmlspecialchars($user['full_name'] . ' ' . $user['email']); ?>" data-user-id="<?php echo htmlspecialchars($user['id']); ?>">
          <h2 class="user-header">User: <?php echo htmlspecialchars($user['full_name']); ?> (<?php echo htmlspecialchars($user['email']); ?>)</h2>

          <!-- Groups -->
          <div class="group-container">
            <?php if (count($user['groups']) > 0): ?>
              <?php foreach ($user['groups'] as $group): ?>
                <div class="group-section" data-group="<?php echo htmlspecialchars($group['group_name']); ?>">
                  <h3>Group: <?php echo htmlspecialchars($group['group_name']); ?> (Created: <?php echo htmlspecialchars($group['created_at_utc']); ?>)</h3>
                  <div class="group-details">
                    <p><strong>Total Members:</strong> <?php echo htmlspecialchars($group['total_members'] ?? 0); ?></p>
                    <p><strong>Total Group Savings:</strong> <?php echo number_format($group['total_group_savings'] ?? 0.0, 2); ?></p>
                  </div>
                  <?php if (!empty($group['members'])): ?>
                    <table>
                      <thead>
                        <tr>
                          <th>Name</th>
                          <th>ID No</th>
                          <th>Contact</th>
                          <th>Next of Kin</th>
                          <th>Reg Fee</th>
                          <th>Book Fee</th>
                          <th>Savings (Deducted)</th>
                          <th>Withdrawal Fines</th>
                          <th>Savings Balance</th>
                          <th>Booster (Deducted)</th>
                          <th>Booster Balance</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($group['members'] as $member): ?>
                          <tr>
                            <td><?php echo htmlspecialchars($member['name']); ?></td>
                            <td><?php echo htmlspecialchars($member['id_no']); ?></td>
                            <td><?php echo htmlspecialchars($member['contact']); ?></td>
                            <td><?php echo htmlspecialchars($member['next_of_kin']); ?></td>
                            <td><?php echo number_format($member['reg_fee'], 2); ?></td>
                            <td><?php echo number_format($member['book_fee'], 2); ?></td>
                            <td><?php echo number_format($member['total_savings'], 2); ?> (<?php echo number_format($member['total_withdrawal_fines'], 2); ?>)</td>
                            <td><?php echo number_format($member['total_withdrawal_fines'], 2); ?></td>
                            <td><?php echo number_format($member['savings_balance'], 2); ?></td>
                            <td><?php echo number_format($member['total_booster_paid'], 2); ?> (<?php echo number_format($member['booster_deducted'], 2); ?>)</td>
                            <td><?php echo number_format($member['booster_balance'], 2); ?></td>
                          </tr>

                          <!-- Short-Term Loans -->
                          <?php if (!empty($member['short_term_loans'])): ?>
                            <tr>
                              <td colspan="11">
                                <h4 class="collapsible"><i class="fas fa-chevron-down"></i> Short-Term Loans</h4>
                                <div class="collapsible-content">
                                  <table>
                                    <thead>
                                      <tr>
                                        <th>Loan Amount (Deducted)</th>
                                        <th>Interest Rate (%)</th>
                                        <th>Payment Time</th>
                                        <th>Current Balance</th>
                                      </tr>
                                    </thead>
                                    <tbody>
                                      <?php foreach ($member['short_term_loans'] as $loan): ?>
                                        <tr>
                                          <td><?php echo number_format($loan['loan_amount'], 2); ?> (<?php echo number_format($loan['deducted_amount'], 2); ?>)</td>
                                          <td><?php echo number_format($loan['interest_rate'], 2); ?></td>
                                          <td><?php echo htmlspecialchars($loan['payment_time']); ?></td>
                                          <td><?php echo number_format($loan['current_balance'], 2); ?></td>
                                        </tr>
                                        <?php if (!empty($loan['payment_history'])): ?>
                                          <tr>
                                            <td colspan="4">
                                              <h4 class="collapsible"><i class="fas fa-chevron-down"></i> Payment History</h4>
                                              <div class="collapsible-content">
                                                <table>
                                                  <thead>
                                                    <tr>
                                                      <th>Payment Amount</th>
                                                      <th>Payment Date (UTC)</th>
                                                    </tr>
                                                  </thead>
                                                  <tbody>
                                                    <?php foreach ($loan['payment_history'] as $payment): ?>
                                                      <tr>
                                                        <td><?php echo number_format($payment['payment_amount'], 2); ?></td>
                                                        <td><?php echo htmlspecialchars($payment['payment_date_utc']); ?></td>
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
                              </td>
                            </tr>
                          <?php endif; ?>

                          <!-- Long-Term Loans -->
                          <?php if (!empty($member['long_term_loans'])): ?>
                            <tr>
                              <td colspan="11">
                                <h4 class="collapsible"><i class="fas fa-chevron-down"></i> Long-Term Loans</h4>
                                <div class="collapsible-content">
                                  <table>
                                    <thead>
                                      <tr>
                                        <th>Total Due (Deducted)</th>
                                        <th>Interest Rate (% per month)</th>
                                        <th>Payment Time</th>
                                        <th>Current Balance</th>
                                      </tr>
                                    </thead>
                                    <tbody>
                                      <?php foreach ($member['long_term_loans'] as $loan): ?>
                                        <tr>
                                          <td><?php echo number_format($loan['total_due'], 2); ?> (<?php echo number_format($loan['deducted_amount'], 2); ?>)</td>
                                          <td><?php echo number_format($loan['interest_rate'], 2); ?></td>
                                          <td><?php echo htmlspecialchars($loan['payment_time']); ?></td>
                                          <td><?php echo number_format($loan['current_balance'], 2); ?></td>
                                        </tr>
                                        <?php if (!empty($loan['payment_history'])): ?>
                                          <tr>
                                            <td colspan="4">
                                              <h4 class="collapsible"><i class="fas fa-chevron-down"></i> Payment History</h4>
                                              <div class="collapsible-content">
                                                <table>
                                                  <thead>
                                                    <tr>
                                                      <th>Payment Amount</th>
                                                      <th>Payment Date (UTC)</th>
                                                    </tr>
                                                  </thead>
                                                  <tbody>
                                                    <?php foreach ($loan['payment_history'] as $payment): ?>
                                                      <tr>
                                                        <td><?php echo number_format($payment['payment_amount'], 2); ?></td>
                                                        <td><?php echo htmlspecialchars($payment['payment_date_utc']); ?></td>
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
                              </td>
                            </tr>
                          <?php endif; ?>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  <?php else: ?>
                    <p>No members found in this group. Ensure members have been added correctly.</p>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            <?php else: ?>
              <p>No groups found for this user in <?php echo htmlspecialchars($month_name); ?>.</p>
            <?php endif; ?>
          </div>

          <!-- User Activities -->
          <div class="activity-section">
            <h3>User Activities</h3>
            <?php if (count($user['activities']) > 0): ?>
              <table>
                <thead>
                  <tr>
                    <th>Action</th>
                    <th>Description</th>
                    <th>Group</th>
                    <th>Member</th>
                    <th>Timestamp (UTC)</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($user['activities'] as $activity): ?>
                    <tr data-group-name="<?php echo htmlspecialchars($activity['group_name']); ?>" 
                        data-member-name="<?php echo htmlspecialchars($activity['member_name']); ?>" 
                        data-action="<?php echo htmlspecialchars($activity['action']); ?>" 
                        data-description="<?php echo htmlspecialchars($activity['description']); ?>">
                      <td><?php echo htmlspecialchars($activity['action']); ?></td>
                      <td><?php echo htmlspecialchars($activity['description']); ?></td>
                      <td><?php echo htmlspecialchars($activity['group_name']); ?></td>
                      <td><?php echo htmlspecialchars($activity['member_name']); ?></td>
                      <td><?php echo htmlspecialchars($activity['timestamp_utc']); ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php else: ?>
              <p>No activities found for this user.</p>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="user-section">
        <p>No users found. Ensure users have been added to the system.</p>
      </div>
    <?php endif; ?>
  </div>

  <script>
    // Collapsible headers
    document.querySelectorAll('.collapsible').forEach(header => {
      header.addEventListener('click', function() {
        const content = this.nextElementSibling;
        if (content) {
          content.classList.toggle('active');
          this.classList.toggle('collapsed');
        }
      });
    });

    // Search functionality
    const userSearchInput = document.getElementById('userSearchInput');
    const groupSearchInput = document.getElementById('groupSearchInput');
    const userActivitySelect = document.getElementById('userActivitySelect');
    const groupActivitySearchInput = document.getElementById('groupActivitySearchInput');
    const memberActivitySearchInput = document.getElementById('memberActivitySearchInput');
    const activitySearchBars = document.getElementById('activitySearchBars');
    const userSections = document.querySelectorAll('.user-section');
    const groupSections = document.querySelectorAll('.group-section');
    const statsContainer = document.querySelector('.stats-container');
    const groupContainers = document.querySelectorAll('.group-container');
    const activitySections = document.querySelectorAll('.activity-section');

    function filterResults() {
      const userSearchTerm = userSearchInput.value.trim().toLowerCase();
      const groupSearchTerm = groupSearchInput.value.trim().toLowerCase();
      const selectedUserId = userActivitySelect.value;
      const groupActivitySearchTerm = groupActivitySearchInput ? groupActivitySearchInput.value.trim().toLowerCase() : '';
      const memberActivitySearchTerm = memberActivitySearchInput ? memberActivitySearchInput.value.trim().toLowerCase() : '';

      // Show/hide activity search bars based on user selection
      if (activitySearchBars) {
        if (selectedUserId === '') {
          activitySearchBars.classList.add('hidden');
          if (groupActivitySearchInput) groupActivitySearchInput.value = '';
          if (memberActivitySearchInput) memberActivitySearchInput.value = '';
        } else {
          activitySearchBars.classList.remove('hidden');
        }
      }

      userSections.forEach(userSection => {
        const userData = userSection.getAttribute('data-user').toLowerCase();
        const userId = userSection.getAttribute('data-user-id');
        const userHeader = userSection.querySelector('.user-header');
        const groupContainer = userSection.querySelector('.group-container');
        const activitySection = userSection.querySelector('.activity-section');

        // Handle user and group section visibility
        let userMatches = userSearchTerm === '' || userData.includes(userSearchTerm);
        let hasVisibleGroup = false;
        let hasVisibleActivity = false;

        // Filter groups
        if (groupContainer) {
          const groupsInUser = groupContainer.querySelectorAll('.group-section');
          groupsInUser.forEach(group => {
            const groupData = group.getAttribute('data-group').toLowerCase();
            const groupMatches = groupSearchTerm === '' || groupData.includes(groupSearchTerm);
            group.classList.toggle('hidden', !groupMatches);
            if (groupMatches) hasVisibleGroup = true;
          });
        }

        // Filter activities (only when a specific user is selected)
        if (activitySection && selectedUserId !== '') {
          const activityRows = activitySection.querySelectorAll('table tbody tr');
          activityRows.forEach(row => {
            const groupName = row.getAttribute('data-group-name').toLowerCase();
            const memberName = row.getAttribute('data-member-name').toLowerCase();
            const groupActivityMatches = groupActivitySearchTerm === '' || groupName.includes(groupActivitySearchTerm) || (groupName === '-' && groupActivitySearchTerm === '-');
            const memberActivityMatches = memberActivitySearchTerm === '' || memberName.includes(memberActivitySearchTerm) || (memberName === '-' && memberActivitySearchTerm === '-');
            const rowMatches = groupActivityMatches && memberActivityMatches;
            row.classList.toggle('hidden', !rowMatches);
            if (rowMatches) hasVisibleActivity = true;
          });
          activitySection.classList.toggle('hidden', !hasVisibleActivity && (groupActivitySearchTerm !== '' || memberActivitySearchTerm !== '' || selectedUserId !== ''));
        } else if (activitySection) {
          const activityRows = activitySection.querySelectorAll('table tbody tr');
          activityRows.forEach(row => {
            row.classList.remove('hidden');
            hasVisibleActivity = true;
          });
          activitySection.classList.toggle('hidden', !hasVisibleActivity);
        }

        // Determine user section visibility
        if (selectedUserId === '') {
          statsContainer.classList.remove('hidden');
          userSection.classList.remove('hidden');
          userHeader.classList.remove('hidden');
          groupContainer.classList.remove('hidden');
          if (!userMatches || (groupSearchTerm !== '' && !hasVisibleGroup)) {
            userSection.classList.add('hidden');
          }
        } else {
          statsContainer.classList.add('hidden');
          groupContainer.classList.add('hidden');
          if (userId === selectedUserId && hasVisibleActivity) {
            userSection.classList.remove('hidden');
            userHeader.classList.remove('hidden');
            activitySection.classList.remove('hidden');
          } else {
            userSection.classList.add('hidden');
          }
        }
      });
    }

    userSearchInput.addEventListener('input', filterResults);
    groupSearchInput.addEventListener('input', filterResults);
    userActivitySelect.addEventListener('change', filterResults);
    if (groupActivitySearchInput) groupActivitySearchInput.addEventListener('input', filterResults);
    if (memberActivitySearchInput) memberActivitySearchInput.addEventListener('input', filterResults);

    function filterByMonth(type) {
      const groupMonthSelect = document.getElementById('groupMonthSelect');
      const memberMonthSelect = document.getElementById('memberMonthSelect');
      const month = type === 'group' ? groupMonthSelect.value : memberMonthSelect.value;
      window.location.href = `admin_dashboard.php?month=${month}`;
    }

    function filterByUser() {
      filterResults();
    }
  </script>
</body>
</html>