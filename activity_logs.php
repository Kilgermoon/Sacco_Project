<?php
session_start();

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

include 'log_activity.php';

// Database connection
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

// Fetch activity logs
$sql = "SELECT * FROM activity_logs ORDER BY timestamp DESC";
$logs_result = $conn->query($sql);
$logs = $logs_result->fetch_all(MYSQLI_ASSOC);

// Fetch profile picture for header
$user_id = $_SESSION['user_id'];
$sql = "SELECT profile_picture FROM users WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$profile_picture = $user['profile_picture'] ? $user['profile_picture'] : 'https://via.placeholder.com/30';

$conn->close();

// Log page visit
logActivity($_SESSION['user_id'], $_SESSION['full_name'], "Visited Page", "Activity Logs", "Accessed the activity logs page");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Logs</title>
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
        .logs-table {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            max-width: 1000px;
            margin: 30px auto;
        }
        .logs-table h2 {
            font-size: 22px;
            color: #333;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .logs-table table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        .logs-table table th, .logs-table table td {
            padding: 15px;
            border: 1px solid #e0e0e0;
            text-align: left;
            font-size: 14px;
        }
        .logs-table table th {
            background: #1a2a6c;
            color: white;
            font-weight: 600;
        }
        .logs-table table tr:nth-child(even) {
            background: #f8f9fa;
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
            .logs-table table {
                font-size: 12px;
            }
            .logs-table table th, .logs-table table td {
                padding: 10px;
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
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <h2>WEMA EMPOWERMENT</h2>
        <ul>
            <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Admin Dashboard</a></li>
            <li><a href="signup.php"><i class="fas fa-user-plus"></i> Register New User</a></li>
            <li><a href="manage_users.php"><i class="fas fa-user-cog"></i> Manage Users</a></li>
            <li><a href="manage_sections.php"><i class="fas fa-lock"></i> Manage Sections</a></li>
            <li><a href="activity_logs.php"><i class="fas fa-history"></i> Activity Logs</a></li>
            <li><a href="registergroup.php"><i class="fas fa-users"></i> Groups</a></li>
            <li><a href="grouplists.php"><i class="fas fa-list"></i> Group Lists</a></li>
            <li><a href="booster.php"><i class="fas fa-rocket"></i> Booster</a></li>
            <li><a href="shorttermloans.php"><i class="fas fa-money-bill-wave"></i> Short-Term Loans</a></li>
            <li><a href="longtermloans.php"><i class="fas fa-hand-holding-usd"></i> Long-Term Loans</a></li>
            <li><a href="loan_payments.php"><i class="fas fa-credit-card"></i> Loan Payments</a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h1>Activity Logs</h1>
            <div class="user-info">
                <i class="fas fa-calendar-alt"></i>
                <span></span>
                <i class="fas fa-bell"></i>
                <a href="settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
                <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                <span class="status">online</span>
                <a href="admin_dashboard.php?logout=true" class="logout">Logout</a>
            </div>
        </div>

        <!-- Logs Table -->
        <div class="logs-table">
            <h2>Activity Logs</h2>
            <?php if (count($logs) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>User ID</th>
                            <th>User Name</th>
                            <th>Action</th>
                            <th>Component</th>
                            <th>Details</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($log['user_id']); ?></td>
                                <td><?php echo htmlspecialchars($log['user_name']); ?></td>
                                <td><?php echo htmlspecialchars($log['action']); ?></td>
                                <td><?php echo htmlspecialchars($log['component']); ?></td>
                                <td><?php echo htmlspecialchars($log['details']); ?></td>
                                <td><?php echo htmlspecialchars($log['timestamp']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No activity logs found.</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>