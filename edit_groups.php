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
    die("Connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

// Handle logout
if (isset($_GET['logout']) && $_GET['logout'] == 'true') {
    $admin_id = (int)$_SESSION['user_id'];
    logActivity($conn, $admin_id, 'logout', "Admin logged out");
    session_destroy();
    header("Location: index.php");
    exit();
}

// Fetch admin details
$admin_id = (int)$_SESSION['user_id'];
$sql = "SELECT profile_picture, full_name FROM users WHERE id = ?";
$stmt_profile = $conn->prepare($sql);
$stmt_profile->bind_param("i", $admin_id);
$stmt_profile->execute();
$result = $stmt_profile->get_result();
$admin = $result->fetch_assoc();
$stmt_profile->close();
$profile_picture = $admin['profile_picture'] ? htmlspecialchars($admin['profile_picture']) : 'https://via.placeholder.com/30';
$_SESSION['full_name'] = $admin['full_name'];

// Handle actions
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Delete Member
    if (isset($_POST['delete_member'])) {
        $member_id = (int)$_POST['member_id'];

        // Verify member exists
        $sql = "SELECT id FROM members WHERE id = ?";
        $stmt_verify = $conn->prepare($sql);
        $stmt_verify->bind_param("i", $member_id);
        $stmt_verify->execute();
        $result = $stmt_verify->get_result();
        if ($result->num_rows === 0) {
            $message = "Member not found.";
        } else {
            // Begin transaction to ensure data consistency
            $conn->begin_transaction();

            try {
                // Delete dependent records from boosters
                $sql = "DELETE FROM boosters WHERE member_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("i", $member_id);
                if (!$stmt->execute()) {
                    throw new Exception("Failed to delete boosters: " . $stmt->error);
                }
                $stmt->close();

                // Delete dependent records from savings_paid
                $sql = "DELETE FROM savings_paid WHERE member_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("i", $member_id);
                if (!$stmt->execute()) {
                    throw new Exception("Failed to delete savings_paid: " . $stmt->error);
                }
                $stmt->close();

                // Delete the member (other tables like short_term_loan, long_term_loan, projects have ON DELETE CASCADE)
                $sql = "DELETE FROM members WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("i", $member_id);
                if (!$stmt->execute()) {
                    throw new Exception("Failed to delete member: " . $stmt->error);
                }
                $stmt->close();

                // Commit the transaction
                $conn->commit();

                $message = "Member deleted successfully!";
                logActivity($conn, $admin_id, 'delete_member', "Deleted member ID $member_id");
            } catch (Exception $e) {
                // Rollback the transaction on error
                $conn->rollback();
                $message = "Error deleting member: " . $e->getMessage();
            }
        }
        $stmt_verify->close();
        // Redirect to refresh data
        header("Location: edit_groups.php?message=" . urlencode($message));
        exit();
    }

    // Assign User to Group
    if (isset($_POST['assign_user'])) {
        $group_id = (int)$_POST['group_id'];
        $user_id = (int)$_POST['user_id'];

        // Verify group and user exist
        $sql = "SELECT id FROM groups WHERE id = ?";
        $stmt_group = $conn->prepare($sql);
        $stmt_group->bind_param("i", $group_id);
        $stmt_group->execute();
        $group_exists = $stmt_group->get_result()->num_rows > 0;
        $stmt_group->close();

        $sql = "SELECT id FROM users WHERE id = ? AND role = 'user'";
        $stmt_user = $conn->prepare($sql);
        $stmt_user->bind_param("i", $user_id);
        $stmt_user->execute();
        $user_exists = $stmt_user->get_result()->num_rows > 0;
        $stmt_user->close();

        if (!$group_exists) {
            $message = "Group not found.";
        } elseif (!$user_exists) {
            $message = "User not found or not a valid user.";
        } else {
            $sql = "UPDATE groups SET created_by = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ii", $user_id, $group_id);
            if ($stmt->execute()) {
                $message = "User assigned to group successfully!";
                logActivity($conn, $admin_id, 'assign_user_to_group', "Assigned user ID $user_id to group ID $group_id");
            } else {
                $message = "Error assigning user: " . $conn->error;
            }
            $stmt->close();
        }
        // Redirect to refresh data
        header("Location: edit_groups.php?message=" . urlencode($message));
        exit();
    }

    // Delete Group
    if (isset($_POST['delete_group'])) {
        $group_id = (int)$_POST['group_id'];

        // Verify group exists
        $sql = "SELECT id FROM groups WHERE id = ?";
        $stmt_verify = $conn->prepare($sql);
        $stmt_verify->bind_param("i", $group_id);
        $stmt_verify->execute();
        $result = $stmt_verify->get_result();
        if ($result->num_rows === 0) {
            $message = "Group not found.";
        } else {
            // Begin transaction to ensure data consistency
            $conn->begin_transaction();

            try {
                // Delete the group (dependent records in other tables will be handled by ON DELETE CASCADE)
                $sql = "DELETE FROM groups WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("i", $group_id);
                if (!$stmt->execute()) {
                    throw new Exception("Failed to delete group: " . $stmt->error);
                }
                $stmt->close();

                // Commit the transaction
                $conn->commit();

                $message = "Group deleted successfully!";
                logActivity($conn, $admin_id, 'delete_group', "Deleted group ID $group_id");
            } catch (Exception $e) {
                // Rollback the transaction on error
                $conn->rollback();
                $message = "Error deleting group: " . $e->getMessage();
            }
        }
        $stmt_verify->close();
        // Redirect to refresh data
        header("Location: edit_groups.php?message=" . urlencode($message));
        exit();
    }
}

// Fetch message from query string if redirected
$message = isset($_GET['message']) ? urldecode($_GET['message']) : $message;

// Fetch all groups
$sql = "SELECT g.id, g.group_name, g.created_by, u.full_name as creator_name 
        FROM groups g 
        LEFT JOIN users u ON g.created_by = u.id 
        ORDER BY g.group_name";
$groups_result = $conn->query($sql);
$groups = [];
if ($groups_result->num_rows > 0) {
    while ($group = $groups_result->fetch_assoc()) {
        $groups[] = $group;
    }
}

// Fetch all users for assignment
$sql = "SELECT id, full_name FROM users WHERE role = 'user' ORDER BY full_name";
$users_result = $conn->query($sql);
$users = [];
if ($users_result->num_rows > 0) {
    while ($user = $users_result->fetch_assoc()) {
        $users[] = $user;
    }
}

// Organize data by group
$group_data = [];
foreach ($groups as &$group) {
    $group_id = $group['id'];

    // Fetch members for this specific group using group_id
    $sql = "SELECT id, name, id_no, contact, next_of_kin 
            FROM members 
            WHERE group_id = ? AND name IS NOT NULL 
            ORDER BY name";
    $stmt_members = $conn->prepare($sql);
    $stmt_members->bind_param("i", $group_id);
    if (!$stmt_members->execute()) {
        error_log("Failed to fetch members for group ID $group_id: " . $stmt_members->error);
        continue;
    }
    $members_result = $stmt_members->get_result();
    $group_members = [];
    while ($member = $members_result->fetch_assoc()) {
        $group_members[] = $member;
    }
    $stmt_members->close();

    // Log the number of members fetched for debugging
    error_log("Fetched " . count($group_members) . " members for group ID $group_id");

    $group['members'] = $group_members;
    $group_data[] = $group;
}

// Close the database connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Edit Groups</title>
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
    .search-bars {
      margin: 20px 0;
      display: flex;
      flex-wrap: wrap;
      gap: 15px;
      max-width: 1200px;
      margin-left: auto;
      margin-right: auto;
    }
    .search-bars .search-group {
      flex: 1;
      min-width: 200px;
    }
    .search-bars label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
      color: #333;
    }
    .search-bars input {
      width: 100%;
      padding: 10px;
      border: 1px solid #ccc;
      border-radius: 5px;
      font-size: 14px;
    }
    .search-bars input:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.3);
    }
    .group-section {
      background: white;
      padding: 25px;
      border-radius: 10px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.05);
      max-width: 1200px;
      margin: 30px auto;
    }
    .group-section.hidden {
      display: none;
    }
    .group-section h2 {
      font-size: 22px;
      color: #333;
      margin-bottom: 20px;
      font-weight: 600;
    }
    .group-section .action-buttons {
      margin-bottom: 20px;
    }
    .group-section .action-buttons button {
      display: inline-block;
      padding: 8px 20px;
      border: none;
      border-radius: 5px;
      font-size: 14px;
      font-weight: 500;
      cursor: pointer;
      transition: background 0.3s, transform 0.1s;
      margin-right: 10px;
    }
    .group-section .action-buttons .assign-user-btn,
    .group-section .action-buttons .change-user-btn,
    .group-section .action-buttons .delete-group-btn {
      background: #28a745;
      color: white;
    }
    .group-section .action-buttons .delete-group-btn {
      background: #dc3545;
    }
    .group-section .action-buttons .assign-user-btn:hover,
    .group-section .action-buttons .change-user-btn:hover {
      background: #218838;
      transform: translateY(-2px);
    }
    .group-section .action-buttons .delete-group-btn:hover {
      background: #c82333;
      transform: translateY(-2px);
    }
    .group-section table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 10px;
    }
    .group-section table th,
    .group-section table td {
      padding: 15px;
      border: 1px solid #e0e0e0;
      text-align: left;
      font-size: 14px;
    }
    .group-section table th {
      background: #1a2a6c;
      color: white;
      font-weight: 600;
      white-space: nowrap;
    }
    .group-section table td {
      white-space: normal;
      word-wrap: break-word;
    }
    .group-section table th:last-child,
    .group-section table td:last-child {
      min-width: 120px;
    }
    .group-section table tr:nth-child(even) {
      background: #f8f9fa;
    }
    .group-section table tr.hidden {
      display: none;
    }
    .group-section table .action-buttons form,
    .group-section table .action-buttons button,
    .group-section table .action-buttons a {
      display: inline-block;
      padding: 8px 12px;
      border-radius: 5px;
      font-size: 14px;
      font-weight: 600;
      text-decoration: none;
      transition: background 0.3s, transform 0.1s, box-shadow 0.3s;
      box-shadow: 0 2px 4px rgba(0,0,0,0.1);
      text-align: center;
      min-width: 90px;
      border: none;
      cursor: pointer;
    }
    .group-section table .action-buttons .delete-member-btn {
      background: #dc3545;
      color: white;
    }
    .group-section table .action-buttons .delete-member-btn:hover {
      background: #c82333;
      transform: scale(1.05);
      box-shadow: 0 4px 8px rgba(0,0,0,0.2);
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
    .modal-content .form-group select {
      width: 100%;
      padding: 12px;
      border: 1px solid #ddd;
      border-radius: 8px;
      font-size: 14px;
      transition: border-color 0.3s;
    }
    .modal-content .form-group select:focus {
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
      .search-bars {
        flex-direction: column;
      }
      .group-section table {
        font-size: 12px;
      }
      .group-section table th,
      .group-section table td {
        padding: 10px;
      }
      .group-section table .action-buttons button,
      .group-section table .action-buttons a {
        min-width: 80px;
        padding: 6px 10px;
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
      .search-bars input {
        max-width: 100%;
      }
      .group-section table th,
      .group-section table td {
        padding: 8px;
        font-size: 11px;
      }
      .group-section table .action-buttons button,
      .group-section table .action-buttons a {
        min-width: 70px;
        padding: 5px 8px;
        font-size: 11px;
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
      <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
      <li><a href="admin_project_view.php"><i class="fas fa-eye"></i> View Projects</a></li>
      <li><a href="admin_settings.php"><i class="fas fa-cog"></i> Settings</a></li>
      <li><a href="userview.php"><i class="fas fa-cog"></i> Profile view</a></li>
    </ul>
  </div>

  <!-- Main Content -->
  <div class="main-content">
    <!-- Header -->
    <div class="header">
      <h1>Edit Groups</h1>
      <div class="user-info">
        <i class="fas fa-calendar-alt"></i>
        <span></span>
        <i class="fas fa-bell"></i>
        <a href="admin_settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
        <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        <span class="status">online</span>
        <a href="edit_groups.php?logout=true" class="logout">Logout</a>
      </div>
    </div>

    <!-- Search Bars -->
    <div class="search-bars">
      <div class="search-group">
        <label for="searchUser">Search by User</label>
        <input type="text" id="searchUser" placeholder="Enter user name...">
      </div>
      <div class="search-group">
        <label for="searchGroup">Search by Group</label>
        <input type="text" id="searchGroup" placeholder="Enter group name...">
      </div>
      <div class="search-group">
        <label for="searchMember">Search by Member</label>
        <input type="text" id="searchMember" placeholder="Enter member name...">
      </div>
    </div>

    <!-- Display Message -->
    <?php if ($message): ?>
      <div class="group-section">
        <div class="message <?php echo strpos($message, 'successfully') !== false ? 'success' : 'error'; ?>">
          <?php echo htmlspecialchars($message); ?>
        </div>
      </div>
    <?php endif; ?>

    <!-- Display Groups -->
    <?php if (count($group_data) > 0): ?>
      <?php foreach ($group_data as $group): ?>
        <div class="group-section" data-user="<?php echo htmlspecialchars($group['creator_name'] ?? 'Unassigned'); ?>" data-group="<?php echo htmlspecialchars($group['group_name']); ?>">
          <h2>Group: <?php echo htmlspecialchars($group['group_name']); ?> (Created by: <?php echo htmlspecialchars($group['creator_name'] ?? 'Unassigned'); ?>)</h2>
          <div class="action-buttons">
            <?php if ($group['created_by']): ?>
              <button class="change-user-btn" data-group-id="<?php echo $group['id']; ?>">Change User</button>
            <?php else: ?>
              <button class="assign-user-btn" data-group-id="<?php echo $group['id']; ?>">Assign User</button>
            <?php endif; ?>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="group_id" value="<?php echo $group['id']; ?>">
              <button type="submit" name="delete_group" class="delete-group-btn" onclick="return confirm('Are you sure you want to delete this group? This will also delete all associated members and their data.');">Delete Group</button>
            </form>
          </div>
          <?php if (count($group['members']) > 0): ?>
            <div style="overflow-x: auto;">
              <table>
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>ID Number</th>
                    <th>Contact</th>
                    <th>Next of Kin</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($group['members'] as $member): ?>
                    <tr data-member="<?php echo htmlspecialchars($member['name'] ?? 'Unknown'); ?>">
                      <td><?php echo htmlspecialchars($member['name'] ?? 'Unknown'); ?></td>
                      <td><?php echo htmlspecialchars($member['id_no'] ?? 'N/A'); ?></td>
                      <td><?php echo htmlspecialchars($member['contact'] ?? 'N/A'); ?></td>
                      <td><?php echo htmlspecialchars($member['next_of_kin'] ?? 'N/A'); ?></td>
                      <td class="action-buttons">
                        <form method="POST" style="display:inline;">
                          <input type="hidden" name="member_id" value="<?php echo $member['id']; ?>">
                          <button type="submit" name="delete_member" class="delete-member-btn" onclick="return confirm('Are you sure you want to delete this member? This will also delete their associated data.');">Delete Member</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <p>No members found for this group.</p>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="group-section">
        <p>No groups found.</p>
      </div>
    <?php endif; ?>

    <!-- Assign User Modal -->
    <div id="assignUserModal" class="modal">
      <div class="modal-content">
        <span class="close">×</span>
        <h2>Assign User to Group</h2>
        <?php if (isset($message) && strpos($message, 'assign') !== false): ?>
          <div class="message <?php echo strpos($message, 'successfully') !== false ? 'success' : 'error'; ?>">
            <?php echo htmlspecialchars($message); ?>
          </div>
        <?php endif; ?>
        <form method="POST" action="">
          <input type="hidden" name="group_id" id="assign-group-id">
          <div class="form-group">
            <label for="assign-user-id">Select User</label>
            <select name="user_id" id="assign-user-id" required>
              <option value="">-- Select User --</option>
              <?php foreach ($users as $user): ?>
                <option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['full_name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" name="assign_user">Assign User</button>
        </form>
      </div>
    </div>

    <!-- Change User Modal -->
    <div id="changeUserModal" class="modal">
      <div class="modal-content">
        <span class="close">×</span>
        <h2>Change User for Group</h2>
        <?php if (isset($message) && strpos($message, 'assign') !== false): ?>
          <div class="message <?php echo strpos($message, 'successfully') !== false ? 'success' : 'error'; ?>">
            <?php echo htmlspecialchars($message); ?>
          </div>
        <?php endif; ?>
        <form method="POST" action="">
          <input type="hidden" name="group_id" id="change-group-id">
          <div class="form-group">
            <label for="change-user-id">Select New User</label>
            <select name="user_id" id="change-user-id" required>
              <option value="">-- Select User --</option>
              <?php foreach ($users as $user): ?>
                <option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['full_name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" name="assign_user">Change User</button>
        </form>
      </div>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Modal functionality
        const assignUserModal = document.getElementById("assignUserModal");
        const changeUserModal = document.getElementById("changeUserModal");
        const closes = document.getElementsByClassName("close");
        const assignUserButtons = document.getElementsByClassName("assign-user-btn");
        const changeUserButtons = document.getElementsByClassName("change-user-btn");

        Array.from(assignUserButtons).forEach(btn => {
            btn.addEventListener("click", function() {
                const groupId = this.getAttribute("data-group-id");
                document.getElementById("assign-group-id").value = groupId;
                assignUserModal.style.display = "flex";
            });
        });

        Array.from(changeUserButtons).forEach(btn => {
            btn.addEventListener("click", function() {
                const groupId = this.getAttribute("data-group-id");
                document.getElementById("change-group-id").value = groupId;
                changeUserModal.style.display = "flex";
            });
        });

        Array.from(closes).forEach(close => {
            close.addEventListener("click", function() {
                this.closest('.modal').style.display = "none";
            });
        });

        window.addEventListener("click", function(event) {
            if (event.target == assignUserModal) {
                assignUserModal.style.display = "none";
            }
            if (event.target == changeUserModal) {
                changeUserModal.style.display = "none";
            }
        });

        // Search functionality
        const searchUserInput = document.getElementById('searchUser');
        const searchGroupInput = document.getElementById('searchGroup');
        const searchMemberInput = document.getElementById('searchMember');
        const groupSections = document.querySelectorAll('.group-section');

        // Debugging: Verify inputs exist
        console.log('Search inputs found:', {
            searchUser: !!searchUserInput,
            searchGroup: !!searchGroupInput,
            searchMember: !!searchMemberInput,
            groupSections: groupSections.length
        });

        function filterGroups() {
            const userTerm = searchUserInput.value.trim().toLowerCase();
            const groupTerm = searchGroupInput.value.trim().toLowerCase();
            const memberTerm = searchMemberInput.value.trim().toLowerCase();

            // Debugging: Log search terms
            console.log('Search terms:', { userTerm, groupTerm, memberTerm });

            groupSections.forEach(section => {
                // Safely get data attributes
                const userData = (section.getAttribute('data-user') || 'unassigned').toLowerCase();
                const groupData = (section.getAttribute('data-group') || '').toLowerCase();
                const memberRows = section.querySelectorAll('tbody tr');
                let memberMatches = false;

                // Debugging: Log group data
                console.log('Processing group:', { userData, groupData, members: memberRows.length });

                // Check member matches
                memberRows.forEach(row => {
                    const memberData = (row.getAttribute('data-member') || 'unknown').toLowerCase();
                    if (memberTerm === '' || memberData.includes(memberTerm)) {
                        row.classList.remove('hidden');
                        memberMatches = true;
                    } else {
                        row.classList.add('hidden');
                    }
                });

                // Show group if user or group matches, or any member matches
                const userMatches = userTerm === '' || userData.includes(userTerm);
                const groupMatches = groupTerm === '' || groupData.includes(groupTerm);

                if (userMatches && groupMatches && (memberTerm === '' || memberMatches)) {
                    section.classList.remove('hidden');
                } else {
                    section.classList.add('hidden');
                }

                // Debugging: Log group visibility
                console.log('Group visibility:', {
                    group: groupData,
                    visible: !section.classList.contains('hidden'),
                    userMatches,
                    groupMatches,
                    memberMatches
                });
            });
        }

        // Add input event listeners
        if (searchUserInput) searchUserInput.addEventListener('input', filterGroups);
        if (searchGroupInput) searchGroupInput.addEventListener('input', filterGroups);
        if (searchMemberInput) searchMemberInput.addEventListener('input', filterGroups);

        // Optional: Debounced version for performance (uncomment to enable)
        /*
        function debounce(func, wait) {
            let timeout;
            return function executedFunction(...args) {
                const later = () => {
                    clearTimeout(timeout);
                    func(...args);
                };
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
            };
        }

        const debouncedFilterGroups = debounce(filterGroups, 300);
        if (searchUserInput) searchUserInput.addEventListener('input', debouncedFilterGroups);
        if (searchGroupInput) searchGroupInput.addEventListener('input', debouncedFilterGroups);
        if (searchMemberInput) searchMemberInput.addEventListener('input', debouncedFilterGroups);
        */
    });
  </script>
</body>
</html>