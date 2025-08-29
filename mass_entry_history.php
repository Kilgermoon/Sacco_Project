<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Log start of script
error_log("Starting mass_entry_history.php");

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
$dbname = "sacco";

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
    die("Failed to prepare profile query: " . $conn->error);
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

$conn->close();
error_log("Rendering HTML for mass_entry_history.php");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mass Entry History - Wema Empowerment</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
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
        .group-section table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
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
        }
        .group-section table tr:nth-child(even) {
            background: #f8f9fa;
        }
        .group-section table tfoot {
            background: #e8ecef;
            font-weight: 600;
        }
        .form-group {
            margin-bottom: 20px;
            display: flex;
            gap: 20px;
            align-items: flex-end;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #333;
        }
        .form-group select,
        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s;
        }
        .form-group select:focus,
        .form-group input:focus {
            outline: none;
            border-color: #1a2a6c;
            box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
        }
        .form-group input[type="date"] {
            cursor: pointer;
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
            .group-section table {
                font-size: 12px;
            }
            .group-section table th, .group-section table td {
                padding: 10px;
            }
            .form-group {
                flex-direction: column;
                align-items: stretch;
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
            .header {
                margin: 0 10px;
            }
            .content-wrapper {
                padding: 10px;
            }
            .group-section table {
                font-size: 10px;
            }
            .group-section table th, .group-section table td {
                padding: 8px;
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
            <li><a href="project.php"><i class="fas fa-project-diagram"></i> Projects</a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h1>Mass Entry History</h1>
            <div class="user-info">
                <i class="fas fa-calendar-alt"></i>
                <span><?php
                    $current_eat_time = new DateTime('now', new DateTimeZone('Africa/Nairobi'));
                    echo htmlspecialchars($current_eat_time->format('d M Y h:i A'));
                ?></span>
                <i class="fas fa-bell"></i>
                <a href="settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
                <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                <span class="status">online</span>
                <a href="mass_entry_history.php?logout=true" class="logout">Logout</a>
            </div>
        </div>

        <!-- Content Wrapper -->
        <div class="content-wrapper">
            <div class="group-section">
                <h2>Entry History</h2>
                <form id="filter-form">
                    <div class="form-group">
                        <div>
                            <label for="group_id">Filter by Group</label>
                            <select name="group_id" id="group_id">
                                <option value="">All Groups</option>
                                <?php foreach ($groups as $group): ?>
                                    <option value="<?php echo $group['id']; ?>">
                                        <?php echo htmlspecialchars($group['group_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="member_name">Filter by Member Name</label>
                            <input type="text" name="member_name" id="member_name" placeholder="Enter member name">
                        </div>
                        <div>
                            <label for="date">Select by Active Date</label>
                            <input type="date" name="date" id="date">
                        </div>
                    </div>
                </form>
                <table id="history-table">
                    <thead>
                        <tr>
                            <th>Group</th>
                            <th>Member</th>
                            <th>Savings Paid</th>
                            <th>Booster Paid</th>
                            <th>Short-Term Loan</th>
                            <th>Long-Term Loan</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody id="history-body">
                        <tr>
                            <td colspan="7">Select a group to view history.</td>
                        </tr>
                    </tbody>
                    <tfoot id="history-footer">
                        <tr>
                            <td colspan="2">Totals</td>
                            <td>0.00</td>
                            <td>0.00</td>
                            <td>0.00</td>
                            <td>0.00</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function() {
            function fetchHistory() {
                const groupId = $('#group_id').val();
                const memberName = $('#member_name').val();
                const date = $('#date').val();

                $.ajax({
                    url: 'fetch_mass_entry_history.php',
                    method: 'GET',
                    data: {
                        group_id: groupId,
                        member_name: memberName,
                        date: date
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.error) {
                            console.error('Error:', response.error);
                            $('#history-body').html('<tr><td colspan="7">Error loading history.</td></tr>');
                            $('#history-footer').html('<tr><td colspan="2">Totals</td><td>0.00</td><td>0.00</td><td>0.00</td><td>0.00</td><td></td></tr>');
                            return;
                        }

                        const history = response.history;
                        const totals = response.totals;

                        if (history.length > 0) {
                            let html = '';
                            history.forEach(entry => {
                                html += `
                                    <tr>
                                        <td>${entry.group_name}</td>
                                        <td>${entry.member_name}</td>
                                        <td>${parseFloat(entry.savings_paid).toFixed(2)}</td>
                                        <td>${parseFloat(entry.booster_paid).toFixed(2)}</td>
                                        <td>${parseFloat(entry.short_term_loan).toFixed(2)}</td>
                                        <td>${parseFloat(entry.long_term_loan).toFixed(2)}</td>
                                        <td>${entry.created_at}</td>
                                    </tr>`;
                            });
                            $('#history-body').html(html);
                            $('#history-footer').html(`
                                <tr>
                                    <td colspan="2">Totals</td>
                                    <td>${parseFloat(totals.savings_paid).toFixed(2)}</td>
                                    <td>${parseFloat(totals.booster_paid).toFixed(2)}</td>
                                    <td>${parseFloat(totals.short_term_loan).toFixed(2)}</td>
                                    <td>${parseFloat(totals.long_term_loan).toFixed(2)}</td>
                                    <td></td>
                                </tr>
                            `);
                        } else {
                            $('#history-body').html('<tr><td colspan="7">No history found.</td></tr>');
                            $('#history-footer').html('<tr><td colspan="2">Totals</td><td>0.00</td><td>0.00</td><td>0.00</td><td>0.00</td><td></td></tr>');
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('AJAX error:', status, error);
                        $('#history-body').html('<tr><td colspan="7">Error loading history.</td></tr>');
                        $('#history-footer').html('<tr><td colspan="2">Totals</td><td>0.00</td><td>0.00</td><td>0.00</td><td>0.00</td><td></td></tr>');
                    }
                });
            }

            // Trigger fetch on input changes
            $('#group_id, #date, #member_name').on('change input', function() {
                fetchHistory();
            });

            // Initial fetch if group is pre-selected
            if ($('#group_id').val()) {
                fetchHistory();
            }
        });
    </script>
</body>
</html>