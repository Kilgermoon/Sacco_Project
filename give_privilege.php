<?php
session_start();

// Check if user is logged in and has admin role
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

include 'utils.php';
require 'vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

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

// Fetch user details
$user_id = $_SESSION['user_id'];
$sql = "SELECT full_name, profile_picture, super_admin FROM users WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

$full_name = $user['full_name'];
$profile_picture = $user['profile_picture'] ? $user['profile_picture'] : 'https://via.placeholder.com/30';
$is_super_admin = $user['super_admin'];

// Handle logout
if (isset($_GET['logout']) && $_GET['logout'] == 'true') {
    session_destroy();
    header("Location: index.php");
    exit();
}

// Fetch non-admin users for the admin role dropdown
$sql = "SELECT id, full_name, email FROM users WHERE role != 'admin'";
$users_result = $conn->query($sql);
$users = [];
while ($row = $users_result->fetch_assoc()) {
    $users[] = $row;
}

// Fetch admin users for the list and super admin assignment
$sql = "SELECT id, full_name, email, super_admin FROM users WHERE role = 'admin'";
$admin_users_result = $conn->query($sql);
$admin_users = [];
while ($row = $admin_users_result->fetch_assoc()) {
    $admin_users[] = $row;
}

// Count current super admins
$sql = "SELECT COUNT(*) as super_admin_count FROM users WHERE super_admin = TRUE";
$result = $conn->query($sql);
$super_admin_count = $result->fetch_assoc()['super_admin_count'];

// Handle form submission to assign admin role
$message = '';
$show_popup = false;
$popup_message = '';
$popup_user_name = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_id'])) {
    $selected_user_id = (int)$_POST['user_id'];
    
    // Verify user exists and is not already admin
    $sql = "SELECT full_name, role FROM users WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $selected_user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $user_data = $result->fetch_assoc();
        $popup_user_name = $user_data['full_name'];
        if ($user_data['role'] !== 'admin') {
            // Update user role to admin
            $sql = "UPDATE users SET role = 'admin' WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $selected_user_id);
            
            if ($stmt->execute()) {
                $message = "User successfully assigned admin role.";
                $show_popup = true;
                $popup_message = "Admin role assigned to $popup_user_name successfully!";
                // Log activity
                $sql = "INSERT INTO user_activities (user_id, action, description, member_id, timestamp) VALUES (?, ?, ?, NULL, NOW())";
                $stmt = $conn->prepare($sql);
                $action = 'assign_admin_role';
                $description = "Assigned admin role to user ID $selected_user_id";
                $stmt->bind_param("iss", $user_id, $action, $description);
                $stmt->execute();
                
                // Refresh admin users list
                $sql = "SELECT id, full_name, email, super_admin FROM users WHERE role = 'admin'";
                $admin_users_result = $conn->query($sql);
                $admin_users = [];
                while ($row = $admin_users_result->fetch_assoc()) {
                    $admin_users[] = $row;
                }
                
                // Refresh non-admin users list
                $sql = "SELECT id, full_name, email FROM users WHERE role != 'admin'";
                $users_result = $conn->query($sql);
                $users = [];
                while ($row = $users_result->fetch_assoc()) {
                    $users[] = $row;
                }
            } else {
                $message = "Error updating user role: " . $conn->error;
            }
        } else {
            $message = "Selected user is already an admin.";
        }
    } else {
        $message = "Invalid user selected.";
    }
    $stmt->close();
}

// Handle form submission to assign super admin role
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['super_admin_id']) && $is_super_admin) {
    $super_admin_id = (int)$_POST['super_admin_id'];
    
    // Verify user exists and is an admin
    $sql = "SELECT full_name, role, super_admin FROM users WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $super_admin_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $user_data = $result->fetch_assoc();
        $popup_user_name = $user_data['full_name'];
        if ($user_data['role'] === 'admin') {
            if ($user_data['super_admin']) {
                $message = "Selected user is already a super admin.";
            } elseif ($super_admin_count >= 2) {
                $message = "Maximum of two super admins already assigned.";
            } else {
                // Assign super admin role
                $sql = "UPDATE users SET super_admin = TRUE WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("i", $super_admin_id);
                
                if ($stmt->execute()) {
                    $message = "Super admin role successfully assigned.";
                    $show_popup = true;
                    $popup_message = "Super admin role assigned to $popup_user_name successfully!";
                    // Log activity
                    $sql = "INSERT INTO user_activities (user_id, action, description, member_id, timestamp) VALUES (?, ?, ?, NULL, NOW())";
                    $stmt = $conn->prepare($sql);
                    $action = 'assign_super_admin';
                    $description = "Assigned super admin role to user ID $super_admin_id";
                    $stmt->bind_param("iss", $user_id, $action, $description);
                    $stmt->execute();
                    
                    // Update super admin count
                    $sql = "SELECT COUNT(*) as super_admin_count FROM users WHERE super_admin = TRUE";
                    $result = $conn->query($sql);
                    $super_admin_count = $result->fetch_assoc()['super_admin_count'];
                    
                    // Refresh admin users list
                    $sql = "SELECT id, full_name, email, super_admin FROM users WHERE role = 'admin'";
                    $admin_users_result = $conn->query($sql);
                    $admin_users = [];
                    while ($row = $admin_users_result->fetch_assoc()) {
                        $admin_users[] = $row;
                    }
                } else {
                    $message = "Error assigning super admin role: " . $conn->error;
                }
            }
        } else {
            $message = "Selected user must be an admin to be assigned super admin.";
        }
    } else {
        $message = "Invalid user selected.";
    }
    $stmt->close();
}

// Handle form submission to remove admin role
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_user_id'])) {
    $remove_user_id = (int)$_POST['remove_user_id'];
    
    // Prevent removing the current user's admin role
    if ($remove_user_id === $user_id) {
        $message = "You cannot remove your own admin role.";
    } else {
        // Verify user exists and is admin
        $sql = "SELECT full_name, role, super_admin FROM users WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $remove_user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $user_data = $result->fetch_assoc();
            $popup_user_name = $user_data['full_name'];
            if ($user_data['role'] === 'admin') {
                if ($user_data['super_admin'] && !$is_super_admin) {
                    $message = "Only a super admin can remove another super admin.";
                } else {
                    // Update user role to user
                    $sql = "UPDATE users SET role = 'user', super_admin = FALSE WHERE id = ?";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("i", $remove_user_id);
                    
                    if ($stmt->execute()) {
                        $message = "Admin role successfully removed from user.";
                        $show_popup = true;
                        $popup_message = "Admin role removed from $popup_user_name successfully!";
                        // Log activity
                        $sql = "INSERT INTO user_activities (user_id, action, description, member_id, timestamp) VALUES (?, ?, ?, NULL, NOW())";
                        $stmt = $conn->prepare($sql);
                        $action = 'remove_admin_role';
                        $description = "Removed admin role from user ID $remove_user_id";
                        $stmt->bind_param("iss", $user_id, $action, $description);
                        $stmt->execute();
                        
                        // Update super admin count
                        $sql = "SELECT COUNT(*) as super_admin_count FROM users WHERE super_admin = TRUE";
                        $result = $conn->query($sql);
                        $super_admin_count = $result->fetch_assoc()['super_admin_count'];
                        
                        // Refresh admin users list
                        $sql = "SELECT id, full_name, email, super_admin FROM users WHERE role = 'admin'";
                        $admin_users_result = $conn->query($sql);
                        $admin_users = [];
                        while ($row = $admin_users_result->fetch_assoc()) {
                            $admin_users[] = $row;
                        }
                        
                        // Refresh non-admin users list
                        $sql = "SELECT id, full_name, email FROM users WHERE role != 'admin'";
                        $users_result = $conn->query($sql);
                        $users = [];
                        while ($row = $users_result->fetch_assoc()) {
                            $users[] = $row;
                        }
                    } else {
                        $message = "Error removing admin role: " . $conn->error;
                    }
                }
            } else {
                $message = "Selected user is not an admin.";
            }
        } else {
            $message = "Invalid user selected.";
        }
        $stmt->close();
    }
}

// Handle form submission to remove super admin role
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_super_admin']) && $is_super_admin) {
    $remove_super_admin_id = (int)$_POST['remove_super_admin_id'];
    
    // Verify user exists and is super admin
    $sql = "SELECT full_name, super_admin FROM users WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $remove_super_admin_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $user_data = $result->fetch_assoc();
        $popup_user_name = $user_data['full_name'];
        if ($user_data['super_admin']) {
            // Remove super admin role
            $sql = "UPDATE users SET super_admin = FALSE WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $remove_super_admin_id);
            
            if ($stmt->execute()) {
                $message = "Super admin role successfully removed.";
                $show_popup = true;
                $popup_message = "Super admin role removed from $popup_user_name successfully!";
                // Log activity
                $sql = "INSERT INTO user_activities (user_id, action, description, member_id, timestamp) VALUES (?, ?, ?, NULL, NOW())";
                $stmt = $conn->prepare($sql);
                $action = 'remove_super_admin';
                $description = "Removed super admin role from user ID $remove_super_admin_id";
                $stmt->bind_param("iss", $user_id, $action, $description);
                $stmt->execute();
                
                // Update current user's super admin status
                if ($remove_super_admin_id === $user_id) {
                    $is_super_admin = false;
                }
                
                // Update super admin count
                $sql = "SELECT COUNT(*) as super_admin_count FROM users WHERE super_admin = TRUE";
                $result = $conn->query($sql);
                $super_admin_count = $result->fetch_assoc()['super_admin_count'];
                
                // Refresh admin users list
                $sql = "SELECT id, full_name, email, super_admin FROM users WHERE role = 'admin'";
                $admin_users_result = $conn->query($sql);
                $admin_users = [];
                while ($row = $admin_users_result->fetch_assoc()) {
                    $admin_users[] = $row;
                }
            } else {
                $message = "Error removing super admin role: " . $conn->error;
            }
        } else {
            $message = "Selected user is not a super admin.";
        }
    } else {
        $message = "Invalid user selected.";
    }
    $stmt->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assign Admin Privilege</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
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
        .privilege-section {
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            padding: 20px;
            max-width: 600px;
            margin: 30px auto;
        }
        .privilege-section h2 {
            font-size: 20px;
            color: #1a2a6c;
            margin-bottom: 20px;
        }
        .privilege-section form {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        .privilege-section label {
            font-weight: 500;
            color: #1a2a6c;
        }
        .privilege-section select {
            padding: 10px;
            border-radius: 5px;
            border: 1px solid #ddd;
            background: white;
            font-size: 14px;
            cursor: pointer;
        }
        .privilege-section button {
            padding: 10px;
            background: #1a2a6c;
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 14px;
            cursor: pointer;
            transition: background 0.3s;
        }
        .privilege-section button:hover {
            background: #4b6cb7;
        }
        .message {
            margin-bottom: 15px;
            padding: 10px;
            border-radius: 5px;
            font-size: 14px;
        }
        .message.success {
            background: #d4edda;
            color: #155724;
        }
        .message.error {
            background: #f8d7da;
            color: #721c24;
        }
        .admin-list-section {
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            padding: 20px;
            max-width: 600px;
            margin: 30px auto;
        }
        .admin-list-section h2 {
            font-size: 20px;
            color: #1a2a6c;
            margin-bottom: 20px;
        }
        .admin-list-section table {
            width: 100%;
            border-collapse: collapse;
        }
        .admin-list-section table th, .admin-list-section table td {
            padding: 12px;
            border: 1px solid #e0e0e0;
            text-align: left;
            font-size: 14px;
        }
        .admin-list-section table th {
            background: #1a2a6c;
            color: white;
            font-weight: 600;
        }
        .admin-list-section table tr:nth-child(even) {
            background: #f8f9fa;
        }
        .remove-role-btn, .super-admin-btn {
            width: 150px;
            height: 30px;
            padding: 6px 12px;
            background: #ff4d4d;
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 12px;
            cursor: pointer;
            transition: background 0.3s;
            margin-right: 15px;
            display: inline-block;
            vertical-align: middle;
        }
        .super-admin-btn {
            height: 40px;
            padding: 8px 12px;
        }
        .remove-role-btn:hover, .super-admin-btn:hover {
            background: #cc0000;
        }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }
        .modal-content {
            background: white;
            padding: 20px;
            border-radius: 8px;
            max-width: 400px;
            width: 90%;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        .modal-content h3 {
            font-size: 18px;
            color: #1a2a6c;
            margin-bottom: 15px;
        }
        .modal-content p {
            font-size: 14px;
            color: #333;
            margin-bottom: 20px;
        }
        .modal-content button {
            padding: 10px 20px;
            background: #1a2a6c;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            transition: background 0.3s;
        }
        .modal-content button:hover {
            background: #4b6cb7;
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
            .privilege-section, .admin-list-section {
                padding: 15px;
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
            .privilege-section, .admin-list-section {
                padding: 10px;
            }
            .remove-role-btn, .super-admin-btn {
                width: 120px;
                margin-right: 10px;
            }
            .super-admin-btn {
                height: 35px;
                padding: 6px 12px;
            }
        }
    </style>
</head>
<body>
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
            <li><a href="userview.php"><i class="fas fa-user"></i> Profile View</a></li>
            <li><a href="give_privilege.php"><i class="fas fa-user-shield"></i> Assign Admin Privilege</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>Assign Admin Privilege</h1>
            <div class="user-info">
                <i class="fas fa-calendar-alt"></i>
                <span><?php echo date('d M Y'); ?></span>
                <i class="fas fa-bell"></i>
                <a href="admin_settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
                <span class="user-name"><?php echo htmlspecialchars($full_name); ?></span>
                <span class="status"><?php echo $is_super_admin ? 'Super Admin' : 'Admin'; ?> (online)</span>
                <a href="give_privilege.php?logout=true" class="logout">Logout</a>
            </div>
        </div>

        <div class="privilege-section">
            <h2>Grant Roles to User</h2>
            <?php if ($message): ?>
                <div class="message <?php echo strpos($message, 'successfully') !== false ? 'success' : 'error'; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            <form method="POST" action="give_privilege.php">
                <label for="user_id">Select User for Admin Role:</label>
                <select id="user_id" name="user_id" required>
                    <option value="">-- Select a User --</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?php echo $user['id']; ?>">
                            <?php echo htmlspecialchars($user['full_name'] . ' (' . $user['email'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit">Assign Admin Role</button>
            </form>
            <?php if ($is_super_admin && $super_admin_count < 2): ?>
                <form method="POST" action="give_privilege.php" onsubmit="return confirm('Are you sure you want to assign the super admin role for this user?');">
                    <label for="super_admin_id">Select Admin for Super Admin Role:</label>
                    <select id="super_admin_id" name="super_admin_id" required>
                        <option value="">-- Select an Admin --</option>
                        <?php foreach ($admin_users as $admin): ?>
                            <?php if (!$admin['super_admin']): ?>
                                <option value="<?php echo $admin['id']; ?>">
                                    <?php echo htmlspecialchars($admin['full_name'] . ' (' . $admin['email'] . ')'); ?>
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" name="assign_super_admin">Assign Super Admin Role</button>
                </form>
            <?php endif; ?>
        </div>

        <div class="admin-list-section">
            <h2>Current Admin Users</h2>
            <?php if (count($admin_users) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($admin_users as $admin): ?>
                            <tr>
                                <td>
                                    <?php echo htmlspecialchars($admin['full_name']); ?>
                                    <?php if ($admin['super_admin']): ?>(Super Admin)<?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($admin['email']); ?></td>
                                <td>
                                    <?php if ($is_super_admin && $admin['id'] !== $user_id): ?>
                                        <form method="POST" action="give_privilege.php" style="display:inline;">
                                            <input type="hidden" name="remove_user_id" value="<?php echo $admin['id']; ?>">
                                            <button type="submit" class="remove-role-btn">Remove Admin Role</button>
                                        </form>
                                        <?php if ($admin['super_admin']): ?>
                                            <form method="POST" action="give_privilege.php" style="display:inline;" onsubmit="return confirm('Are you sure you want to remove the super admin role for this user?');">
                                                <input type="hidden" name="remove_super_admin_id" value="<?php echo $admin['id']; ?>">
                                                <button type="submit" class="super-admin-btn" name="remove_super_admin">Remove Super Admin Role</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span>No actions available</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No users have been assigned the admin role.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Popup Modal -->
    <div id="successModal" class="modal" style="<?php echo $show_popup ? 'display: flex;' : ''; ?>">
        <div class="modal-content">
            <h3>Success</h3>
            <p><?php echo htmlspecialchars($popup_message); ?></p>
            <button onclick="closeModal()">OK</button>
        </div>
    </div>

    <script>
        function closeModal() {
            document.getElementById('successModal').style.display = 'none';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('successModal');
            if (event.target == modal) {
                modal.style.display = 'none';
            }
        }
    </script>
</body>
</html>