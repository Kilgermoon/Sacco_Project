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
$username = "root";
$password = "";
$dbname = "u736339932_sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

// Fetch profile picture and full name from the database
$user_id = (int)$_SESSION['user_id'];
$sql = "SELECT profile_picture, full_name FROM users WHERE id = ?";
$stmt_profile = $conn->prepare($sql);
$stmt_profile->bind_param("i", $user_id);
$stmt_profile->execute();
$result = $stmt_profile->get_result();
$user = $result->fetch_assoc();
$stmt_profile->close();
$profile_picture = $user['profile_picture'] ? htmlspecialchars($user['profile_picture']) : 'https://via.placeholder.com/30';
$_SESSION['full_name'] = $user['full_name'];

// Handle booster submission (Add Booster)
$error = null;
$success = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_booster'])) {
    $member_id = (int)$_POST['member_id'];
    $group_id = (int)$_POST['group_id'];
    $booster_amount = (float)$_POST['booster_amount'];
    $date = trim($_POST['date']);

    // Verify that the member belongs to the specified group and the group belongs to the user
    $sql = "SELECT m.id 
            FROM members m 
            JOIN groups g ON m.group_id = g.id 
            WHERE m.id = ? AND m.group_id = ? AND g.created_by = ?";
    $stmt_verify = $conn->prepare($sql);
    $stmt_verify->bind_param("iii", $member_id, $group_id, $user_id);
    $stmt_verify->execute();
    $result = $stmt_verify->get_result();
    if ($result->num_rows === 0) {
        $error = "Invalid member or group, or you do not have permission to add a booster for this member.";
    } else {
        if ($booster_amount <= 0 || empty($date)) {
            $error = "Booster amount must be greater than 0, and date is required!";
        } else {
            // Get the current latest balance for this member
            $sql = "SELECT booster_balance 
                    FROM boosters 
                    WHERE member_id = ? 
                    ORDER BY date DESC, id DESC 
                    LIMIT 1";
            $stmt_balance = $conn->prepare($sql);
            $stmt_balance->bind_param("i", $member_id);
            $stmt_balance->execute();
            $result = $stmt_balance->get_result();
            $current_balance = $result->num_rows > 0 ? $result->fetch_assoc()['booster_balance'] : 0.00;
            $stmt_balance->close();

            // Calculate new balance
            $booster_balance = $current_balance + $booster_amount;

            // Insert new booster record
            $sql = "INSERT INTO boosters (member_id, date, booster_paid, booster_balance, created_at) 
                    VALUES (?, ?, ?, ?, NOW())";
            $stmt_insert = $conn->prepare($sql);
            $stmt_insert->bind_param("isdd", $member_id, $date, $booster_amount, $booster_balance);
            if ($stmt_insert->execute()) {
                $success = "Booster of " . number_format($booster_amount, 2) . " added successfully! New balance: " . number_format($booster_balance, 2);
                logActivity($conn, $user_id, 'add_booster', "Added booster of " . number_format($booster_amount, 2) . " for member ID $member_id, new balance: " . number_format($booster_balance, 2), $member_id);
            } else {
                $error = "Failed to add booster: " . $stmt_insert->error;
            }
            $stmt_insert->close();
        }
    }
    $stmt_verify->close();
}

// Handle booster update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_booster'])) {
    $booster_id = (int)$_POST['booster_id'];
    $member_id = (int)$_POST['member_id'];
    $group_id = (int)$_POST['group_id'];
    $booster_amount = (float)$_POST['booster_amount'];
    $date = trim($_POST['date']);

    // Verify that the booster record belongs to the member and the user has permission
    $sql = "SELECT b.id 
            FROM boosters b 
            JOIN members m ON b.member_id = m.id 
            JOIN groups g ON m.group_id = g.id 
            WHERE b.id = ? AND b.member_id = ? AND m.group_id = ? AND g.created_by = ?";
    $stmt_verify = $conn->prepare($sql);
    $stmt_verify->bind_param("iiii", $booster_id, $member_id, $group_id, $user_id);
    $stmt_verify->execute();
    $result = $stmt_verify->get_result();
    if ($result->num_rows === 0) {
        $error = "Invalid booster record or you do not have permission to update it.";
    } else {
        if ($booster_amount <= 0 || empty($date)) {
            $error = "Booster amount must be greater than 0, and date is required!";
        } else {
            // Get the current booster record to find the old amount
            $sql = "SELECT booster_paid FROM boosters WHERE id = ?";
            $stmt_old = $conn->prepare($sql);
            $stmt_old->bind_param("i", $booster_id);
            $stmt_old->execute();
            $result = $stmt_old->get_result();
            $old_booster = $result->fetch_assoc()['booster_paid'];
            $stmt_old->close();

            // Update the booster record
            $sql = "UPDATE boosters SET booster_paid = ?, date = ? WHERE id = ?";
            $stmt_update = $conn->prepare($sql);
            $stmt_update->bind_param("dsi", $booster_amount, $date, $booster_id);
            if ($stmt_update->execute()) {
                // Recalculate all booster balances for this member
                $sql = "SELECT id, booster_paid, date FROM boosters WHERE member_id = ? ORDER BY date ASC, id ASC";
                $stmt_recalc = $conn->prepare($sql);
                $stmt_recalc->bind_param("i", $member_id);
                $stmt_recalc->execute();
                $result = $stmt_recalc->get_result();
                $booster_records = $result->fetch_all(MYSQLI_ASSOC);
                $stmt_recalc->close();

                $running_balance = 0;
                foreach ($booster_records as $record) {
                    $running_balance += $record['booster_paid'];
                    $sql = "UPDATE boosters SET booster_balance = ? WHERE id = ?";
                    $stmt_update_balance = $conn->prepare($sql);
                    $stmt_update_balance->bind_param("di", $running_balance, $record['id']);
                    $stmt_update_balance->execute();
                    $stmt_update_balance->close();
                }

                $success = "Booster updated successfully! New balance: " . number_format($running_balance, 2);
                logActivity($conn, $user_id, 'update_booster', "Updated booster record ID $booster_id from " . number_format($old_booster, 2) . " to " . number_format($booster_amount, 2) . " for member ID $member_id, new balance: " . number_format($running_balance, 2), $member_id);
            } else {
                $error = "Failed to update booster: " . $stmt_update->error;
            }
            $stmt_update->close();
        }
    }
    $stmt_verify->close();
}

// Handle booster deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_booster'])) {
    $booster_id = (int)$_POST['booster_id'];
    $member_id = (int)$_POST['member_id'];
    $group_id = (int)$_POST['group_id'];

    // Verify that the booster record belongs to the member and the user has permission
    $sql = "SELECT b.id 
            FROM boosters b 
            JOIN members m ON b.member_id = m.id 
            JOIN groups g ON m.group_id = g.id 
            WHERE b.id = ? AND b.member_id = ? AND m.group_id = ? AND g.created_by = ?";
    $stmt_verify = $conn->prepare($sql);
    $stmt_verify->bind_param("iiii", $booster_id, $member_id, $group_id, $user_id);
    $stmt_verify->execute();
    $result = $stmt_verify->get_result();
    if ($result->num_rows === 0) {
        $error = "Invalid booster record or you do not have permission to delete it.";
    } else {
        // Delete the booster record
        $sql = "DELETE FROM boosters WHERE id = ?";
        $stmt_delete = $conn->prepare($sql);
        $stmt_delete->bind_param("i", $booster_id);
        if ($stmt_delete->execute()) {
            // Recalculate all booster balances for this member
            $sql = "SELECT id, booster_paid, date FROM boosters WHERE member_id = ? ORDER BY date ASC, id ASC";
            $stmt_recalc = $conn->prepare($sql);
            $stmt_recalc->bind_param("i", $member_id);
            $stmt_recalc->execute();
            $result = $stmt_recalc->get_result();
            $booster_records = $result->fetch_all(MYSQLI_ASSOC);
            $stmt_recalc->close();

            $running_balance = 0;
            foreach ($booster_records as $record) {
                $running_balance += $record['booster_paid'];
                $sql = "UPDATE boosters SET booster_balance = ? WHERE id = ?";
                $stmt_update_balance = $conn->prepare($sql);
                $stmt_update_balance->bind_param("di", $running_balance, $record['id']);
                $stmt_update_balance->execute();
                $stmt_update_balance->close();
            }

            $success = "Booster deleted successfully! New balance: " . number_format($running_balance, 2);
            logActivity($conn, $user_id, 'delete_booster', "Deleted booster record ID $booster_id for member ID $member_id, new balance: " . number_format($running_balance, 2), $member_id);
        } else {
            $error = "Failed to delete booster: " . $stmt_delete->error;
        }
        $stmt_delete->close();
    }
    $stmt_verify->close();
}

// Handle booster withdrawal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['withdraw_booster'])) {
    $group_ids = isset($_POST['group_ids']) && is_array($_POST['group_ids']) ? array_map('intval', $_POST['group_ids']) : [];
    $booster_amount = isset($_POST['booster_amount']) ? (float)$_POST['booster_amount'] : 0;
    $withdraw_all = isset($_POST['withdraw_all']) && $_POST['withdraw_all'] == '1';
    $date = trim($_POST['date']);

    // Debug form data
    error_log("Withdraw Booster POST: " . print_r($_POST, true));

    if (empty($group_ids) || empty($date)) {
        $error = "Please select at least one group and provide a date.";
    } elseif (!$withdraw_all && ($booster_amount <= 0 || !isset($_POST['booster_amount']))) {
        $error = "Please enter a valid booster amount greater than 0.";
    } else {
        // Verify that all selected groups belong to the user and get their total booster balances
        $total_selected_balance = 0;
        $group_balances_verified = [];
        $placeholders = implode(',', array_fill(0, count($group_ids), '?'));
        $sql = "SELECT g.id, 
                (SELECT COALESCE(SUM(b.booster_balance), 0) 
                 FROM boosters b 
                 JOIN members m ON b.member_id = m.id 
                 WHERE m.group_id = g.id 
                 AND b.id = (SELECT MAX(id) FROM boosters WHERE member_id = m.id)) as total_balance 
                FROM groups g 
                WHERE g.id IN ($placeholders) AND g.created_by = ?";
        $stmt_verify = $conn->prepare($sql);
        $types = str_repeat('i', count($group_ids)) . 'i';
        $params = array_merge($group_ids, [$user_id]);
        $stmt_verify->bind_param($types, ...$params);
        $stmt_verify->execute();
        $result = $stmt_verify->get_result();
        while ($row = $result->fetch_assoc()) {
            $group_balances_verified[$row['id']] = $row['total_balance'];
            $total_selected_balance += $row['total_balance'];
        }
        $stmt_verify->close();

        if (count($group_balances_verified) !== count($group_ids)) {
            $error = "One or more selected groups are invalid or you do not have permission.";
        } elseif (!$withdraw_all && $booster_amount > $total_selected_balance) {
            $error = "Input amount (" . number_format($booster_amount, 2) . ") exceeds the total booster balance of selected groups (" . number_format($total_selected_balance, 2) . ").";
        } else {
            $conn->begin_transaction();
            try {
                $amount_to_withdraw_total = $withdraw_all ? $total_selected_balance : $booster_amount;
                $total_withdrawn = 0;

                // Distribute withdrawal amount across groups proportionally
                foreach ($group_balances_verified as $group_id => $group_balance) {
                    if ($group_balance <= 0) continue;

                    // Calculate group share
                    $group_proportion = $group_balance / $total_selected_balance;
                    $group_withdrawal_amount = min($group_balance, $amount_to_withdraw_total * $group_proportion);

                    // Get members with positive balances in this group
                    $sql = "SELECT m.id, COALESCE((
                        SELECT b.booster_balance 
                        FROM boosters b 
                        WHERE b.member_id = m.id 
                        ORDER BY b.date DESC, b.id DESC 
                        LIMIT 1
                    ), 0) as booster_balance 
                    FROM members m 
                    WHERE m.group_id = ? 
                    HAVING booster_balance > 0";
                    $stmt_members = $conn->prepare($sql);
                    $stmt_members->bind_param("i", $group_id);
                    $stmt_members->execute();
                    $result = $stmt_members->get_result();
                    $members = $result->fetch_all(MYSQLI_ASSOC);
                    $stmt_members->close();

                    if (!empty($members)) {
                        $total_member_balances = array_sum(array_column($members, 'booster_balance'));
                        $group_withdrawn_total = 0;
                        $member_withdrawals = [];

                        // Calculate withdrawal per member proportionally
                        foreach ($members as $member) {
                            $member_balance = $member['booster_balance'];
                            $member_proportion = $member_balance / $total_member_balances;
                            $member_withdrawal = min($member_balance, $group_withdrawal_amount * $member_proportion);
                            if ($member_withdrawal > 0) {
                                $member_withdrawals[$member['id']] = $member_withdrawal;
                                $group_withdrawn_total += $member_withdrawal;
                            }
                        }

                        // Adjust for rounding errors within group
                        $group_difference = $group_withdrawal_amount - $group_withdrawn_total;
                        if (abs($group_difference) > 0.01 && !empty($member_withdrawals)) {
                            $member_ids = array_keys($member_withdrawals);
                            $first_member_id = $member_ids[0];
                            $member_withdrawals[$first_member_id] += $group_difference;
                            $group_withdrawn_total += $group_difference;
                        }

                        // Process withdrawals for each member
                        foreach ($member_withdrawals as $member_id => $amount_to_withdraw) {
                            // Get current balance
                            $sql = "SELECT booster_balance FROM boosters WHERE member_id = ? ORDER BY date DESC, id DESC LIMIT 1";
                            $stmt_balance = $conn->prepare($sql);
                            $stmt_balance->bind_param("i", $member_id);
                            $stmt_balance->execute();
                            $result = $stmt_balance->get_result();
                            $current_balance = $result->num_rows > 0 ? $result->fetch_assoc()['booster_balance'] : 0.00;
                            $stmt_balance->close();

                            if ($current_balance >= $amount_to_withdraw) {
                                // Insert negative booster record
                                $sql = "INSERT INTO boosters (member_id, date, booster_paid, booster_balance, created_at) 
                                        VALUES (?, ?, ?, ?, NOW())";
                                $stmt_insert = $conn->prepare($sql);
                                $negative_amount = -$amount_to_withdraw;
                                $new_balance = $current_balance - $amount_to_withdraw;
                                $stmt_insert->bind_param("isdd", $member_id, $date, $negative_amount, $new_balance);
                                $stmt_insert->execute();
                                $stmt_insert->close();

                                // Log withdrawal in booster_withdrawals
                                $sql = "INSERT INTO booster_withdrawals (group_id, member_id, amount_withdrawn, date, created_at) 
                                        VALUES (?, ?, ?, ?, NOW())";
                                $stmt_withdrawal = $conn->prepare($sql);
                                $stmt_withdrawal->bind_param("iids", $group_id, $member_id, $amount_to_withdraw, $date);
                                $stmt_withdrawal->execute();
                                $stmt_withdrawal->close();

                                logActivity($conn, $user_id, 'withdraw_booster', "Withdrew booster of " . number_format($amount_to_withdraw, 2) . " for member ID $member_id in group ID $group_id", $member_id);
                                $total_withdrawn += $amount_to_withdraw;
                            }
                        }
                    }
                }

                // Adjust for overall rounding errors
                $overall_difference = $amount_to_withdraw_total - $total_withdrawn;
                if (abs($overall_difference) > 0.01) {
                    // Distribute small difference to first valid member in first group
                    foreach ($group_ids as $group_id) {
                        $sql = "SELECT m.id, COALESCE((
                            SELECT b.booster_balance 
                            FROM boosters b 
                            WHERE b.member_id = m.id 
                            ORDER BY b.date DESC, b.id DESC 
                            LIMIT 1
                        ), 0) as booster_balance 
                        FROM members m 
                        WHERE m.group_id = ? 
                        HAVING booster_balance > 0 
                        LIMIT 1";
                        $stmt_member = $conn->prepare($sql);
                        $stmt_member->bind_param("i", $group_id);
                        $stmt_member->execute();
                        $result = $stmt_member->get_result();
                        if ($result->num_rows > 0) {
                            $member = $result->fetch_assoc();
                            $stmt_member->close();

                            $member_id = $member['id'];
                            $amount_to_withdraw = $overall_difference;

                            // Get current balance
                            $sql = "SELECT booster_balance FROM boosters WHERE member_id = ? ORDER BY date DESC, id DESC LIMIT 1";
                            $stmt_balance = $conn->prepare($sql);
                            $stmt_balance->bind_param("i", $member_id);
                            $stmt_balance->execute();
                            $result = $stmt_balance->get_result();
                            $current_balance = $result->num_rows > 0 ? $result->fetch_assoc()['booster_balance'] : 0.00;
                            $stmt_balance->close();

                            if ($current_balance >= $amount_to_withdraw) {
                                // Insert negative booster record
                                $sql = "INSERT INTO boosters (member_id, date, booster_paid, booster_balance, created_at) 
                                        VALUES (?, ?, ?, ?, NOW())";
                                $stmt_insert = $conn->prepare($sql);
                                $negative_amount = -$amount_to_withdraw;
                                $new_balance = $current_balance - $amount_to_withdraw;
                                $stmt_insert->bind_param("isdd", $member_id, $date, $negative_amount, $new_balance);
                                $stmt_insert->execute();
                                $stmt_insert->close();

                                // Log withdrawal in booster_withdrawals
                                $sql = "INSERT INTO booster_withdrawals (group_id, member_id, amount_withdrawn, date, created_at) 
                                        VALUES (?, ?, ?, ?, NOW())";
                                $stmt_withdrawal = $conn->prepare($sql);
                                $stmt_withdrawal->bind_param("iids", $group_id, $member_id, $amount_to_withdraw, $date);
                                $stmt_withdrawal->execute();
                                $stmt_withdrawal->close();

                                logActivity($conn, $user_id, 'withdraw_booster', "Withdrew booster of " . number_format($amount_to_withdraw, 2) . " for member ID $member_id in group ID $group_id (rounding adjustment)", $member_id);
                                $total_withdrawn += $amount_to_withdraw;
                            }
                            break;
                        }
                        $stmt_member->close();
                    }
                }

                $conn->commit();
                $success = "Withdrawn " . number_format($amount_to_withdraw_total, 2) . " successfully from selected groups!";
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Failed to withdraw boosters: " . $e->getMessage();
            }
        }
    }
}

// Fetch all groups created by the user
$sql = "SELECT id, group_name, created_at FROM groups WHERE created_by = ? ORDER BY group_name";
$stmt_groups = $conn->prepare($sql);
$stmt_groups->bind_param("i", $user_id);
$stmt_groups->execute();
$groups_result = $stmt_groups->get_result();
$groups = $groups_result->fetch_all(MYSQLI_ASSOC);
$stmt_groups->close();

// Fetch members and booster details for the selected group(s)
$selected_group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : (isset($_POST['group_id']) ? (int)$_POST['group_id'] : 0);
$group_data = [];
$selected_group_name = '';
if ($selected_group_id === 0) {
    // Show all groups
    foreach ($groups as $group) {
        $group_id = $group['id'];
        $sql = "SELECT id, group_name, created_at FROM groups WHERE id = ? AND created_by = ?";
        $stmt_group = $conn->prepare($sql);
        $stmt_group->bind_param("ii", $group_id, $user_id);
        $stmt_group->execute();
        $result = $stmt_group->get_result();
        if ($result->num_rows > 0) {
            $group_info = $result->fetch_assoc();
            $group_data[] = fetchGroupData($conn, $group_id, $user_id, $group_info);
        }
        $stmt_group->close();
    }
    $selected_group_name = 'All Groups';
} else {
    // Show specific group
    $sql = "SELECT id, group_name, created_at FROM groups WHERE id = ? AND created_by = ?";
    $stmt_group = $conn->prepare($sql);
    $stmt_group->bind_param("ii", $selected_group_id, $user_id);
    $stmt_group->execute();
    $result = $stmt_group->get_result();
    if ($result->num_rows > 0) {
        $group = $result->fetch_assoc();
        $selected_group_name = htmlspecialchars($group['group_name']);
        $group_data[] = fetchGroupData($conn, $selected_group_id, $user_id, $group);
    }
    $stmt_group->close();
}

// Helper function to fetch group data
function fetchGroupData($conn, $group_id, $user_id, $group) {
    // Fetch total members in the group
    $sql = "SELECT COUNT(*) as total_members FROM members WHERE group_id = ?";
    $stmt_members_count = $conn->prepare($sql);
    $stmt_members_count->bind_param("i", $group_id);
    $stmt_members_count->execute();
    $result = $stmt_members_count->get_result();
    $total_members = $result->fetch_assoc()['total_members'];
    $stmt_members_count->close();

    // Fetch total boosters paid for the group
    $sql = "SELECT COALESCE(SUM(b.booster_paid), 0) as total_group_boosters 
            FROM boosters b 
            JOIN members m ON b.member_id = m.id 
            WHERE m.group_id = ?";
    $stmt_group_boosters = $conn->prepare($sql);
    $stmt_group_boosters->bind_param("i", $group_id);
    $stmt_group_boosters->execute();
    $result = $stmt_group_boosters->get_result();
    $total_group_boosters = $result->fetch_assoc()['total_group_boosters'];
    $stmt_group_boosters->close();

    // Fetch total booster balance for the group
    $sql = "SELECT COALESCE(SUM(b.booster_balance), 0) as total_group_balance 
            FROM boosters b 
            JOIN members m ON b.member_id = m.id 
            WHERE m.group_id = ? AND b.id = (
                SELECT MAX(id) FROM boosters WHERE member_id = m.id
            )";
    $stmt_group_balance = $conn->prepare($sql);
    $stmt_group_balance->bind_param("i", $group_id);
    $stmt_group_balance->execute();
    $result = $stmt_group_balance->get_result();
    $total_group_balance = $result->fetch_assoc()['total_group_balance'];
    $stmt_group_balance->close();

    // Fetch members for this group
    $sql = "SELECT id, name FROM members WHERE group_id = ? ORDER BY name";
    $stmt_members = $conn->prepare($sql);
    $stmt_members->bind_param("i", $group_id);
    $stmt_members->execute();
    $members_result = $stmt_members->get_result();
    $members = $members_result->fetch_all(MYSQLI_ASSOC);
    $stmt_members->close();

    // Fetch booster details for each member
    foreach ($members as &$member) {
        $member_id = $member['id'];

        // Fetch total booster amount for the member
        $sql = "SELECT COALESCE(SUM(booster_paid), 0) as total_booster 
                FROM boosters 
                WHERE member_id = ?";
        $stmt_booster = $conn->prepare($sql);
        $stmt_booster->bind_param("i", $member_id);
        $stmt_booster->execute();
        $result = $stmt_booster->get_result();
        $booster_data = $result->fetch_assoc();
        $member['total_booster'] = $booster_data['total_booster'] ?? 0.00;
        $stmt_booster->close();

        // Fetch the latest booster balance for the member
        $sql = "SELECT booster_balance 
                FROM boosters 
                WHERE member_id = ? 
                ORDER BY date DESC, id DESC 
                LIMIT 1";
        $stmt_balance = $conn->prepare($sql);
        $stmt_balance->bind_param("i", $member_id);
        $stmt_balance->execute();
        $result = $stmt_balance->get_result();
        $balance = $result->fetch_assoc();
        $member['booster_balance'] = $balance ? $balance['booster_balance'] : 0.00;
        $stmt_balance->close();

        // Fetch individual booster records for history
        $sql = "SELECT id, booster_paid, booster_balance, date 
                FROM boosters 
                WHERE member_id = ? 
                ORDER BY date DESC, id DESC";
        $stmt_history = $conn->prepare($sql);
        $stmt_history->bind_param("i", $member_id);
        $stmt_history->execute();
        $result = $stmt_history->get_result();
        $member['booster_history'] = $result->fetch_all(MYSQLI_ASSOC);
        $stmt_history->close();
    }

    // Fetch withdrawal history for the group
    $sql = "SELECT bw.id, bw.member_id, bw.amount_withdrawn, bw.date, bw.created_at, m.name as member_name 
            FROM booster_withdrawals bw 
            JOIN members m ON bw.member_id = m.id 
            WHERE bw.group_id = ? 
            ORDER BY bw.created_at DESC";
    $stmt_withdrawals = $conn->prepare($sql);
    $stmt_withdrawals->bind_param("i", $group_id);
    $stmt_withdrawals->execute();
    $result = $stmt_withdrawals->get_result();
    $withdrawal_history = $result->fetch_all(MYSQLI_ASSOC);
    $stmt_withdrawals->close();

    $group['total_members'] = $total_members;
    $group['total_group_boosters'] = $total_group_boosters;
    $group['total_group_balance'] = $total_group_balance;
    $group['members'] = $members;
    $group['withdrawal_history'] = $withdrawal_history;
    return $group;
}

// Handle add booster modal display
$add_member_id = isset($_GET['add_booster']) ? (int)$_GET['add_booster'] : 0;
$add_group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$add_member = null;
if ($add_member_id > 0 && $add_group_id > 0) {
    $sql = "SELECT m.name 
            FROM members m 
            JOIN groups g ON m.group_id = g.id 
            WHERE m.id = ? AND m.group_id = ? AND g.created_by = ?";
    $stmt_member_details = $conn->prepare($sql);
    $stmt_member_details->bind_param("iii", $add_member_id, $add_group_id, $user_id);
    $stmt_member_details->execute();
    $result = $stmt_member_details->get_result();
    $add_member = $result->num_rows > 0 ? $result->fetch_assoc() : null;
    $stmt_member_details->close();

    if (!$add_member) {
        $add_member_id = 0;
        $add_group_id = 0;
    }
}

// Handle edit booster modal display
$edit_member_id = isset($_GET['edit_member']) ? (int)$_GET['edit_member'] : 0;
$edit_group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$edit_member = null;
if ($edit_member_id > 0 && $edit_group_id > 0) {
    $sql = "SELECT m.name 
            FROM members m 
            JOIN groups g ON m.group_id = g.id 
            WHERE m.id = ? AND m.group_id = ? AND g.created_by = ?";
    $stmt_member_details = $conn->prepare($sql);
    $stmt_member_details->bind_param("iii", $edit_member_id, $edit_group_id, $user_id);
    $stmt_member_details->execute();
    $result = $stmt_member_details->get_result();
    $edit_member = $result->num_rows > 0 ? $result->fetch_assoc() : null;
    $stmt_member_details->close();

    if (!$edit_member) {
        $edit_member_id = 0;
        $edit_group_id = 0;
    }
}

// Handle edit single booster record modal display
$edit_booster_id = isset($_GET['edit_booster']) ? (int)$_GET['edit_booster'] : 0;
$edit_record_member_id = isset($_GET['member_id']) ? (int)$_GET['member_id'] : 0;
$edit_record_group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$edit_record = null;
if ($edit_booster_id > 0 && $edit_record_member_id > 0 && $edit_record_group_id > 0) {
    $sql = "SELECT b.id, b.date, b.booster_paid, m.name 
            FROM boosters b 
            JOIN members m ON b.member_id = m.id 
            JOIN groups g ON m.group_id = g.id 
            WHERE b.id = ? AND b.member_id = ? AND g.id = ? AND g.created_by = ?";
    $stmt_record = $conn->prepare($sql);
    $stmt_record->bind_param("iiii", $edit_booster_id, $edit_record_member_id, $edit_record_group_id, $user_id);
    $stmt_record->execute();
    $result = $stmt_record->get_result();
    $edit_record = $result->num_rows > 0 ? $result->fetch_assoc() : null;
    $stmt_record->close();

    if (!$edit_record) {
        $edit_booster_id = 0;
        $edit_record_member_id = 0;
        $edit_record_group_id = 0;
    }
}

// Prepare group data with balances for JavaScript
$group_balances = [];
foreach ($groups as $group) {
    $sql = "SELECT COALESCE(SUM(b.booster_balance), 0) as total_group_balance 
            FROM boosters b 
            JOIN members m ON b.member_id = m.id 
            WHERE m.group_id = ? AND b.id = (
                SELECT MAX(id) FROM boosters WHERE member_id = m.id
            )";
    $stmt_balance = $conn->prepare($sql);
    $stmt_balance->bind_param("i", $group['id']);
    $stmt_balance->execute();
    $result = $stmt_balance->get_result();
    $total_balance = $result->fetch_assoc()['total_group_balance'];
    $stmt_balance->close();
    $group_balances[$group['id']] = $total_balance;
}

// Close the database connection
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Booster</title>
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
      max-height: 400px;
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
    .group-section .action-buttons a.add-booster-btn {
      background: #1a2a6c;
      color: #ffffff;
    }
    .group-section .action-buttons a.add-booster-btn:hover {
      background: #4b6cb7;
      transform: translateY(-2px);
    }
    .group-section .action-buttons a.edit-booster-btn {
      background: #28a745;
      color: #ffffff;
    }
    .group-section .action-buttons a.edit-booster-btn:hover {
      background: #218838;
      transform: translateY(-2px);
    }
    .group-section .action-buttons button.delete-booster-btn {
      background: #dc3545;
      color: #ffffff;
    }
    .group-section .action-buttons button.delete-booster-btn:hover {
      background: #c82333;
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
      max-width: 500px;
      width: 90%;
      box-shadow: 0 4px 15px rgba(0,0,0,0.2);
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
    .modal-content .form-group select[multiple] {
      width: 100%;
      padding: 12px;
      border: 1px solid #e0e0e0;
      border-radius: 8px;
      font-size: 14px;
      height: 150px;
      background: #fff;
      transition: border-color 0.3s, box-shadow 0.3s;
    }
    .modal-content .form-group select[multiple]:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.3);
    }
    .modal-content .form-group select[multiple] option {
      padding: 10px;
      font-size: 14px;
      color: #333;
    }
    .modal-content .form-group select[multiple] option:checked {
      background: #1a2a6c;
      color: white;
    }
    .modal-content .form-group select[multiple] option:hover {
      background: #f0f2f5;
    }
    .modal-content .form-group input {
      width: 100%;
      padding: 12px;
      border: 1px solid #e0e0e0;
      border-radius: 8px;
      font-size: 14px;
      transition: border-color 0.3s, box-shadow 0.3s;
    }
    .modal-content .form-group input:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.3);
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
    .modal-content .form-group button#withdraw_all_btn {
      width: auto;
      padding: 12px 20px;
      margin-top: 10px;
      background: #28a745;
      border-radius: 8px;
      color: white;
      font-size: 14px;
      cursor: pointer;
      transition: background 0.3s, transform 0.1s;
    }
    .modal-content .form-group button#withdraw_all_btn:hover {
      background: #218838;
      transform: translateY(-2px);
    }
    .modal-content .form-group button:disabled {
      background: #ccc;
      cursor: not-allowed;
      transform: none;
    }
    .modal-content .table-container {
      max-height: 300px;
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
    .search-container {
      margin: 20px 0;
      position: relative;
      max-width: 500px;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .search-container input {
      flex: 1;
      padding: 12px;
      border: 1px solid #e0e0e0;
      border-radius: 8px;
      font-size: 14px;
      transition: border-color 0.3s, box-shadow 0.3s;
    }
    .search-container input:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.3);
    }
    .search-container button {
      padding: 12px 20px;
      border: none;
      border-radius: 8px;
      background: #dc3545;
      color: white;
      font-size: 14px;
      font-weight: 500;
      cursor: pointer;
      transition: background 0.3s, transform 0.1s;
    }
    .search-container button:hover {
      background: #c82333;
      transform: translateY(-2px);
    }
    .search-results {
      position: absolute;
      top: calc(100% + 5px);
      left: 0;
      right: 0;
      background: white;
      border: 1px solid #e0e0e0;
      border-radius: 8px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.2);
      max-height: 300px;
      overflow-y: auto;
      z-index: 1001;
      display: none;
    }
    .search-result-item {
      padding: 12px 15px;
      cursor: pointer;
      font-size: 14px;
      border-bottom: 1px solid #e0e0e0;
      transition: background 0.2s;
    }
    .search-result-item:last-child {
      border-bottom: none;
    }
    .search-result-item:hover {
      background: #f0f2f5;
    }
    .search-result-item.selected {
      background: #1a2a6c;
      color: white;
    }
    .search-result-item.all-groups {
      font-weight: 600;
      background: #e9ecef;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .search-result-item.all-groups i {
      color: #1a2a6c;
    }
    .group-search-bar {
      margin: 15px 0;
      max-width: 400px;
    }
    .group-search-bar input {
      width: 100%;
      padding: 10px;
      border: 1px solid #e0e0e0;
      border-radius: 8px;
      font-size: 13px;
      transition: border-color 0.3s, box-shadow 0.3s;
    }
    .group-search-bar input:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.3);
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
        max-height: 300px;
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
      .group-details {
        flex-direction: column;
        gap: 10px;
      }
      .search-container {
        max-width: 100%;
        flex-direction: column;
        gap: 10px;
      }
      .search-container button {
        width: 100%;
      }
      .modal-content .form-group select[multiple] {
        height: 120px;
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
        max-height: 250px;
      }
      .group-section .action-buttons a, .group-section .action-buttons button {
        min-width: 90px;
        padding: 5px 10px;
        font-size: 11px;
      }
      .sidebar ul {
        max-height: 300px;
      }
      .search-container {
        max-width: 100%;
        flex-direction: column;
        gap: 10px;
      }
      .search-container button {
        width: 100%;
      }
      .modal-content .form-group select[multiple] {
        height: 100px;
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
      <li><a href="project.php"><i class="fas fa-user-cog"></i> Project</a></li>
      <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
    </ul>
  </div>

  <!-- Main Content -->
  <div class="main-content">
    <!-- Header -->
    <div class="header">
      <h1>Booster</h1>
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

    <!-- Search Bar for Groups with Withdraw Button -->
    <div class="search-container">
      <form method="GET" action="" id="groupSearchForm">
        <input type="text" id="groupSearch" placeholder="Select or search for a group..." value="<?php echo $selected_group_id > 0 ? htmlspecialchars($selected_group_name) : 'All Groups'; ?>">
        <input type="hidden" name="group_id" id="groupId" value="<?php echo $selected_group_id; ?>">
        <div class="search-results" id="searchResults"></div>
      </form>
      <button type="button" id="withdrawBoosterBtn">Withdraw Boosters</button>
    </div>
    <!-- Display Groups and Members -->
    <?php if (count($group_data) > 0): ?>
      <?php foreach ($group_data as $group): ?>
        <div class="group-section" data-group-id="<?php echo $group['id']; ?>">
          <h2>Members in <?php echo htmlspecialchars($group['group_name']); ?> (Group ID: <?php echo $group['id']; ?>)</h2>
          <!-- Group Details -->
          <div class="group-details">
            <p><strong>Total Members:</strong> <?php echo $group['total_members']; ?></p>
            <p><strong>Total Boosters Paid:</strong> <?php echo number_format($group['total_group_boosters'], 2); ?></p>
            <p><strong>Total Booster Balance:</strong> <?php echo number_format($group['total_group_balance'], 2); ?></p>
            <p><strong>Created On:</strong> <?php echo date('d M Y', strtotime($group['created_at'])); ?></p>
          </div>
          <!-- Group-specific Search Bar for Member Names -->
          <div class="group-search-bar">
            <input type="text" class="member-search-input" placeholder="Search members by name..." data-group-id="<?php echo $group['id']; ?>">
          </div>
          <?php if (isset($error)): ?>
            <div class="message error"><?php echo $error; ?></div>
          <?php elseif (isset($success)): ?>
            <div class="message success"><?php echo $success; ?></div>
          <?php endif; ?>
          <?php if (count($group['members']) > 0): ?>
            <div class="table-container">
              <table>
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>Total Updated Booster(<b style="color: yellow;">(UPTO DATE)</b>)</th>
                    <th>Booster Balance (<b style="color: red;">IGNORE</b>)</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($group['members'] as $member): ?>
                    <tr data-member-id="<?php echo $member['id']; ?>">
                      <td><?php echo htmlspecialchars($member['name']); ?> (Member ID: <?php echo $member['id']; ?>)</td>
                      <td><?php echo number_format($member['total_booster'], 2); ?></td>
                      <td><?php echo number_format($member['booster_balance'], 2); ?></td>
                      <td class="action-buttons">
                        <a href="?add_booster=<?php echo $member['id']; ?>&group_id=<?php echo $group['id']; ?>" class="add-booster-btn">Add Booster</a>
                        <a href="?edit_member=<?php echo $member['id']; ?>&group_id=<?php echo $group['id']; ?>" class="edit-booster-btn">View/Edit Booster</a>
                      </td>
                    </tr>
                    <?php if (!empty($member['booster_history'])): ?>
                      <tr class="booster-history" data-member-id="<?php echo $member['id']; ?>">
                        <td colspan="4">
                          <h3>Booster History</h3>
                          <div class="table-container">
                            <table>
                              <thead>
                                <tr>
                                  <th>Date</th>
                                  <th>Booster Paid</th>
                                  <th>Balance</th>
                                  <th>Actions</th>
                                </tr>
                              </thead>
                              <tbody>
                                <?php foreach ($member['booster_history'] as $history): ?>
                                  <tr>
                                    <td><?php echo htmlspecialchars($history['date']); ?></td>
                                    <td><?php echo number_format($history['booster_paid'], 2); ?></td>
                                    <td><?php echo number_format($history['booster_balance'], 2); ?></td>
                                    <td class="action-buttons">
                                      <a href="?edit_booster=<?php echo $history['id']; ?>&member_id=<?php echo $member['id']; ?>&group_id=<?php echo $group['id']; ?>" class="edit-booster-btn">Edit</a>
                                      <form method="POST" style="display:inline;">
                                        <input type="hidden" name="booster_id" value="<?php echo $history['id']; ?>">
                                        <input type="hidden" name="member_id" value="<?php echo $member['id']; ?>">
                                        <input type="hidden" name="group_id" value="<?php echo $group['id']; ?>">
                                        <button type="submit" name="delete_booster" class="delete-booster-btn" onclick="return confirm('Are you sure you want to delete this booster record?');">Delete</button>
                                      </form>
                                    </td>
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
          <!-- Withdrawal History -->
          <?php if (!empty($group['withdrawal_history'])): ?>
            <h3>Withdrawal History</h3>
            <div class="table-container">
              <table>
                <thead>
                  <tr>
                    <th>Member Name</th>
                    <th>Amount Withdrawn</th>
                    <th>Date</th>
                    <th>Created At</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($group['withdrawal_history'] as $withdrawal): ?>
                    <tr class="withdrawal-history" data-member-id="<?php echo $withdrawal['member_id']; ?>">
                      <td><?php echo htmlspecialchars($withdrawal['member_name']); ?> (ID: <?php echo $withdrawal['member_id']; ?>)</td>
                      <td><?php echo number_format($withdrawal['amount_withdrawn'], 2); ?></td>
                      <td><?php echo htmlspecialchars($withdrawal['date']); ?></td>
                      <td><?php echo htmlspecialchars($withdrawal['created_at']); ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="group-section">
        <p>No groups found. Register a group to get started.</p>
      </div>
    <?php endif; ?>

    <!-- Modal for Adding Booster -->
    <?php if ($add_member): ?>
      <div id="addBoosterModal" class="modal" style="display: flex;">
    <?php else: ?>
      <div id="addBoosterModal" class="modal">
    <?php endif; ?>
      <div class="modal-content">
        <span class="close">×</span>
        <h2>Add Booster for <?php echo htmlspecialchars($add_member['name'] ?? ''); ?></h2>
        <?php if (isset($error) && $add_member): ?>
          <div class="message error"><?php echo $error; ?></div>
        <?php elseif (isset($success) && $add_member): ?>
          <div class="message success"><?php echo $success; ?></div>
        <?php endif; ?>
        <form method="POST" action="">
          <input type="hidden" name="member_id" value="<?php echo $add_member_id; ?>">
          <input type="hidden" name="group_id" value="<?php echo $add_group_id; ?>">
          <div class="form-group">
            <label for="booster_amount">Booster Amount</label>
            <input type="number" name="booster_amount" id="booster_amount" step="0.01" min="0.01" required>
          </div>
          <div class="form-group">
            <label for="date">Date</label>
            <input type="date" name="date" id="date" required>
          </div>
          <button type="submit" name="add_booster">Add Booster</button>
        </form>
      </div>
    </div>

    <!-- Modal for Viewing/Editing Booster Records -->
    <?php if ($edit_member): ?>
      <div id="editBoosterModal" class="modal" style="display: flex;">
    <?php else: ?>
      <div id="editBoosterModal" class="modal">
    <?php endif; ?>
      <div class="modal-content">
        <span class="close">×</span>
        <h2>Booster Records for <?php echo htmlspecialchars($edit_member['name'] ?? ''); ?></h2>
        <?php
        $member_records = [];
        foreach ($group_data as $g) {
            foreach ($g['members'] as $m) {
                if ($m['id'] == $edit_member_id) {
                    $member_records = $m['booster_history'];
                    break 2;
                }
            }
        }
        ?>
        <?php if (count($member_records) > 0): ?>
          <div class="table-container">
            <table>
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Booster Paid</th>
                  <th>Balance</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($member_records as $record): ?>
                  <tr>
                    <td><?php echo htmlspecialchars($record['date']); ?></td>
                    <td><?php echo number_format($record['booster_paid'], 2); ?></td>
                    <td><?php echo number_format($record['booster_balance'], 2); ?></td>
                    <td class="action-buttons">
                      <a href="?edit_booster=<?php echo $record['id']; ?>&member_id=<?php echo $edit_member_id; ?>&group_id=<?php echo $edit_group_id; ?>" class="edit-booster-btn">Edit</a>
                      <form method="POST" style="display:inline;">
                        <input type="hidden" name="booster_id" value="<?php echo $record['id']; ?>">
                        <input type="hidden" name="member_id" value="<?php echo $edit_member_id; ?>">
                        <input type="hidden" name="group_id" value="<?php echo $edit_group_id; ?>">
                        <button type="submit" name="delete_booster" class="delete-booster-btn" onclick="return confirm('Are you sure you want to delete this booster record?');">Delete</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php else: ?>
          <p>No booster records found for this member.</p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Modal for Editing a Single Booster Record -->
    <?php if ($edit_record): ?>
      <div id="editSingleBoosterModal" class="modal" style="display: flex;">
    <?php else: ?>
      <div id="editSingleBoosterModal" class="modal">
    <?php endif; ?>
      <div class="modal-content">
        <span class="close">×</span>
        <h2>Edit Booster for <?php echo htmlspecialchars($edit_record['name'] ?? ''); ?></h2>
        <?php if (isset($error) && $edit_record): ?>
          <div class="message error"><?php echo $error; ?></div>
        <?php elseif (isset($success) && $edit_record): ?>
          <div class="message success"><?php echo $success; ?></div>
        <?php endif; ?>
        <form method="POST" action="">
          <input type="hidden" name="booster_id" value="<?php echo $edit_booster_id; ?>">
          <input type="hidden" name="member_id" value="<?php echo $edit_record_member_id; ?>">
          <input type="hidden" name="group_id" value="<?php echo $edit_record_group_id; ?>">
          <div class="form-group">
            <label for="booster_amount">Booster Amount</label>
            <input type="number" name="booster_amount" id="booster_amount" step="0.01" min="0.01" value="<?php echo htmlspecialchars($edit_record['booster_paid'] ?? ''); ?>" required>
          </div>
          <div class="form-group">
            <label for="date">Date</label>
            <input type="date" name="date" id="date" value="<?php echo htmlspecialchars($edit_record['date'] ?? ''); ?>" required>
          </div>
          <button type="submit" name="update_booster">Update Booster</button>
        </form>
      </div>
    </div>

    <!-- Modal for Withdrawing Boosters -->
    <div id="withdrawBoosterModal" class="modal">
      <div class="modal-content">
        <span class="close">×</span>
        <h2>Withdraw Boosters</h2>
        <?php if (isset($error)): ?>
          <div class="message error"><?php echo $error; ?></div>
        <?php elseif (isset($success)): ?>
          <div class="message success"><?php echo $success; ?></div>
        <?php endif; ?>
        <form method="POST" action="" id="withdrawBoosterForm">
          <div class="form-group">
            <label for="group_ids">Select More Than One Group</label>
            <select name="group_ids[]" id="group_ids" multiple required>
              <?php foreach ($groups as $group): ?>
                <option value="<?php echo $group['id']; ?>" <?php echo $group['id'] == $selected_group_id ? 'selected' : ''; ?>>
                  <?php echo htmlspecialchars($group['group_name']); ?> (ID: <?php echo $group['id']; ?>)
                </option>
              <?php endforeach; ?>
            </select>
            <small style="color: #666; font-size: 12px;">Hold Ctrl/Cmd to select multiple groups</small>
          </div>
          <div class="form-group" id="booster_amount_group">
            <label for="booster_amount">Booster Amount</label>
            <input type="number" name="booster_amount" id="booster_amount_withdraw" step="0.01" min="0.01" required>
            <button type="button" id="withdraw_all_btn">All Booster</button>
            <input type="hidden" name="withdraw_all" id="withdraw_all" value="0">
          </div>
          <div class="form-group">
            <label for="withdraw_date">Date</label>
            <input type="date" name="date" id="withdraw_date" required>
          </div>
          <button type="submit" name="withdraw_booster" id="withdraw_submit">Withdraw</button>
        </form>
      </div>
    </div>
  </div>

  <script>
    // Get modal elements
    const addModal = document.getElementById("addBoosterModal");
    const editModal = document.getElementById("editBoosterModal");
    const editSingleModal = document.getElementById("editSingleBoosterModal");
    const withdrawModal = document.getElementById("withdrawBoosterModal");
    const closes = document.getElementsByClassName("close");

    // Group search functionality
    const groups = <?php echo json_encode($groups); ?>;
    const groupBalances = <?php echo json_encode($group_balances); ?>;
    const searchInput = document.getElementById('groupSearch');
    const searchResults = document.getElementById('searchResults');
    const groupIdInput = document.getElementById('groupId');
    const groupSearchForm = document.getElementById('groupSearchForm');

    function populateDropdown(groupsToShow) {
      searchResults.innerHTML = '';
      // Add "All Groups" option
      const allGroupsDiv = document.createElement('div');
      allGroupsDiv.className = 'search-result-item all-groups';
      allGroupsDiv.innerHTML = '<i class="fas fa-users"></i> All Groups';
      allGroupsDiv.dataset.groupId = '0';
      if (groupIdInput.value == '0') {
        allGroupsDiv.classList.add('selected');
      }
      allGroupsDiv.addEventListener('click', function() {
        groupIdInput.value = '0';
        searchInput.value = 'All Groups';
        searchResults.style.display = 'none';
        groupSearchForm.submit();
      });
      searchResults.appendChild(allGroupsDiv);

      // Add filtered groups
      groupsToShow.forEach(group => {
        const div = document.createElement('div');
        div.className = 'search-result-item';
        div.textContent = `${group.group_name} (ID: ${group.id})`;
        div.dataset.groupId = group.id;
        if (group.id == groupIdInput.value) {
          div.classList.add('selected');
        }
        div.addEventListener('click', function() {
          groupIdInput.value = group.id;
          searchInput.value = `${group.group_name} (ID: ${group.id})`;
          searchResults.style.display = 'none';
          groupSearchForm.submit();
        });
        searchResults.appendChild(div);
      });
    }

    // Show all groups initially
    populateDropdown(groups);

    // Search functionality
    searchInput.addEventListener('input', function() {
      const query = this.value.toLowerCase();
      const filteredGroups = groups.filter(group => 
        group.group_name.toLowerCase().includes(query) || 
        group.id.toString().includes(query)
      );
      searchResults.style.display = filteredGroups.length > 0 || query === '' ? 'block' : 'none';
      populateDropdown(filteredGroups);
    });

    // Show dropdown when input is focused
    searchInput.addEventListener('focus', function() {
      searchResults.style.display = 'block';
      populateDropdown(groups);
    });

    // Hide dropdown when clicking outside
    document.addEventListener('click', function(e) {
      if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
        searchResults.style.display = 'none';
      }
    });

    // Close modals
    Array.from(closes).forEach(close => {
      close.addEventListener('click', function() {
        addModal.style.display = 'none';
        editModal.style.display = 'none';
        editSingleModal.style.display = 'none';
        withdrawModal.style.display = 'none';
        // Reset URL to remove modal parameters
        window.history.pushState({}, document.title, window.location.pathname + (groupIdInput.value ? `?group_id=${groupIdInput.value}` : ''));
      });
    });

    // Open withdraw modal
    document.getElementById('withdrawBoosterBtn').addEventListener('click', function() {
      withdrawModal.style.display = 'flex';
    });

    // Handle "All Booster" button
    document.getElementById('withdraw_all_btn').addEventListener('click', function() {
      const selectedGroups = Array.from(document.getElementById('group_ids').selectedOptions).map(option => option.value);
      let totalBalance = 0;
      selectedGroups.forEach(groupId => {
        totalBalance += parseFloat(groupBalances[groupId] || 0);
      });
      document.getElementById('booster_amount_withdraw').value = totalBalance.toFixed(2);
      document.getElementById('withdraw_all').value = '1';
      this.disabled = true;
    });

    // Enable/disable "All Booster" button based on group selection
    document.getElementById('group_ids').addEventListener('change', function() {
      const withdrawAllBtn = document.getElementById('withdraw_all_btn');
      withdrawAllBtn.disabled = this.selectedOptions.length === 0;
      document.getElementById('withdraw_all').value = '0';
      document.getElementById('booster_amount_withdraw').value = '';
    });

    // Member search functionality within groups
    document.querySelectorAll('.member-search-input').forEach(input => {
      input.addEventListener('input', function() {
        const query = this.value.toLowerCase();
        const groupId = this.dataset.groupId;
        const groupSection = document.querySelector(`.group-section[data-group-id="${groupId}"]`);
        const rows = groupSection.querySelectorAll('table tbody tr:not(.booster-history):not(.withdrawal-history)');

        rows.forEach(row => {
          const memberName = row.querySelector('td:first-child').textContent.toLowerCase();
          row.style.display = memberName.includes(query) || query === '' ? '' : 'none';
        });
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
        timeZone: 'Africa/Nairobi' // Set to EAT
      };
      calendarSpan.textContent = now.toLocaleString('en-US', options);
    };
    updateDateTime();
    setInterval(updateDateTime, 1000);
  </script>
</body>
</html>