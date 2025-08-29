<?php
session_start();

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Redirect to login if not authenticated or not an admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    error_log("Session validation failed: user_id=" . ($_SESSION['user_id'] ?? 'unset') . ", role=" . ($_SESSION['role'] ?? 'unset'));
    header("Location: index.php");
    exit();
}

// Set UTC timezone
date_default_timezone_set('UTC');

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    die("Connection failed: " . $conn->connect_error);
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
    include 'utils.php'; // Include for logActivity
    logActivity($conn, $user_id, 'logout', "Admin logged out");
    session_destroy();
    header("Location: index.php");
    exit();
}

// Get current UTC time for header display
$current_utc_time = new DateTime('now', new DateTimeZone('UTC'));
$current_utc_display = $current_utc_time->format('d M Y h:i A');

// Function to generate and update OTPs for all users
function generateDailyOTPs($conn) {
    $current_time = gmdate('Y-m-d H:i:s');
    $expiry_time = gmdate('Y-m-d H:i:s', strtotime('+24 hours'));

    // Select all users with role 'user'
    $sql = "SELECT id FROM users WHERE role = 'user'";
    $result = $conn->query($sql);

    if ($result) {
        while ($user = $result->fetch_assoc()) {
            // Generate 5-digit OTP
            $otp = sprintf("%05d", mt_rand(0, 99999));

            // Update user's daily OTP and expiry
            $sql_update = "UPDATE users SET daily_otp = ?, otp_expiry = ? WHERE id = ?";
            $stmt = $conn->prepare($sql_update);
            if ($stmt) {
                $stmt->bind_param("ssi", $otp, $expiry_time, $user['id']);
                $stmt->execute();
                $stmt->close();
            } else {
                error_log("Failed to prepare statement for OTP update: " . $conn->error);
            }
        }
    } else {
        error_log("Error fetching users for OTP generation: " . $conn->error);
    }
}

// Check if OTPs need to be regenerated (e.g., first access of the day)
$sql = "SELECT COUNT(*) as count FROM users WHERE role = 'user' AND (otp_expiry IS NULL OR otp_expiry < ?)";
$stmt = $conn->prepare($sql);
$current_time = gmdate('Y-m-d H:i:s');
$stmt->bind_param("s", $current_time);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();

if ($row['count'] > 0) {
    generateDailyOTPs($conn);
}
$stmt->close();

// Fetch all users and their OTPs
$sql = "SELECT full_name, email, daily_otp, otp_expiry FROM users WHERE role = 'user'";
$result = $conn->query($sql);
if (!$result) {
    error_log("Error fetching users and OTPs: " . $conn->error);
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daily OTPs - WEMA Empowerment</title>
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
        .otp-container {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            margin-top: 20px;
            max-width: 800px;
        }
        .otp-container h2 {
            font-size: 22px;
            color: #1a2a6c;
            margin-bottom: 20px;
            font-weight: 600;
            text-align: center;
        }
        .otp-container table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .otp-container table th, .otp-container table td {
            padding: 12px;
            border: 1px solid #e0e0e0;
            text-align: left;
            font-size: 14px;
        }
        .otp-container table th {
            background: #1a2a6c;
            color: white;
            font-weight: 600;
        }
        .otp-container table tr:nth-child(even) {
            background: #f8f9fa;
        }
        .otp-container .button-group {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-top: 20px;
        }
        .otp-container .button {
            background: #3b82f6;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 25px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.3s;
        }
        .otp-container .button:hover {
            background: #1e40af;
        }
        .otp-container .logout-button {
            background: #6b7280;
        }
        .otp-container .logout-button:hover {
            background: #4b5563;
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
            .otp-container {
                padding: 20px;
            }
            .otp-container table th, .otp-container table td {
                padding: 10px;
                font-size: 12px;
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
            .otp-container {
                max-width: 100%;
            }
            .otp-container table {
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
            <h1>Daily OTPs</h1>
            <div class="user-info">
                <i class="fas fa-calendar-alt"></i>
                <span><?php echo htmlspecialchars($current_utc_display); ?></span>
                <i class="fas fa-bell"></i>
                <a href="admin_settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
                <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                <span class="status">online</span>
                <a href="daily_otp.php?logout=true" class="logout">Logout</a>
            </div>
        </div>

        <!-- OTP Table -->
        <div class="otp-container">
            <h2>Daily OTPs for Users</h2>
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Daily OTP</th>
                        <th>Expires At (UTC)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['email']); ?></td>
                                <td><?php echo htmlspecialchars($row['daily_otp'] ?? 'Not Generated'); ?></td>
                                <td><?php echo htmlspecialchars($row['otp_expiry'] ?? 'N/A'); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4">No users found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
            <div class="button-group">
                <a href="admin_dashboard.php" class="button">Back to Dashboard</a>
                <a href="daily_otp.php?logout=true" class="button logout-button">Logout</a>
            </div>
        </div>
    </div>
</body>
</html>
<?php
$conn->close();
?>