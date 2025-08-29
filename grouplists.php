<?php
session_start();

// Session timeout (30 minutes)
$timeout_duration = 1800;
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > $timeout_duration)) {
    session_unset();
    session_destroy();
    header("Location: index.php?timeout=1");
    exit();
}
$_SESSION['LAST_ACTIVITY'] = time();

// CSRF Token generation
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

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

try {
    $conn = new mysqli($servername, $username, $password, $dbname);
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    $conn->set_charset("utf8mb4");
} catch (Exception $e) {
    error_log($e->getMessage());
    die("System error. Please try again later.");
}

// Initialize message variables
$error = isset($_SESSION['error']) ? $_SESSION['error'] : null;
$success = isset($_SESSION['success']) ? $_SESSION['success'] : null;
unset($_SESSION['error'], $_SESSION['success']);

// Fetch profile picture
$user_id = (int)$_SESSION['user_id'];
try {
    $sql = "SELECT profile_picture, full_name FROM users WHERE id = ?";
    $stmt_profile = $conn->prepare($sql);
    $stmt_profile->bind_param("i", $user_id);
    $stmt_profile->execute();
    $result = $stmt_profile->get_result();
    $user = $result->fetch_assoc();
    $stmt_profile->close();
    
    $profile_picture = $user['profile_picture'] ? htmlspecialchars($user['profile_picture'], ENT_QUOTES, 'UTF-8') : 'https://via.placeholder.com/40';
    $_SESSION['full_name'] = htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8');
} catch (Exception $e) {
    error_log($e->getMessage());
    $error = "Failed to fetch user profile.";
}

// Handle group search
$group_search = isset($_GET['group_search']) ? trim($_GET['group_search']) : '';
$group_search_param = "%" . $conn->real_escape_string($group_search) . "%";

// Function to recalculate savings balances
function recalculateSavingsBalances($conn, $member_id) {
    try {
        $sql = "SELECT id, savings_paid, withdrawal_fines FROM savings_paid WHERE member_id = ? ORDER BY date ASC";
        $stmt_savings = $conn->prepare($sql);
        $stmt_savings->bind_param("i", $member_id);
        $stmt_savings->execute();
        $savings_result = $stmt_savings->get_result();
        $savings = $savings_result->fetch_all(MYSQLI_ASSOC);
        $stmt_savings->close();

        $running_balance = 0.00;
        foreach ($savings as $saving) {
            $running_balance += round($saving['savings_paid'] - $saving['withdrawal_fines'], 2);
            $running_balance = round($running_balance, 2);
            $sql = "UPDATE savings_paid SET savings_balance = ? WHERE id = ?";
            $stmt_update = $conn->prepare($sql);
            $stmt_update->bind_param("di", $running_balance, $saving['id']);
            $stmt_update->execute();
            $stmt_update->close();
        }

        $sql = "SELECT COALESCE(SUM(savings_paid - withdrawal_fines), 0) as total_balance, 
                       COALESCE((SELECT savings_balance FROM savings_paid WHERE member_id = ? ORDER BY date DESC LIMIT 1), 0) as last_balance 
                FROM savings_paid WHERE member_id = ?";
        $stmt_verify = $conn->prepare($sql);
        $stmt_verify->bind_param("ii", $member_id, $member_id);
        $stmt_verify->execute();
        $result = $stmt_verify->get_result();
        $balance_check = $result->fetch_assoc();
        $stmt_verify->close();

        if (abs($balance_check['total_balance'] - $balance_check['last_balance']) > 0.01) {
            error_log("Balance mismatch for member_id $member_id: total_balance={$balance_check['total_balance']}, last_balance={$balance_check['last_balance']}");
        }
    } catch (Exception $e) {
        error_log($e->getMessage());
        throw new Exception("Failed to recalculate savings balances.");
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "Invalid CSRF token.";
        header("Location: grouplists.php");
        exit();
    }

    $conn->begin_transaction();
    try {
        if (isset($_POST['delete_member'])) {
            $member_id = (int)$_POST['member_id'];
            $group_id = (int)$_POST['group_id'];

            $sql = "SELECT id FROM groups WHERE id = ? AND created_by = ?";
            $stmt_verify = $conn->prepare($sql);
            $stmt_verify->bind_param("ii", $group_id, $user_id);
            $stmt_verify->execute();
            if ($stmt_verify->get_result()->num_rows === 0) {
                throw new Exception("Unauthorized group access.");
            }
            $stmt_verify->close();

            $sql = "DELETE FROM savings_paid WHERE member_id = ?";
            $stmt_savings = $conn->prepare($sql);
            $stmt_savings->bind_param("i", $member_id);
            $stmt_savings->execute();
            $stmt_savings->close();

            $sql = "DELETE FROM members WHERE id = ? AND group_id = ?";
            $stmt_delete = $conn->prepare($sql);
            $stmt_delete->bind_param("ii", $member_id, $group_id);
            $stmt_delete->execute();
            $stmt_delete->close();

            $conn->commit();
            $_SESSION['success'] = "Member and all associated data deleted successfully!";
            header("Location: grouplists.php?group_id=$group_id&group_search=" . urlencode($group_search));
            exit();
        }

        if (isset($_POST['delete_savings'])) {
            $savings_id = (int)$_POST['savings_id'];
            $member_id = (int)$_POST['member_id'];
            $group_id = (int)$_POST['group_id'];

            $sql = "SELECT id FROM groups WHERE id = ? AND created_by = ?";
            $stmt_verify = $conn->prepare($sql);
            $stmt_verify->bind_param("ii", $group_id, $user_id);
            $stmt_verify->execute();
            if ($stmt_verify->get_result()->num_rows === 0) {
                throw new Exception("Unauthorized group access.");
            }
            $stmt_verify->close();

            $sql = "DELETE FROM savings_paid WHERE id = ? AND member_id = ?";
            $stmt_delete = $conn->prepare($sql);
            $stmt_delete->bind_param("ii", $savings_id, $member_id);
            $stmt_delete->execute();
            $stmt_delete->close();

            recalculateSavingsBalances($conn, $member_id);

            $conn->commit();
            $_SESSION['success'] = "Savings record deleted successfully!";
            header("Location: grouplists.php?group_id=$group_id&group_search=" . urlencode($group_search) . "&add_savings=$member_id");
            exit();
        }

        if (isset($_POST['edit_member'])) {
            $member_id = (int)$_POST['member_id'];
            $group_id = (int)$_POST['group_id'];
            $member_no = (int)$_POST['member_no'];
            $name = trim($_POST['name']);
            $id_no = trim($_POST['id_no']);
            $contact = trim($_POST['contact']);
            $next_of_kin = trim($_POST['next_of_kin']);
            $savings_adjustment = (float)$_POST['savings_adjustment'];
            $withdrawal_adjustment = (float)$_POST['withdrawal_adjustment'];

            if (empty($name) || empty($id_no) || empty($contact) || empty($next_of_kin)) {
                throw new Exception("All personal details fields are required!");
            }
            if ($member_no <= 0) {
                throw new Exception("Member ID/No must be a positive number!");
            }
            if (!preg_match('/^\d{7,10}$/', $id_no)) {
                throw new Exception("ID number must be 7-10 digits!");
            }
            if (!preg_match('/^\+?\d{10,12}$/', $contact)) {
                throw new Exception("Contact must be a valid phone number (10-12 digits)!");
            }

            $sql = "SELECT id FROM groups WHERE id = ? AND created_by = ?";
            $stmt_verify = $conn->prepare($sql);
            $stmt_verify->bind_param("ii", $group_id, $user_id);
            $stmt_verify->execute();
            if ($stmt_verify->get_result()->num_rows === 0) {
                throw new Exception("Unauthorized group access.");
            }
            $stmt_verify->close();

            $sql = "SELECT id FROM members WHERE id_no = ? AND id != ?";
            $stmt_check_id = $conn->prepare($sql);
            $stmt_check_id->bind_param("si", $id_no, $member_id);
            $stmt_check_id->execute();
            if ($stmt_check_id->get_result()->num_rows > 0) {
                throw new Exception("ID number already exists!");
            }
            $stmt_check_id->close();

            $sql = "SELECT member_id FROM member_numbers WHERE group_id = ? AND member_no = ? AND member_id != ?";
            $stmt_check_no = $conn->prepare($sql);
            $stmt_check_no->bind_param("iii", $group_id, $member_no, $member_id);
            $stmt_check_no->execute();
            if ($stmt_check_no->get_result()->num_rows > 0) {
                throw new Exception("Member ID/No $member_no is already used in this group!");
            }
            $stmt_check_no->close();

            $sql = "UPDATE members SET name = ?, id_no = ?, contact = ?, next_of_kin = ? WHERE id = ? AND group_id = ?";
            $stmt_update = $conn->prepare($sql);
            $stmt_update->bind_param("ssssii", $name, $id_no, $contact, $next_of_kin, $member_id, $group_id);
            $stmt_update->execute();
            $stmt_update->close();

            $sql = "UPDATE member_numbers SET member_no = ? WHERE member_id = ? AND group_id = ?";
            $stmt_update_no = $conn->prepare($sql);
            $stmt_update_no->bind_param("iii", $member_no, $member_id, $group_id);
            $stmt_update_no->execute();
            $stmt_update_no->close();

            $sql = "SELECT COALESCE(SUM(savings_paid), 0) as total_savings, 
                           COALESCE(SUM(withdrawal_fines), 0) as total_fines,
                           COALESCE(SUM(savings_paid - withdrawal_fines), 0) as savings_balance
                    FROM savings_paid WHERE member_id = ?";
            $stmt_totals = $conn->prepare($sql);
            $stmt_totals->bind_param("i", $member_id);
            $stmt_totals->execute();
            $result = $stmt_totals->get_result();
            $totals = $result->fetch_assoc();
            $stmt_totals->close();

            $new_savings_total = $totals['total_savings'] + $savings_adjustment;
            $new_withdrawal_total = $totals['total_fines'] + $withdrawal_adjustment;

            if ($new_savings_total < 0 || $new_withdrawal_total < 0) {
                throw new Exception("Adjustments would result in negative savings or withdrawal totals!");
            }

            if ($savings_adjustment != 0 || $withdrawal_adjustment != 0) {
                $savings_paid = max(0, $savings_adjustment);
                $withdrawal_fines = max(0, $withdrawal_adjustment);
                $new_balance = round($totals['savings_balance'] + $savings_adjustment - $withdrawal_adjustment, 2);

                $sql = "INSERT INTO savings_paid (member_id, date, savings_paid, withdrawal_fines, savings_balance) 
                        VALUES (?, NOW(), ?, ?, ?)";
                $stmt_insert = $conn->prepare($sql);
                $stmt_insert->bind_param("iddd", $member_id, $savings_paid, $withdrawal_fines, $new_balance);
                $stmt_insert->execute();
                $stmt_insert->close();

                recalculateSavingsBalances($conn, $member_id);
            }

            $conn->commit();
            $_SESSION['success'] = "Member details and savings updated successfully!";
            header("Location: grouplists.php?group_id=$group_id&group_search=" . urlencode($group_search));
            exit();
        }

        if (isset($_POST['edit_savings'])) {
            $savings_id = (int)$_POST['savings_id'];
            $member_id = (int)$_POST['member_id'];
            $group_id = (int)$_POST['group_id'];
            $savings_paid = (float)$_POST['savings_paid'];
            $withdrawal_fines = (float)$_POST['withdrawal_fines'];

            if ($savings_paid < 0 || $withdrawal_fines < 0) {
                throw new Exception("Savings and withdrawal amounts cannot be negative!");
            }
            if ($withdrawal_fines > $savings_paid) {
                throw new Exception("Withdrawal/Fines cannot exceed Savings Paid for this record!");
            }

            $sql = "SELECT id FROM groups WHERE id = ? AND created_by = ?";
            $stmt_verify = $conn->prepare($sql);
            $stmt_verify->bind_param("ii", $group_id, $user_id);
            $stmt_verify->execute();
            if ($stmt_verify->get_result()->num_rows === 0) {
                throw new Exception("Unauthorized group access.");
            }
            $stmt_verify->close();

            $sql = "UPDATE savings_paid SET savings_paid = ?, withdrawal_fines = ? WHERE id = ? AND member_id = ?";
            $stmt_update = $conn->prepare($sql);
            $stmt_update->bind_param("ddii", $savings_paid, $withdrawal_fines, $savings_id, $member_id);
            $stmt_update->execute();
            $stmt_update->close();

            recalculateSavingsBalances($conn, $member_id);

            $conn->commit();
            $_SESSION['success'] = "Savings record updated successfully!";
            header("Location: grouplists.php?group_id=$group_id&group_search=" . urlencode($group_search) . "&add_savings=$member_id");
            exit();
        }

        if (isset($_POST['add_savings'])) {
            $member_id = (int)$_POST['member_id'];
            $group_id = (int)$_POST['group_id'];
            $date = trim($_POST['date']);
            $savings_paid = (float)$_POST['savings_paid'];
            $withdrawal_fines = (float)$_POST['withdrawal_fines'];

            if (empty($date)) {
                throw new Exception("Date is required!");
            }
            if ($savings_paid < 0 || $withdrawal_fines < 0) {
                throw new Exception("Savings and withdrawal amounts cannot be negative!");
            }
            if ($withdrawal_fines > $savings_paid) {
                throw new Exception("Withdrawal/Fines cannot exceed Savings Paid for this record!");
            }

            $sql = "SELECT COALESCE(SUM(savings_paid - withdrawal_fines), 0) as total_balance, 
                           COALESCE((SELECT savings_balance FROM savings_paid WHERE member_id = ? ORDER BY date DESC LIMIT 1), 0) as last_balance 
                    FROM savings_paid WHERE member_id = ?";
            $stmt_precheck = $conn->prepare($sql);
            $stmt_precheck->bind_param("ii", $member_id, $member_id);
            $stmt_precheck->execute();
            $result = $stmt_precheck->get_result();
            $precheck = $result->fetch_assoc();
            $stmt_precheck->close();
            if (abs($precheck['total_balance'] - $precheck['last_balance']) > 0.01) {
                error_log("Pre-add balance mismatch for member_id $member_id: total_balance={$precheck['total_balance']}, last_balance={$precheck['last_balance']}");
                recalculateSavingsBalances($conn, $member_id);
            }

            $sql = "SELECT COALESCE(SUM(savings_paid - withdrawal_fines), 0) as savings_balance 
                    FROM savings_paid WHERE member_id = ?";
            $stmt_balance = $conn->prepare($sql);
            $stmt_balance->bind_param("i", $member_id);
            $stmt_balance->execute();
            $result = $stmt_balance->get_result();
            $current_balance = $result->fetch_assoc()['savings_balance'];
            $stmt_balance->close();

            $new_balance = round($current_balance + $savings_paid - $withdrawal_fines, 2);

            $sql = "INSERT INTO savings_paid (member_id, date, savings_paid, withdrawal_fines, savings_balance) 
                    VALUES (?, ?, ?, ?, ?)";
            $stmt_insert = $conn->prepare($sql);
            $stmt_insert->bind_param("isddd", $member_id, $date, $savings_paid, $withdrawal_fines, $new_balance);
            $stmt_insert->execute();
            $stmt_insert->close();

            recalculateSavingsBalances($conn, $member_id);

            $conn->commit();
            $_SESSION['success'] = "Savings record added successfully!";
            header("Location: grouplists.php?group_id=$group_id&group_search=" . urlencode($group_search) . "&add_savings=$member_id");
            exit();
        }
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error'] = $e->getMessage();
        header("Location: grouplists.php?group_id=" . (isset($group_id) ? $group_id : 0) . "&group_search=" . urlencode($group_search));
        exit();
    }
}

// Fetch all groups
try {
    $sql = "SELECT id, group_name, created_at FROM groups WHERE created_by = ? ORDER BY group_name";
    if (!empty($group_search)) {
        $sql .= " AND group_name LIKE ?";
    }
    $stmt_groups = $conn->prepare($sql);
    if (!empty($group_search)) {
        $stmt_groups->bind_param("is", $user_id, $group_search_param);
    } else {
        $stmt_groups->bind_param("i", $user_id);
    }
    $stmt_groups->execute();
    $groups_result = $stmt_groups->get_result();
    $groups = $groups_result->fetch_all(MYSQLI_ASSOC);
    $stmt_groups->close();
} catch (Exception $e) {
    error_log($e->getMessage());
    $error = "Failed to fetch groups.";
}

// Fetch members for selected group
$selected_group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : (count($groups) > 0 ? $groups[0]['id'] : 0);
$member_search = isset($_GET['member_search']) ? trim($_GET['member_search']) : '';
$member_search_param = "%" . $conn->real_escape_string($member_search) . "%";
$members = [];
$selected_group = null;
$selected_member_id = isset($_GET['add_savings']) ? (int)$_GET['add_savings'] : 0;

if ($selected_group_id > 0) {
    try {
        $sql = "SELECT id, group_name, created_at FROM groups WHERE id = ? AND created_by = ?";
        $stmt_group_verify = $conn->prepare($sql);
        $stmt_group_verify->bind_param("ii", $selected_group_id, $user_id);
        $stmt_group_verify->execute();
        $result = $stmt_group_verify->get_result();
        if ($result->num_rows > 0) {
            $selected_group = $result->fetch_assoc();

            $sql = "SELECT m.*, mn.member_no, 
                           COALESCE(SUM(sp.savings_paid), 0) as total_savings_paid, 
                           COALESCE(SUM(sp.withdrawal_fines), 0) as total_withdrawal_fines, 
                           COALESCE(SUM(sp.savings_paid - sp.withdrawal_fines), 0) as savings_balance 
                    FROM members m 
                    LEFT JOIN member_numbers mn ON m.id = mn.member_id AND m.group_id = mn.group_id 
                    LEFT JOIN savings_paid sp ON m.id = sp.member_id 
                    WHERE m.group_id = ?";
            if (!empty($member_search)) {
                $sql .= " AND (m.name LIKE ? OR m.id_no LIKE ? OR m.contact LIKE ? OR m.next_of_kin LIKE ? OR mn.member_no LIKE ?)";
            }
            $sql .= " GROUP BY m.id, mn.member_no ORDER BY mn.member_no ASC";
            $stmt_members = $conn->prepare($sql);
            if (!empty($member_search)) {
                $stmt_members->bind_param("isssss", $selected_group_id, $member_search_param, $member_search_param, $member_search_param, $member_search_param, $member_search_param);
            } else {
                $stmt_members->bind_param("i", $selected_group_id);
            }
            $stmt_members->execute();
            $members_result = $stmt_members->get_result();
            $members = $members_result->fetch_all(MYSQLI_ASSOC);
            $stmt_members->close();

            $sql = "SELECT COUNT(*) as total_members FROM members WHERE group_id = ?";
            $stmt_members_count = $conn->prepare($sql);
            $stmt_members_count->bind_param("i", $selected_group_id);
            $stmt_members_count->execute();
            $result = $stmt_members_count->get_result();
            $selected_group['total_members'] = $result->fetch_assoc()['total_members'];
            $stmt_members_count->close();

            $sql = "SELECT COALESCE(SUM(sp.savings_paid), 0) as total_savings, 
                           COALESCE(SUM(sp.withdrawal_fines), 0) as total_fines 
                    FROM savings_paid sp 
                    JOIN members m ON sp.member_id = m.id 
                    WHERE m.group_id = ?";
            $stmt_group_totals = $conn->prepare($sql);
            $stmt_group_totals->bind_param("i", $selected_group_id);
            $stmt_group_totals->execute();
            $result = $stmt_group_totals->get_result();
            $totals = $result->fetch_assoc();
            $selected_group['total_savings'] = $totals['total_savings'];
            $selected_group['total_fines'] = $totals['total_fines'];
            $stmt_group_totals->close();
        } else {
            $error = "Selected group does not exist or does not belong to you.";
            $selected_group_id = 0;
        }
        $stmt_group_verify->close();
    } catch (Exception $e) {
        error_log($e->getMessage());
        $error = "Failed to fetch group details.";
    }
}

// Handle savings form display
$selected_member = null;
$savings_records = [];
$current_balance = 0.00;
if ($selected_member_id > 0 && $selected_group_id > 0) {
    try {
        $sql = "SELECT name FROM members WHERE id = ? AND group_id = ?";
        $stmt_member_details = $conn->prepare($sql);
        $stmt_member_details->bind_param("ii", $selected_member_id, $selected_group_id);
        $stmt_member_details->execute();
        $result = $stmt_member_details->get_result();
        $selected_member = $result->num_rows > 0 ? $result->fetch_assoc() : null;
        $stmt_member_details->close();

        if ($selected_member) {
            $sql = "SELECT id, date, savings_paid, withdrawal_fines, savings_balance 
                    FROM savings_paid 
                    WHERE member_id = ? 
                    ORDER BY date DESC";
            $stmt_savings = $conn->prepare($sql);
            $stmt_savings->bind_param("i", $selected_member_id);
            $stmt_savings->execute();
            $savings_result = $stmt_savings->get_result();
            $savings_records = $savings_result->fetch_all(MYSQLI_ASSOC);
            $stmt_savings->close();

            $sql = "SELECT COALESCE(SUM(savings_paid - withdrawal_fines), 0) as savings_balance 
                    FROM savings_paid WHERE member_id = ?";
            $stmt_balance = $conn->prepare($sql);
            $stmt_balance->bind_param("i", $selected_member_id);
            $stmt_balance->execute();
            $result = $stmt_balance->get_result();
            $current_balance = $result->fetch_assoc()['savings_balance'];
            $stmt_balance->close();
        }
    } catch (Exception $e) {
        error_log($e->getMessage());
        $error = "Failed to fetch member savings details.";
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="robots" content="noindex, nofollow">
    <title>Group Lists</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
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

    <div class="main-content">
        <div class="header">
            <h1>Group Lists</h1>
            <div class="user-info">
                <i class="fas fa-calendar-alt"></i>
                <span><?php echo date('d M Y'); ?></span>
                <i class="fas fa-bell"></i>
                <a href="settings.php"><img src="<?php echo $profile_picture; ?>" alt="Profile"></a>
                <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="status">online</span>
                <a href="dashboard.php?logout=true" class="logout">Logout</a>
            </div>
        </div>

        <div class="group-section">
            <h2>Select Group</h2>
            <div class="search-form">
                <div class="search-input-container">
                    <input type="text" id="group-search" placeholder="Search groups..." value="<?php echo htmlspecialchars($group_search, ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="button" id="group-search-btn" aria-label="Search groups"><i class="fas fa-search"></i></button>
                </div>
                <select id="group-select" name="group_id">
                    <option value="0">Select a group</option>
                    <?php foreach ($groups as $group): ?>
                        <option value="<?php echo $group['id']; ?>" <?php echo $group['id'] == $selected_group_id ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($group['group_name'], ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (count($groups) == 0): ?>
                <p>No groups found. Register a group to get started.</p>
            <?php endif; ?>
        </div>
<!-- SPLIT POINT: Continuation from first half -->

        <script>
            // Real-time group search
            const groupSearch = document.getElementById("group-search");
            const groupSelect = document.getElementById("group-select");
            const groupSearchBtn = document.getElementById("group-search-btn");

            if (groupSearch && groupSelect) {
                groupSearch.addEventListener("input", function() {
                    const filter = this.value.toLowerCase();
                    const options = groupSelect.querySelectorAll("option");
                    options.forEach(option => {
                        if (option.value === "0") return;
                        const text = option.textContent.toLowerCase();
                        option.style.display = text.includes(filter) ? "" : "none";
                    });
                });
            }

            if (groupSelect) {
                groupSelect.addEventListener("change", function() {
                    const groupId = this.value;
                    const url = new URL(window.location);
                    url.searchParams.set("group_id", groupId);
                    url.searchParams.delete("member_search");
                    url.searchParams.delete("add_savings");
                    window.location.href = url.toString();
                });
            }

            if (groupSearchBtn && groupSelect) {
                groupSearchBtn.addEventListener("click", function() {
                    const options = groupSelect.querySelectorAll("option");
                    let firstVisibleGroupId = null;
                    for (const option of options) {
                        if (option.value !== "0" && option.style.display !== "none") {
                            firstVisibleGroupId = option.value;
                            break;
                        }
                    }
                    if (firstVisibleGroupId) {
                        const url = new URL(window.location);
                        url.searchParams.set("group_id", firstVisibleGroupId);
                        url.searchParams.delete("member_search");
                        url.searchParams.delete("add_savings");
                        url.searchParams.set("group_search", groupSearch.value);
                        window.location.href = url.toString();
                    } else {
                        alert("No matching groups found.");
                    }
                });
            }
        </script>

        <?php if ($selected_group_id > 0 && $selected_group): ?>
            <div class="group-section">
                <h2>Members in <?php echo htmlspecialchars($selected_group['group_name'], ENT_QUOTES, 'UTF-8'); ?></h2>
                <div class="group-details">
                    <p><strong>Total Members:</strong> <?php echo $selected_group['total_members']; ?></p>
                    <p><strong>Total Savings:</strong> <?php echo number_format($selected_group['total_savings'], 2); ?></p>
                    <p><strong>Total Withdrawal/Fines:</strong> <?php echo number_format($selected_group['total_fines'], 2); ?></p>
                    <p><strong>Created On:</strong> <?php echo date('d M Y', strtotime($selected_group['created_at'])); ?></p>
                </div>
                <div class="search-form">
                    <input type="text" id="member-search" placeholder="Search members..." value="<?php echo htmlspecialchars($member_search, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <?php if ($error): ?>
                    <div class="message error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="message success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <?php if (count($members) > 0): ?>
                    <div class="table-container">
                        <table id="member-table">
                            <thead>
                                <tr>
                                    <th>Member ID/No</th>
                                    <th>Name</th>
                                    <th>ID Number</th>
                                    <th>Contact</th>
                                    <th>Next of Kin</th>
                                    <th>Reg Fee</th>
                                    <th>Book Fee</th>
                                    <th>Total Savings Paid</th>
                                    <th>Total Withdrawal/Fines</th>
                                    <th>Savings Balance</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($members as $member): ?>
                                    <tr class="member-row">
                                        <td><?php echo htmlspecialchars($member['member_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars($member['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars($member['id_no'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars($member['contact'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars($member['next_of_kin'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo number_format($member['reg_fee'], 2); ?></td>
                                        <td><?php echo number_format($member['book_fee'], 2); ?></td>
                                        <td><?php echo number_format($member['total_savings_paid'], 2); ?></td>
                                        <td><?php echo number_format($member['total_withdrawal_fines'], 2); ?></td>
                                        <td><?php echo number_format($member['savings_balance'], 2); ?></td>
                                        <td class="action-buttons">
                                            <a href="?group_id=<?php echo $selected_group_id; ?>&group_search=<?php echo urlencode($group_search); ?>&member_search=<?php echo urlencode($member_search); ?>&add_savings=<?php echo $member['id']; ?>" class="add-btn">Add Savings</a>
                                            <a href="#" class="view-btn" 
                                               data-member-id="<?php echo $member['id']; ?>" 
                                               data-member-no="<?php echo htmlspecialchars($member['member_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>" 
                                               data-name="<?php echo htmlspecialchars($member['name'], ENT_QUOTES, 'UTF-8'); ?>" 
                                               data-id-no="<?php echo htmlspecialchars($member['id_no'], ENT_QUOTES, 'UTF-8'); ?>" 
                                               data-contact="<?php echo htmlspecialchars($member['contact'], ENT_QUOTES, 'UTF-8'); ?>" 
                                               data-next-of-kin="<?php echo htmlspecialchars($member['next_of_kin'], ENT_QUOTES, 'UTF-8'); ?>" 
                                               data-reg-fee="<?php echo number_format($member['reg_fee'], 2); ?>" 
                                               data-book-fee="<?php echo number_format($member['book_fee'], 2); ?>" 
                                               data-total-savings="<?php echo number_format($member['total_savings_paid'], 2); ?>" 
                                               data-total-withdrawals="<?php echo number_format($member['total_withdrawal_fines'], 2); ?>" 
                                               data-savings-balance="<?php echo number_format($member['savings_balance'], 2); ?>">View</a>
                                            <a href="#" class="edit-btn" 
                                               data-member-id="<?php echo $member['id']; ?>" 
                                               data-group-id="<?php echo $selected_group_id; ?>" 
                                               data-member-no="<?php echo htmlspecialchars($member['member_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>" 
                                               data-name="<?php echo htmlspecialchars($member['name'], ENT_QUOTES, 'UTF-8'); ?>" 
                                               data-id-no="<?php echo htmlspecialchars($member['id_no'], ENT_QUOTES, 'UTF-8'); ?>" 
                                               data-contact="<?php echo htmlspecialchars($member['contact'], ENT_QUOTES, 'UTF-8'); ?>" 
                                               data-next-of-kin="<?php echo htmlspecialchars($member['next_of_kin'], ENT_QUOTES, 'UTF-8'); ?>" 
                                               data-total-savings="<?php echo number_format($member['total_savings_paid'], 2); ?>" 
                                               data-total-withdrawals="<?php echo number_format($member['total_withdrawal_fines'], 2); ?>" 
                                               data-savings-balance="<?php echo number_format($member['savings_balance'], 2); ?>">Edit</a>
                                            <form method="POST" action="" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this member and all their data? This action cannot be undone.');">
                                                <input type="hidden" name="member_id" value="<?php echo $member['id']; ?>">
                                                <input type="hidden" name="group_id" value="<?php echo $selected_group_id; ?>">
                                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                                <button type="submit" name="delete_member" class="delete-btn">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p>No members found in this group.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($selected_member_id > 0 && $selected_member): ?>
            <div id="savingsModal" class="modal" style="display: flex;">
        <?php else: ?>
            <div id="savingsModal" class="modal">
        <?php endif; ?>
            <div class="modal-content">
                <span class="close savings-close" aria-label="Close">×</span>
                <h2>Add Savings for <?php echo htmlspecialchars($selected_member['name'], ENT_QUOTES, 'UTF-8'); ?></h2>
                <?php if ($error): ?>
                    <div class="message error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="message success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <form method="POST" action="" id="add-savings-form">
                    <input type="hidden" name="member_id" value="<?php echo $selected_member_id; ?>">
                    <input type="hidden" name="group_id" value="<?php echo $selected_group_id; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="form-group">
                        <label for="date">Date</label>
                        <input type="date" name="date" id="date" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="savings_paid">Savings Paid</label>
                        <input type="number" name="savings_paid" id="savings_paid" step="0.01" min="0" value="0.00" required>
                    </div>
                    <div class="form-group">
                        <label for="withdrawal_fines">Withdrawal/Fines</label>
                        <input type="number" name="withdrawal_fines" id="withdrawal_fines" step="0.01" min="0" value="0.00" required>
                    </div>
                    <div class="form-group">
                        <label for="savings_balance">New Balance (Preview)</label>
                        <input type="number" id="savings_balance" value="<?php echo number_format($current_balance, 2); ?>" step="0.01" readonly>
                    </div>
                    <button type="submit" name="add_savings">Add Savings</button>
                </form>
                <?php if (count($savings_records) > 0): ?>
                    <h3 style="margin-top: 20px;">Savings History</h3>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Savings Paid</th>
                                    <th>Withdrawal/Fines</th>
                                    <th>Balance</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($savings_records as $record): ?>
                                    <tr>
                                        <td><?php echo date('d M Y', strtotime($record['date'])); ?></td>
                                        <td><?php echo number_format($record['savings_paid'], 2); ?></td>
                                        <td><?php echo number_format($record['withdrawal_fines'], 2); ?></td>
                                        <td><?php echo number_format($record['savings_balance'], 2); ?></td>
                                        <td class="action-buttons">
                                            <a href="#" class="edit-btn savings-edit-btn"
                                               data-savings-id="<?php echo $record['id']; ?>"
                                               data-member-id="<?php echo $selected_member_id; ?>"
                                               data-group-id="<?php echo $selected_group_id; ?>"
                                               data-savings-paid="<?php echo number_format($record['savings_paid'], 2); ?>"
                                               data-withdrawal-fines="<?php echo number_format($record['withdrawal_fines'], 2); ?>">Edit</a>
                                            <form method="POST" action="" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this savings record? This will update the member\'s balance.');">
                                                <input type="hidden" name="savings_id" value="<?php echo $record['id']; ?>">
                                                <input type="hidden" name="member_id" value="<?php echo $selected_member_id; ?>">
                                                <input type="hidden" name="group_id" value="<?php echo $selected_group_id; ?>">
                                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                                <button type="submit" name="delete_savings" class="delete-btn">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div id="memberDetailsModal" class="modal">
            <div class="modal-content">
                <span class="close" aria-label="Close">×</span>
                <h2>Member Details</h2>
                <div class="detail-group">
                    <label>Member ID/No:</label>
                    <span id="modal-member-no"></span>
                </div>
                <div class="detail-group">
                    <label>Name:</label>
                    <span id="modal-name"></span>
                </div>
                <div class="detail-group">
                    <label>ID Number:</label>
                    <span id="modal-id-no"></span>
                </div>
                <div class="detail-group">
                    <label>Contact:</label>
                    <span id="modal-contact"></span>
                </div>
                <div class="detail-group">
                    <label>Next of Kin:</label>
                    <span id="modal-next-of-kin"></span>
                </div>
                <div class="detail-group">
                    <label>Registration Fee:</label>
                    <span id="modal-reg-fee"></span>
                </div>
                <div class="detail-group">
                    <label>Book Fee:</label>
                    <span id="modal-book-fee"></span>
                </div>
                <div class="detail-group">
                    <label>Total Savings Paid:</label>
                    <span id="modal-total-savings"></span>
                </div>
                <div class="detail-group">
                    <label>Total Withdrawal/Fines:</label>
                    <span id="modal-total-withdrawals"></span>
                </div>
                <div class="detail-group">
                    <label>Savings Balance:</label>
                    <span id="modal-savings-balance"></span>
                </div>
            </div>
        </div>

        <div id="editMemberModal" class="modal">
            <div class="modal-content">
                <span class="close" aria-label="Close">×</span>
                <h2>Edit Member</h2>
                <?php if ($error): ?>
                    <div class="message error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="message success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <form method="POST" action="" id="edit-member-form">
                    <input type="hidden" name="member_id" id="edit-member-id">
                    <input type="hidden" name="group_id" id="edit-group-id">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="form-group">
                        <label for="edit-member-no">Member ID/No</label>
                        <input type="number" name="member_no" id="edit-member-no" min="1" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-name">Name</label>
                        <input type="text" name="name" id="edit-name" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-id-no">ID Number</label>
                        <input type="text" name="id_no" id="edit-id-no" pattern="\d{7,10}" title="ID number must be 7-10 digits" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-contact">Contact</label>
                        <input type="text" name="contact" id="edit-contact" pattern="\+?\d{10,12}" title="Contact must be 10-12 digits" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-next-of-kin">Next of Kin</label>
                        <input type="text" name="next_of_kin" id="edit-next-of-kin" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-savings-adjustment">Savings Adjustment (+ to add, - to remove)</label>
                        <input type="number" name="savings_adjustment" id="edit-savings-adjustment" step="0.01" value="0.00" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-withdrawal-adjustment">Withdrawal/Fines Adjustment (+ to add, - to remove)</label>
                        <input type="number" name="withdrawal_adjustment" id="edit-withdrawal-adjustment" step="0.01" value="0.00" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-savings-balance">New Balance (Preview)</label>
                        <input type="number" id="edit-savings-balance" step="0.01" readonly>
                    </div>
                    <button type="submit" name="edit_member">Update Member</button>
                </form>
            </div>
        </div>

        <div id="editSavingsModal" class="modal">
            <div class="modal-content">
                <span class="close" aria-label="Close">×</span>
                <h2>Edit Savings Record</h2>
                <?php if ($error): ?>
                    <div class="message error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="message success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <form method="POST" action="" id="edit-savings-form">
                    <input type="hidden" name="savings_id" id="edit-savings-id">
                    <input type="hidden" name="member_id" id="edit-savings-member-id">
                    <input type="hidden" name="group_id" id="edit-savings-group-id">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="form-group">
                        <label for="edit-savings-paid">Savings Paid</label>
                        <input type="number" name="savings_paid" id="edit-savings-paid" step="0.01" min="0" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-savings-withdrawal-fines">Withdrawal/Fines</label>
                        <input type="number" name="withdrawal_fines" id="edit-savings-withdrawal-fines" step="0.01" min="0" required>
                    </div>
                    <button type="submit" name="edit_savings">Update Savings</button>
                </form>
            </div>
        </div>
    </div>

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
            padding: 20px;
            position: fixed;
            height: 100%;
            box-shadow: 2px 0 5px rgba(0,0,0,0.1);
            display: flex;
            flex-direction: column;
        }
        .sidebar h2 {
            font-size: 24px;
            margin-bottom: 20px;
            text-align: center;
        }
        .sidebar ul {
            list-style: none;
            flex: 1;
            overflow-y: auto;
        }
        .sidebar ul li {
            margin: 10px 0;
        }
        .sidebar ul li a {
            color: white;
            text-decoration: none;
            display: flex;
            align-items: center;
            padding: 10px;
            border-radius: 4px;
            transition: background 0.3s;
        }
        .sidebar ul li a i {
            margin-right: 10px;
        }
        .sidebar ul li a:hover {
            background: rgba(255,255,255,0.2);
        }
        .main-content {
            margin-left: 250px;
            flex: 1;
            padding: 80px 20px 20px;
            background: #f0f2f5;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(90deg, #1a2a6c 0%, #4b6cb7 100%);
            color: white;
            padding: 15px 20px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            position: fixed;
            top: 0;
            left: 250px;
            right: 0;
            z-index: 1000;
        }
        .header h1 {
            font-size: 22px;
            font-weight: 600;
        }
        .header .user-info {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .header .user-info img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            border: 2px solid white;
        }
        .header .user-info .status {
            background: #ff4d4d;
            padding: 5px 10px;
            border-radius: 12px;
            font-size: 12px;
        }
        .header .user-info .user-name {
            font-size: 14px;
        }
        .header .user-info .logout {
            color: #ff4d4d;
            text-decoration: none;
            font-size: 12px;
            padding: 5px 10px;
        }
        .header .user-info .logout:hover {
            background: rgba(255,77,77,0.2);
            border-radius: 4px;
        }
        .header .user-info i {
            font-size: 16px;
            cursor: pointer;
        }
        .header .user-info i:hover {
            color: #b3c7ff;
        }
        .group-section {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            max-width: 1200px;
            margin: 20px auto;
        }
        .group-section h2 {
            font-size: 20px;
            color: #333;
            margin-bottom: 15px;
        }
        .group-details {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 15px;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 4px;
        }
        .group-details p {
            font-size: 14px;
            color: #555;
        }
        .group-details p strong {
            color: #333;
        }
        .search-form {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-bottom: 15px;
        }
        .search-input-container {
            display: flex;
            gap: 5px;
            max-width: 300px;
        }
        .search-input-container input {
            flex: 1;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }
        .search-input-container button {
            padding: 8px;
            background: #1a2a6c;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            transition: background 0.3s;
        }
        .search-input-container button:hover {
            background: #4b6cb7;
        }
        .search-form input[type="text"],
        .search-form select {
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
            width: 100%;
            max-width: 300px;
        }
        .search-form input[type="text"]:focus,
        .search-form select:focus {
            outline: none;
            border-color: #1a2a6c;
        }
        .search-form select {
            background: white;
            cursor: pointer;
        }
        .table-container {
            max-height: 400px;
            overflow-y: auto;
            overflow-x: auto;
        }
        .group-section table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .group-section table th,
        .group-section table td {
            padding: 10px;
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
            box-shadow: 0 2px 2px -1px rgba(0,0,0,0.4);
        }
        .group-section table td {
            white-space: nowrap;
        }
        .group-section table tr:nth-child(even) {
            background: #f8f9fa;
        }
        .group-section .action-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
        }
        .group-section .action-buttons a,
        .group-section .action-buttons button {
            padding: 6px 10px;
            border-radius: 4px;
            font-size: 12px;
            text-decoration: none;
            transition: background 0.3s;
            cursor: pointer;
            border: none;
        }
        .group-section .action-buttons a.add-btn {
            background: #1a2a6c;
            color: white;
        }
        .group-section .action-buttons a.add-btn:hover {
            background: #4b6cb7;
        }
        .group-section .action-buttons a.view-btn {
            background: #007bff;
            color: white;
        }
        .group-section .action-buttons a.view-btn:hover {
            background: #0056b3;
        }
        .group-section .action-buttons a.edit-btn {
            background: #28a745;
            color: white;
        }
        .group-section .action-buttons a.edit-btn:hover {
            background: #218838;
        }
        .group-section .action-buttons button.delete-btn {
            background: #dc3545;
            color: white;
        }
        .group-section .action-buttons button.delete-btn:hover {
            background: #c82333;
        }
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            justify-content: center;
            align-items: center;
        }
        .modal-content {
            background: white;
            padding: 20px;
            border-radius: 8px;
            max-width: 500px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
        }
        .modal-content h2 {
            font-size: 18px;
            color: #333;
            margin-bottom: 15px;
        }
        .modal-content .close {
            float: right;
            font-size: 20px;
            cursor: pointer;
            color: #ff4d4d;
        }
        .modal-content .close:hover {
            color: #cc0000;
        }
        .modal-content .form-group {
            margin-bottom: 15px;
        }
        .modal-content .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #333;
        }
        .modal-content .form-group input {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }
        .modal-content .form-group input:focus {
            outline: none;
            border-color: #1a2a6c;
        }
        .modal-content .form-group input[readonly] {
            background: #f8f9fa;
            cursor: not-allowed;
        }
        .modal-content button {
            width: 100%;
            padding: 10px;
            border: none;
            border-radius: 4px;
            background: #1a2a6c;
            color: white;
            font-size: 14px;
            cursor: pointer;
            transition: background 0.3s;
        }
        .modal-content button:hover {
            background: #4b6cb7;
        }
        .modal-content .detail-group {
            margin-bottom: 10px;
        }
        .modal-content .detail-group label {
            font-weight: bold;
            display: inline-block;
            width: 120px;
        }
        .message {
            text-align: center;
            margin-bottom: 15px;
            padding: 10px;
            border-radius: 4px;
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
        @media (max-width: 768px) {
            .sidebar {
                width: 200px;
            }
            .main-content {
                margin-left: 200px;
                padding: 70px 15px 15px;
            }
            .header {
                left: 200px;
                padding: 10px 15px;
            }
            .header .user-info {
                flex-wrap: wrap;
                gap: 5px;
            }
            .group-section table th,
            .group-section table td {
                padding: 8px;
                font-size: 12px;
            }
            .search-form input[type="text"],
            .search-form select {
                max-width: 250px;
            }
            .search-input-container {
                max-width: 250px;
            }
            .group-details {
                flex-direction: column;
                gap: 10px;
            }
            .group-section .action-buttons {
                flex-direction: column;
                gap: 5px;
            }
            .table-container {
                max-height: 300px;
            }
        }
        @media (max-width: 480px) {
            .sidebar {
                width: 100%;
                position: static;
            }
            .main-content {
                margin-left: 0;
                padding: 60px 10px 10px;
            }
            .header {
                left: 0;
                padding: 10px;
            }
            .group-section table th,
            .group-section table td {
                padding: 6px;
                font-size: 10px;
            }
            .search-form input[type="text"],
            .search-form select {
                max-width: 100%;
            }
            .search-input-container {
                max-width: 100%;
            }
            .modal-content {
                padding: 15px;
            }
            .table-container {
                max-height: 250px;
            }
        }
    </style>

    <script>
        // Modal references
        const memberDetailsModal = document.getElementById("memberDetailsModal");
        const editMemberModal = document.getElementById("editMemberModal");
        const savingsModal = document.getElementById("savingsModal");
        const editSavingsModal = document.getElementById("editSavingsModal");

        const memberDetailsClose = memberDetailsModal ? memberDetailsModal.querySelector(".close") : null;
        const editMemberClose = editMemberModal ? editMemberModal.querySelector(".close") : null;
        const savingsClose = savingsModal ? savingsModal.querySelector(".savings-close") : null;
        const editSavingsClose = editSavingsModal ? editSavingsModal.querySelector(".close") : null;

        const modalMemberNo = document.getElementById("modal-member-no");
        const modalName = document.getElementById("modal-name");
        const modalIdNo = document.getElementById("modal-id-no");
        const modalContact = document.getElementById("modal-contact");
        const modalNextOfKin = document.getElementById("modal-next-of-kin");
        const modalRegFee = document.getElementById("modal-reg-fee");
        const modalBookFee = document.getElementById("modal-book-fee");
        const modalTotalSavings = document.getElementById("modal-total-savings");
        const modalTotalWithdrawals = document.getElementById("modal-total-withdrawals");
        const modalSavingsBalance = document.getElementById("modal-savings-balance");

        const editMemberId = document.getElementById("edit-member-id");
        const editGroupId = document.getElementById("edit-group-id");
        const editMemberNo = document.getElementById("edit-member-no");
        const editName = document.getElementById("edit-name");
        const editIdNo = document.getElementById("edit-id-no");
        const editContact = document.getElementById("edit-contact");
        const editNextOfKin = document.getElementById("edit-next-of-kin");
        const editSavingsAdjustment = document.getElementById("edit-savings-adjustment");
        const editWithdrawalAdjustment = document.getElementById("edit-withdrawal-adjustment");
        const editSavingsBalance = document.getElementById("edit-savings-balance");

        const editSavingsId = document.getElementById("edit-savings-id");
        const editSavingsMemberId = document.getElementById("edit-savings-member-id");
        const editSavingsGroupId = document.getElementById("edit-savings-group-id");
        const editSavingsPaid = document.getElementById("edit-savings-paid");
        const editSavingsWithdrawalFines = document.getElementById("edit-savings-withdrawal-fines");

        // Close modals
        function closeSavingsModal() {
            if (savingsModal) {
                savingsModal.style.display = 'none';
                // Remove add_savings from URL to prevent reopening
                const url = new URL(window.location.href);
                url.searchParams.delete("add_savings");
                window.history.replaceState({}, '', url);
            }
        }

        if (memberDetailsClose) {
            memberDetailsClose.addEventListener("click", function() {
                memberDetailsModal.style.display = "none";
            });
        }

        if (editMemberClose) {
            editMemberClose.addEventListener("click", function() {
                editMemberModal.style.display = "none";
            });
        }

        if (savingsClose) {
            savingsClose.addEventListener("click", closeSavingsModal);
        }

        if (editSavingsClose) {
            editSavingsClose.addEventListener("click", function() {
                editSavingsModal.style.display = "none";
            });
        }

        // Close modals on outside click
        window.addEventListener("click", function(event) {
            if (event.target === memberDetailsModal) {
                memberDetailsModal.style.display = "none";
            }
            if (event.target === editMemberModal) {
                editMemberModal.style.display = "none";
            }
            if (event.target === savingsModal) {
                closeSavingsModal();
            }
            if (event.target === editSavingsModal) {
                editSavingsModal.style.display = "none";
            }
        });

        // Real-time member search
        const memberSearch = document.getElementById("member-search");
        const memberTable = document.getElementById("member-table");
        if (memberSearch && memberTable) {
            memberSearch.addEventListener("input", function() {
                const filter = this.value.toLowerCase();
                const rows = memberTable.querySelectorAll(".member-row");
                rows.forEach(row => {
                    const cells = row.querySelectorAll("td");
                    let match = false;
                    for (let i = 0; i < cells.length - 1; i++) {
                        if (cells[i].textContent.toLowerCase().includes(filter)) {
                            match = true;
                            break;
                        }
                    }
                    row.style.display = match ? "" : "none";
                });
            });
        }

        // Real-time balance calculation for add savings
        const addSavingsForm = document.getElementById("add-savings-form");
        const savingsPaidInput = document.getElementById("savings_paid");
        const withdrawalFinesInput = document.getElementById("withdrawal_fines");
        const savingsBalanceInput = document.getElementById("savings_balance");
        const currentBalance = <?php echo json_encode($current_balance); ?>;

        function updateAddSavingsBalance() {
            if (savingsPaidInput && withdrawalFinesInput && savingsBalanceInput) {
                const savingsPaid = parseFloat(savingsPaidInput.value) || 0;
                const withdrawalFines = parseFloat(withdrawalFinesInput.value) || 0;
                savingsBalanceInput.value = (currentBalance + savingsPaid - withdrawalFines).toFixed(2);
            }
        }

        if (savingsPaidInput && withdrawalFinesInput && savingsBalanceInput) {
            savingsPaidInput.addEventListener("input", updateAddSavingsBalance);
            withdrawalFinesInput.addEventListener("input", updateAddSavingsBalance);
        }

        // Real-time balance calculation for edit member
        function updateEditMemberBalance(button) {
            if (editSavingsAdjustment && editWithdrawalAdjustment && editSavingsBalance) {
                const savingsAdjustment = parseFloat(editSavingsAdjustment.value) || 0;
                const withdrawalAdjustment = parseFloat(editWithdrawalAdjustment.value) || 0;
                const currentBalance = parseFloat(button.getAttribute("data-savings-balance").replace(/,/g, '')) || 0;
                editSavingsBalance.value = (currentBalance + savingsAdjustment - withdrawalAdjustment).toFixed(2);
            }
        }

        // View button handlers
        const viewButtons = document.querySelectorAll(".view-btn");
        viewButtons.forEach(btn => {
            btn.addEventListener("click", function(e) {
                e.preventDefault();
                if (modalMemberNo && modalName && modalIdNo && modalContact && modalNextOfKin && modalRegFee && modalBookFee && modalTotalSavings && modalTotalWithdrawals && modalSavingsBalance) {
                    modalMemberNo.textContent = this.getAttribute("data-member-no");
                    modalName.textContent = this.getAttribute("data-name");
                    modalIdNo.textContent = this.getAttribute("data-id-no");
                    modalContact.textContent = this.getAttribute("data-contact");
                    modalNextOfKin.textContent = this.getAttribute("data-next-of-kin");
                    modalRegFee.textContent = this.getAttribute("data-reg-fee");
                    modalBookFee.textContent = this.getAttribute("data-book-fee");
                    modalTotalSavings.textContent = this.getAttribute("data-total-savings");
                    modalTotalWithdrawals.textContent = this.getAttribute("data-total-withdrawals");
                    modalSavingsBalance.textContent = this.getAttribute("data-savings-balance");
                    memberDetailsModal.style.display = "flex";
                }
            });
        });

        // Edit member button handlers
        const editButtons = document.querySelectorAll(".edit-btn:not(.savings-edit-btn)");
        editButtons.forEach(btn => {
            btn.addEventListener("click", function(e) {
                e.preventDefault();
                if (editMemberId && editGroupId && editMemberNo && editName && editIdNo && editContact && editNextOfKin && editSavingsAdjustment && editWithdrawalAdjustment && editSavingsBalance) {
                    editMemberId.value = this.getAttribute("data-member-id");
                    editGroupId.value = this.getAttribute("data-group-id");
                    editMemberNo.value = this.getAttribute("data-member-no");
                    editName.value = this.getAttribute("data-name");
                    editIdNo.value = this.getAttribute("data-id-no");
                    editContact.value = this.getAttribute("data-contact");
                    editNextOfKin.value = this.getAttribute("data-next-of-kin");
                    editSavingsAdjustment.value = "0.00";
                    editWithdrawalAdjustment.value = "0.00";
                    editSavingsBalance.value = this.getAttribute("data-savings-balance").replace(/,/g, '');
                    editMemberModal.style.display = "flex";

                    const handler = () => updateEditMemberBalance(this);
                    editSavingsAdjustment.addEventListener("input", handler);
                    editWithdrawalAdjustment.addEventListener("input", handler);
                    updateEditMemberBalance(this);

                    editMemberClose.addEventListener("click", function cleanup() {
                        editSavingsAdjustment.removeEventListener("input", handler);
                        editWithdrawalAdjustment.removeEventListener("input", handler);
                        editMemberClose.removeEventListener("click", cleanup);
                    }, { once: true });
                }
            });
        });

        // Savings edit button handlers
        const savingsEditButtons = document.querySelectorAll(".savings-edit-btn");
        savingsEditButtons.forEach(btn => {
            btn.addEventListener("click", function(e) {
                e.preventDefault();
                if (editSavingsId && editSavingsMemberId && editSavingsGroupId && editSavingsPaid && editSavingsWithdrawalFines) {
                    editSavingsId.value = this.getAttribute("data-savings-id");
                    editSavingsMemberId.value = this.getAttribute("data-member-id");
                    editSavingsGroupId.value = this.getAttribute("data-group-id");
                    editSavingsPaid.value = parseFloat(this.getAttribute("data-savings-paid").replace(/,/g, '')).toFixed(2);
                    editSavingsWithdrawalFines.value = parseFloat(this.getAttribute("data-withdrawal-fines").replace(/,/g, '')).toFixed(2);
                    editSavingsModal.style.display = "flex";
                }
            });
        });

        // Edit member form validation
        const editMemberForm = document.getElementById("edit-member-form");
        if (editMemberForm) {
            editMemberForm.addEventListener("submit", function(e) {
                const idNo = editIdNo.value;
                const contact = editContact.value;
                const memberNo = parseInt(editMemberNo.value);
                const savingsAdjustment = parseFloat(editSavingsAdjustment.value) || 0;
                const withdrawalAdjustment = parseFloat(editWithdrawalAdjustment.value) || 0;

                if (!/^\d{7,10}$/.test(idNo)) {
                    e.preventDefault();
                    alert("ID number must be 7-10 digits!");
                    return;
                }
                if (!/^\+?\d{10,12}$/.test(contact)) {
                    e.preventDefault();
                    alert("Contact must be a valid phone number (10-12 digits)!");
                    return;
                }
                if (isNaN(memberNo) || memberNo <= 0) {
                    e.preventDefault();
                    alert("Member ID/No must be a positive number!");
                    return;
                }
                if (isNaN(savingsAdjustment) || isNaN(withdrawalAdjustment)) {
                    e.preventDefault();
                    alert("Savings and withdrawal adjustments must be valid numbers!");
                    return;
                }
            });
        }

        // Edit savings form validation
        const editSavingsForm = document.getElementById("edit-savings-form");
        if (editSavingsForm) {
            editSavingsForm.addEventListener("submit", function(e) {
                const savingsPaid = parseFloat(editSavingsPaid.value) || 0;
                const withdrawalFines = parseFloat(editSavingsWithdrawalFines.value) || 0;

                if (savingsPaid < 0 || withdrawalFines < 0) {
                    e.preventDefault();
                    alert("Savings and withdrawal amounts cannot be negative!");
                    return;
                }
                if (withdrawalFines > savingsPaid) {
                    e.preventDefault();
                    alert("Withdrawal/Fines cannot exceed Savings Paid!");
                    return;
                }
            });
        }

        // Add savings form validation
        if (addSavingsForm) {
            addSavingsForm.addEventListener("submit", function(e) {
                const savingsPaid = parseFloat(savingsPaidInput.value) || 0;
                const withdrawalFines = parseFloat(withdrawalFinesInput.value) || 0;

                if (savingsPaid < 0 || withdrawalFines < 0) {
                    e.preventDefault();
                    alert("Savings and withdrawal amounts cannot be negative!");
                    return;
                }
                if (withdrawalFines > savingsPaid) {
                    e.preventDefault();
                    alert("Withdrawal/Fines cannot exceed Savings Paid!");
                    return;
                }
            });
        }
    </script>
</body>
</html>