<?php
session_start();

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

// Include the helper function for logging activities
include 'utils.php';

// Database connection
// Database connection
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

// Fetch user details for header
$user_id = $_SESSION['user_id'];
$sql = "SELECT profile_picture, full_name FROM users WHERE id = ?";
$stmt_profile = $conn->prepare($sql);
$stmt_profile->bind_param("i", $user_id);
$stmt_profile->execute();
$result = $stmt_profile->get_result();
$user = $result->fetch_assoc();
$stmt_profile->close();
$profile_picture = $user['profile_picture'] ? $user['profile_picture'] : 'https://via.placeholder.com/30';
$_SESSION['full_name'] = $user['full_name'];

// Handle logout
if (isset($_GET['logout']) && $_GET['logout'] == 'true') {
    logActivity($conn, $user_id, 'logout', "Admin logged out");
    session_destroy();
    header("Location: index.php");
    exit();
}

// Initialize filter variables
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '';
$group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;

// Build query for meetings
$sql = "SELECT nm.id, nm.meeting_date, nm.venue, nm.time, nm.created_at, g.group_name, u.full_name 
        FROM next_meeting nm 
        JOIN groups g ON nm.group_id = g.id 
        JOIN users u ON nm.user_id = u.id 
        WHERE 1=1";
$params = [];
$types = "";

if ($start_date) {
    $sql .= " AND nm.meeting_date >= ?";
    $params[] = $start_date;
    $types .= "s";
}
if ($end_date) {
    $sql .= " AND nm.meeting_date <= ?";
    $params[] = $end_date;
    $types .= "s";
}
if ($group_id) {
    $sql .= " AND nm.group_id = ?";
    $params[] = $group_id;
    $types .= "i";
}

$sql .= " ORDER BY nm.meeting_date DESC, nm.created_at DESC";
$stmt = $conn->prepare($sql);

if ($params) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();
$meetings = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get groups for filter dropdown
$sql = "SELECT id, group_name FROM groups ORDER BY group_name";
$groups_result = $conn->query($sql);
$groups = $groups_result->fetch_all(MYSQLI_ASSOC);

// Get all users for the change attendant dropdown
$sql = "SELECT id, full_name FROM users ORDER BY full_name";
$users_result = $conn->query($sql);
$users = $users_result->fetch_all(MYSQLI_ASSOC);

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Meetings - WEMA Empowerment Admin</title>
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
           固定: 4px;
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
        .sidebar ul li a.active {
            background: rgba(255,255,255,0.3);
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
            margin-bottom: 20px;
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
        .card {
            background: white;
            border-radius: 1rem;
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        .table-responsive {
            overflow-x: auto;
        }
        .table th, .table td {
            padding: 1rem;
            white-space: nowrap;
            border: 1px solid #e0e0e0;
        }
        .table th {
            background: #1a2a6c;
            color: white;
            font-weight: 600;
        }
        .table tr:nth-child(even) {
            background: #f8f9fa;
        }
        .filter-form {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            align-items: center;
        }
        .print-button {
            background: #3b82f6;
            transition: background 0.3s;
        }
        .print-button:hover {
            background: #1e40af;
        }
        @media print {
            @page {
                margin: 2cm;
            }
            body {
                background: white;
                margin: 0;
                padding: 0;
            }
            .sidebar, .header, .filter-form, .print-button, .change-attendant-col {
                display: none;
            }
            .main-content {
                margin-left: 0;
                padding: 0;
            }
            .card {
                box-shadow: none;
                border: none;
                width: 100%;
                margin: 0;
            }
            .table-responsive {
                overflow: visible;
            }
            .table {
                width: 100%;
                font-size: 14pt;
                border-collapse: collapse;
                margin: 0;
            }
            .table th, .table td {
                border: 1px solid #000;
                padding: 0.75rem;
                min-width: 140px;
            }
            .table th {
                background: #1a2a6c;
                color: white;
                font-size: 14pt;
            }
            .table td:empty::after {
                content: "____________________";
                color: #000;
                font-size: 14pt;
            }
            .print-header {
                display: block;
                text-align: center;
                font-size: 24pt;
                font-weight: bold;
                color: #1a2a6c;
                margin-bottom: 1.5cm;
                background: linear-gradient(90deg, #1a2a6c 0%, #4b6cb7 100%);
                padding: 1cm;
                border-radius: 8px;
                width: 100%;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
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
            .filter-form {
                flex-direction: column;
                align-items: stretch;
            }
            .filter-form > div {
                width: 100%;
            }
            .filter-form input, .filter-form select, .filter-form button {
                width: 100%;
            }
            .table th, .table td {
                padding: 0.75rem;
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
                padding: 15px;
            }
            .table th, .table td {
                font-size: 12px;
                padding: 0.5rem;
            }
        }
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            justify-content: center;
            align-items: center;
        }
        .modal-content {
            background: white;
            padding: 20px;
            border-radius: 8px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
        }
        .modal-content h2 {
            font-size: 1.5rem;
            margin-bottom: 1rem;
            color: #1a2a6c;
        }
        .modal-content select, .modal-content button {
            width: 100%;
            padding: 0.75rem;
            margin-bottom: 1rem;
            border-radius: 5px;
            border: 1px solid #e0e0e0;
        }
        .modal-content .btn-primary {
            background: #3b82f6;
            color: white;
            border: none;
        }
        .modal-content .btn-primary:hover {
            background: #1e40af;
        }
        .modal-content .btn-secondary {
            background: #e0e0e0;
            color: #333;
            border: none;
        }
        .modal-content .btn-secondary:hover {
            background: #d1d5db;
        }
        @media print {
            .modal, .change-attendant-btn {
                display: none;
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
            <li><a href="all_meetings.php" class="active"><i class="fas fa-calendar"></i> All Meetings</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
            <li><a href="admin_project_view.php"><i class="fas fa-eye"></i> View Projects</a></li>
            <li><a href="admin_settings.php"><i class="fas fa-cog"></i> Settings</a></li>
            <li><a href="userview.php"><i class="fas fa-cog"></i> Profile view</a></li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Print Header -->
        <div class="print-header hidden">WEMA EMPOWERMENT MEETING SCHEDULE</div>

        <!-- Header -->
        <div class="header">
            <h1>All Scheduled Meetings</h1>
            <div class="user-info">
                <i class="fas fa-calendar-alt"></i>
                <span><?php echo date('d M Y'); ?></span>
                <i class="fas fa-bell"></i>
                <a href="admin_settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
                <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                <span class="status">online</span>
                <a href="all_meetings.php?logout=true" class="logout">Logout</a>
            </div>
        </div>

        <!-- Meetings Content -->
        <div class="card">
            <div class="p-6">
                <div class="flex justify-between items-center mb-6">
                    <h2 class="text-xl font-bold text-indigo-900">Meetings List</h2>
                    <button onclick="window.print()" class="print-button text-white px-4 py-2 rounded-full">
                        <i class="fas fa-print mr-2"></i>Print Meetings
                    </button>
                </div>

                <!-- Filter Form -->
                <form method="GET" class="filter-form mb-6">
                    <div>
                        <label for="start_date" class="block text-sm font-medium text-gray-700">Start Date</label>
                        <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" class="mt-1 p-2 border rounded-md">
                    </div>
                    <div>
                        <label for="end_date" class="block text-sm font-medium text-gray-700">End Date</label>
                        <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" class="mt-1 p-2 border rounded-md">
                    </div>
                    <div>
                        <label for="group_id" class="block text-sm font-medium text-gray-700">Group</label>
                        <select id="group_id" name="group_id" class="mt-1 p-2 border rounded-md">
                            <option value="0">All Groups</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?php echo $group['id']; ?>" <?php echo $group_id == $group['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($group['group_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-md hover:bg-indigo-700">Filter</button>
                    <a href="all_meetings.php" class="bg-gray-300 text-gray-700 px-4 py-2 rounded-md hover:bg-gray-400">Clear</a>
                </form>

                <!-- Meetings Table -->
                <div class="table-responsive">
                    <table class="table w-full border-collapse">
                        <thead>
                            <tr>
                                <th class="text-left">Group Name</th>
                                <th class="text-left">Attendant</th>
                                <th class="text-left">Meeting Date</th>
                                <th class="text-left">Venue</th>
                                <th class="text-left">Time</th>
                                <th class="text-left">Created At</th>
                                <th class="text-left change-attendant-col">Change Attendant</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($meetings)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-gray-500 py-4">No meetings found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($meetings as $meeting): ?>
                                    <tr class="border-t hover:bg-gray-50">
                                        <td><?php echo htmlspecialchars($meeting['group_name']); ?></td>
                                        <td><?php echo htmlspecialchars($meeting['full_name']); ?></td>
                                        <td><?php 
                                            try {
                                                $date = new DateTime($meeting['meeting_date']);
                                                echo htmlspecialchars($date->format('l Y-m-d')); 
                                            } catch (Exception $e) {
                                                echo htmlspecialchars($meeting['meeting_date']);
                                            }
                                        ?></td>
                                        <td><?php echo htmlspecialchars($meeting['venue']) ?: '____________________'; ?></td>
                                        <td><?php echo htmlspecialchars($meeting['time']) ?: '____________________'; ?></td>
                                        <td><?php echo htmlspecialchars(date('Y-m-d H:i A', strtotime($meeting['created_at']))); ?></td>
                                        <td class="change-attendant-col">
                                            <button onclick="openModal(<?php echo $meeting['id']; ?>)" class="change-attendant-btn bg-indigo-600 text-white px-3 py-1 rounded-md hover:bg-indigo-700">
                                                Change
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Modal for Changing Attendant -->
        <div id="changeAttendantModal" class="modal">
            <div class="modal-content">
                <h2>Change Attendant</h2>
                <form id="changeAttendantForm" action="update_attendant.php" method="POST">
                    <input type="hidden" name="meeting_id" id="meeting_id">
                    <label for="new_attendant" class="block text-sm font-medium text-gray-700">Select New Attendant</label>
                    <select id="new_attendant" name="new_attendant" required>
                        <option value="">Select a user</option>
                        <?php foreach ($users as $user): ?>
                            <option value="<?php echo $user['id']; ?>">
                                <?php echo htmlspecialchars($user['full_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="flex gap-2">
                        <button type="submit" class="btn-primary">Update</button>
                        <button type="button" onclick="closeModal()" class="btn-secondary">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function openModal(meetingId) {
            document.getElementById('meeting_id').value = meetingId;
            document.getElementById('changeAttendantModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('changeAttendantModal').style.display = 'none';
            document.getElementById('changeAttendantForm').reset();
        }

        window.onclick = function(event) {
            const modal = document.getElementById('changeAttendantModal');
            if (event.target === modal) {
                closeModal();
            }
        }
    </script>
</body>
</html>