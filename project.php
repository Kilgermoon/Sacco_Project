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

// Fetch profile picture and full name from the database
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

// Handle project assignment
$error = null;
$success = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_project'])) {
    $member_id = isset($_POST['member_id']) ? (int)$_POST['member_id'] : 0;
    $group_id = isset($_POST['group_id']) ? (int)$_POST['group_id'] : 0;
    $project_name = isset($_POST['project_name']) ? trim($_POST['project_name']) : '';
    $amount = isset($_POST['amount']) ? (float)$_POST['amount'] : 0.0;

    if (empty($project_name) || $amount <= 0) {
        $error = "Project name and a valid amount are required!";
    } else {
        $sql = "INSERT INTO projects (member_id, group_id, project_name, amount, assigned_by) VALUES (?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iisdi", $member_id, $group_id, $project_name, $amount, $user_id);
        if ($stmt->execute()) {
            $success = "Project assigned successfully!";
            logActivity($conn, $user_id, 'assign_project', "Assigned project '$project_name' with amount " . number_format($amount, 2) . " to member ID $member_id", $member_id);
        } else {
            $error = "Failed to assign project. Please try again.";
        }
        $stmt->close();
    }
}

// Handle project update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_project'])) {
    $project_id = (int)$_POST['project_id'];
    $member_id = (int)$_POST['member_id'];
    $group_id = (int)$_POST['group_id'];
    $project_name = trim($_POST['project_name']);
    $amount = (float)$_POST['amount'];

    // Verify that the project belongs to the member and the user has permission
    $sql = "SELECT p.id 
            FROM projects p 
            JOIN members m ON p.member_id = m.id 
            JOIN groups g ON p.group_id = g.id 
            WHERE p.id = ? AND p.member_id = ? AND p.group_id = ? AND g.created_by = ?";
    $stmt_verify = $conn->prepare($sql);
    $stmt_verify->bind_param("iiii", $project_id, $member_id, $group_id, $user_id);
    $stmt_verify->execute();
    $result = $stmt_verify->get_result();
    if ($result->num_rows === 0) {
        $error = "Invalid project record or you do not have permission to update it.";
    } else {
        if (empty($project_name) || $amount <= 0) {
            $error = "Project name and a valid amount are required!";
        } else {
            $sql = "UPDATE projects SET project_name = ?, amount = ? WHERE id = ?";
            $stmt_update = $conn->prepare($sql);
            $stmt_update->bind_param("sdi", $project_name, $amount, $project_id);
            if ($stmt_update->execute()) {
                $success = "Project updated successfully!";
                logActivity($conn, $user_id, 'update_project', "Updated project ID $project_id to '$project_name' with amount " . number_format($amount, 2) . " for member ID $member_id", $member_id);
            } else {
                $error = "Failed to update project. Please try again.";
            }
            $stmt_update->close();
        }
    }
    $stmt_verify->close();
}

// Handle project removal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_project'])) {
    $project_id = (int)$_POST['project_id'];
    $member_id = (int)$_POST['member_id'];
    $group_id = (int)$_POST['group_id'];

    // Verify that the project belongs to the member and the user has permission
    $sql = "SELECT p.id, p.project_name 
            FROM projects p 
            JOIN members m ON p.member_id = m.id 
            JOIN groups g ON p.group_id = g.id 
            WHERE p.id = ? AND p.member_id = ? AND p.group_id = ? AND g.created_by = ?";
    $stmt_verify = $conn->prepare($sql);
    $stmt_verify->bind_param("iiii", $project_id, $member_id, $group_id, $user_id);
    $stmt_verify->execute();
    $result = $stmt_verify->get_result();
    if ($result->num_rows === 0) {
        $error = "Invalid project record or you do not have permission to remove it.";
    } else {
        $project = $result->fetch_assoc();
        $sql = "DELETE FROM projects WHERE id = ?";
        $stmt_remove = $conn->prepare($sql);
        $stmt_remove->bind_param("i", $project_id);
        if ($stmt_remove->execute()) {
            $success = "Project removed successfully!";
            logActivity($conn, $user_id, 'remove_project', "Removed project ID $project_id ('{$project['project_name']}') for member ID $member_id", $member_id);
        } else {
            $error = "Failed to remove project. Please try again.";
        }
        $stmt_remove->close();
    }
    $stmt_verify->close();
}

// Fetch all groups created by the user
$sql = "SELECT id, group_name FROM groups WHERE created_by = ?";
$stmt_groups = $conn->prepare($sql);
$stmt_groups->bind_param("i", $user_id);
$stmt_groups->execute();
$groups_result = $stmt_groups->get_result();
$groups = $groups_result->fetch_all(MYSQLI_ASSOC);
$stmt_groups->close();

// Fetch members and projects for each group
$group_data = [];
foreach ($groups as &$group) {
    // Fetch members for this group
    $sql = "SELECT id, name, contact FROM members WHERE group_id = ?";
    $stmt_members = $conn->prepare($sql);
    $stmt_members->bind_param("i", $group['id']);
    $stmt_members->execute();
    $members_result = $stmt_members->get_result();
    $members = $members_result->fetch_all(MYSQLI_ASSOC);
    $stmt_members->close();

    // Fetch projects for each member
    foreach ($members as &$member) {
        $member['projects'] = [];
        $sql = "SELECT id, project_name, amount, created_at 
                FROM projects 
                WHERE member_id = ? 
                ORDER BY created_at DESC";
        $stmt_projects = $conn->prepare($sql);
        $stmt_projects->bind_param("i", $member['id']);
        $stmt_projects->execute();
        $result = $stmt_projects->get_result();
        while ($project = $result->fetch_assoc()) {
            $member['projects'][] = $project;
        }
        $stmt_projects->close();
    }

    $group['members'] = $members;
    $group_data[] = $group;
}

// Handle edit project modal display
$edit_project_id = isset($_GET['edit_project']) ? (int)$_GET['edit_project'] : 0;
$edit_member_id = isset($_GET['member_id']) ? (int)$_GET['member_id'] : 0;
$edit_group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$edit_project = null;
if ($edit_project_id > 0 && $edit_member_id > 0 && $edit_group_id > 0) {
    // Verify that the project and member belong to the logged-in user
    $sql = "SELECT p.project_name, p.amount 
            FROM projects p 
            JOIN members m ON p.member_id = m.id 
            JOIN groups g ON p.group_id = g.id 
            WHERE p.id = ? AND p.member_id = ? AND p.group_id = ? AND g.created_by = ?";
    $stmt_project_details = $conn->prepare($sql);
    $stmt_project_details->bind_param("iiii", $edit_project_id, $edit_member_id, $edit_group_id, $user_id);
    $stmt_project_details->execute();
    $result = $stmt_project_details->get_result();
    $edit_project = $result->num_rows > 0 ? $result->fetch_assoc() : null;
    $stmt_project_details->close();

    if (!$edit_project) {
        $edit_project_id = 0;
        $edit_member_id = 0;
        $edit_group_id = 0;
    }
}

// Close the database connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Projects</title>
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
    .group-section .action-buttons {
      margin-bottom: 20px;
    }
    .group-section .action-buttons button {
      padding: 10px 20px;
      border: none;
      border-radius: 8px;
      background: #1a2a6c;
      color: white;
      font-size: 14px;
      font-weight: 500;
      cursor: pointer;
      transition: background 0.3s, transform 0.1s;
    }
    .group-section .action-buttons button:hover {
      background: #4b6cb7;
      transform: translateY(-2px);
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
    .group-section table .action-buttons a.view-projects-btn {
      display: inline-block;
      padding: 8px 20px;
      min-width: 120px;
      border-radius: 5px;
      font-size: 13px;
      font-weight: 500;
      text-decoration: none;
      text-align: center;
      background: #1a2a6c;
      color: #ffffff;
      transition: background 0.3s, transform 0.1s;
      white-space: nowrap;
    }
    .group-section table .action-buttons a.view-projects-btn:hover {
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
    .modal-content .form-group input,
    .modal-content .form-group select {
      width: 100%;
      padding: 12px;
      border: 1px solid #ddd;
      border-radius: 8px;
      font-size: 14px;
      transition: border-color 0.3s;
    }
    .modal-content .form-group input:focus,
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
    .modal-content table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 20px;
    }
    .modal-content table th, .modal-content table td {
      padding: 10px;
      border: 1px solid #e0e0e0;
      text-align: left;
      font-size: 14px;
    }
    .modal-content table th {
      background: #1a2a6c;
      color: white;
      font-weight: 600;
    }
    .modal-content table tr:nth-child(even) {
      background: #f8f9fa;
    }
    .modal-content table .action-buttons a, .modal-content table .action-buttons button {
      display: inline-block;
      padding: 8px 15px;
      min-width: 80px;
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
    .modal-content table .action-buttons a.edit-project-btn {
      background: #28a745;
      color: #ffffff;
    }
    .modal-content table .action-buttons a.edit-project-btn:hover {
      background: #218838;
      transform: translateY(-2px);
    }
    .modal-content table .action-buttons button.remove-project-btn {
      background: #dc3545;
      color: #ffffff;
    }
    .modal-content table .action-buttons button.remove-project-btn:hover {
      background: #c82333;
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
      .group-section table .action-buttons a.view-projects-btn {
        min-width: 100px;
        padding: 6px 12px;
        font-size: 12px;
      }
      .modal-content table .action-buttons a, .modal-content table .action-buttons button {
        min-width: 70px;
        padding: 6px 10px;
        font-size: 12px;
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
      .group-section table .action-buttons a.view-projects-btn {
        min-width: 90px;
        padding: 5px 10px;
        font-size: 11px;
      }
      .modal-content table .action-buttons a, .modal-content table .action-buttons button {
        min-width: 60px;
        padding: 5px 8px;
        font-size: 11px;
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
      <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
      <li><a href="registergroup.php"><i class="fas fa-users"></i> Groups</a></li>
      <li><a href="grouplists.php"><i class="fas fa-list"></i> Group Lists</a></li>
      <li><a href="booster.php"><i class="fas fa-rocket"></i> Booster</a></li>
      <li><a href="shorttermloans.php"><i class="fas fa-money-bill-wave"></i> Short-Term Loans</a></li>
      <li><a href="longtermloans.php"><i class="fas fa-hand-holding-usd"></i> Long-Term Loans</a></li>
      <li><a href="loan_payments.php"><i class="fas fa-credit-card"></i> Loan Payments</a></li>
      <li><a href="project.php"><i class="fas fa-project-diagram"></i> Projects</a></li>
      <li><a href="admin_settings.php"><i class="fas fa-cog"></i> Settings</a></li>
    </ul>
  </div>

  <!-- Main Content -->
  <div class="main-content">
    <!-- Header -->
    <div class="header">
      <h1>Projects</h1>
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

    <!-- Content Wrapper for Scrollable Area -->
    <div class="content-wrapper">
      <!-- Display Groups and Projects -->
      <?php if (count($group_data) > 0): ?>
        <?php foreach ($group_data as $group): ?>
          <div class="group-section">
            <h2>Projects for Members in <?php echo htmlspecialchars($group['group_name']); ?></h2>
            <div class="action-buttons">
              <button class="assign-project-btn" data-group-id="<?php echo $group['id']; ?>">Assign Project</button>
            </div>
            <?php
            $has_members = !empty($group['members']);
            ?>
            <?php if ($has_members): ?>
              <table>
                <thead>
                  <tr>
                    <th>Member Name</th>
                    <th>Contact</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($group['members'] as $member): ?>
                    <tr>
                      <td><?php echo htmlspecialchars($member['name']); ?></td>
                      <td><?php echo htmlspecialchars($member['contact'] ?: '-'); ?></td>
                      <td class="action-buttons">
                        <a href="#" class="view-projects-btn" data-member-id="<?php echo $member['id']; ?>" data-group-id="<?php echo $group['id']; ?>">View Projects</a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php else: ?>
              <p>No members found in this group.</p>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="group-section">
          <p>No groups found. Register a group to get started.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Modal for Assigning Project -->
  <div id="projectModal" class="modal">
    <div class="modal-content">
      <span class="close">×</span>
      <h2>Assign Project</h2>
      <?php if (isset($error) && !$edit_project): ?>
        <div class="message error"><?php echo $error; ?></div>
      <?php elseif (isset($success) && !$edit_project): ?>
        <div class="message success"><?php echo $success; ?></div>
      <?php endif; ?>
      <form method="POST" action="">
        <div class="form-group">
          <label for="group_id">Select Group</label>
          <select name="group_id" id="group_id" required>
            <option value="">-- Select Group --</option>
            <?php foreach ($group_data as $group): ?>
              <option value="<?php echo $group['id']; ?>"><?php echo htmlspecialchars($group['group_name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="member_id">Select Member</label>
          <select name="member_id" id="member_id" required>
            <option value="">-- Select Member --</option>
          </select>
        </div>
        <div class="form-group">
          <label for="project_name">Project Name</label>
          <input type="text" name="project_name" id="project_name" required>
        </div>
        <div class="form-group">
          <label for="amount">Amount</label>
          <input type="number" name="amount" id="amount" step="0.01" min="0" required>
        </div>
        <button type="submit" name="assign_project">Assign Project</button>
      </form>
    </div>
  </div>

  <!-- Modal for Viewing Projects -->
  <div id="projectsModal" class="modal">
    <div class="modal-content">
      <span class="close">×</span>
      <h2>Project History</h2>
      <table id="projectsTable">
        <thead>
          <tr>
            <th>Project Name</th>
            <th>Amount</th>
            <th>Assigned At</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="projectsTableBody">
          <!-- Project history will be populated dynamically -->
        </tbody>
      </table>
    </div>
  </div>

  <!-- Modal for Editing Project -->
  <?php if ($edit_project): ?>
    <div id="editProjectModal" class="modal" style="display: flex;">
  <?php else: ?>
    <div id="editProjectModal" class="modal">
  <?php endif; ?>
    <div class="modal-content">
      <span class="close">×</span>
      <h2>Edit Project</h2>
      <?php if (isset($error) && $edit_project): ?>
        <div class="message error"><?php echo $error; ?></div>
      <?php elseif (isset($success) && $edit_project): ?>
        <div class="message success"><?php echo $success; ?></div>
      <?php endif; ?>
      <form method="POST" action="">
        <input type="hidden" name="project_id" value="<?php echo $edit_project_id; ?>">
        <input type="hidden" name="member_id" value="<?php echo $edit_member_id; ?>">
        <input type="hidden" name="group_id" value="<?php echo $edit_group_id; ?>">
        <div class="form-group">
          <label for="edit_project_name">Project Name</label>
          <input type="text" name="project_name" id="edit_project_name" value="<?php echo htmlspecialchars($edit_project['project_name']); ?>" required>
        </div>
        <div class="form-group">
          <label for="edit_amount">Amount</label>
          <input type="number" name="amount" id="edit_amount" step="0.01" min="0" value="<?php echo htmlspecialchars($edit_project['amount']); ?>" required>
        </div>
        <button type="submit" name="update_project">Update Project</button>
      </form>
    </div>
  </div>

  <script>
    // Get modal elements for Assign Project
    const projectModal = document.getElementById("projectModal");
    const projectCloseModal = projectModal.getElementsByClassName("close")[0];
    const groupSelect = document.getElementById("group_id");
    const memberSelect = document.getElementById("member_id");

    // Get modal elements for View Projects
    const projectsModal = document.getElementById("projectsModal");
    const projectsCloseModal = projectsModal.getElementsByClassName("close")[0];
    const projectsTableBody = document.getElementById("projectsTableBody");

    // Get modal elements for Edit Project
    const editProjectModal = document.getElementById("editProjectModal");
    const editProjectCloseModal = editProjectModal.getElementsByClassName("close")[0];

    // Get all assign project buttons
    const assignProjectButtons = document.getElementsByClassName("assign-project-btn");

    // Get all view projects buttons
    const viewProjectsButtons = document.getElementsByClassName("view-projects-btn");

    // Store group data for dynamic dropdowns
    const groupData = <?php echo json_encode($group_data); ?>;

    // Add click event to each assign project button
    for (let btn of assignProjectButtons) {
        btn.addEventListener("click", function() {
            const groupId = this.getAttribute("data-group-id");
            groupSelect.value = groupId;
            updateMembers(groupId);
            projectModal.style.display = "flex";
        });
    }

    // Update members dropdown based on selected group
    function updateMembers(groupId) {
        memberSelect.innerHTML = '<option value="">-- Select Member --</option>';

        const group = groupData.find(g => g.id == groupId);
        if (group) {
            group.members.forEach(member => {
                const option = document.createElement("option");
                option.value = member.id;
                option.textContent = member.name;
                memberSelect.appendChild(option);
            });
        }
    }

    // Event listeners for Assign Project dropdowns
    groupSelect.addEventListener("change", function() {
        updateMembers(this.value);
    });

    // Function to close modals and update URL
    function closeModal(modal) {
        modal.style.display = "none";
        const urlParams = new URLSearchParams(window.location.search);
        urlParams.delete('edit_project');
        urlParams.delete('member_id');
        urlParams.delete('group_id');
        window.history.replaceState({}, document.title, "project.php?" + urlParams.toString());
    }

    // Close the Assign Project modal when the close button is clicked
    projectCloseModal.addEventListener("click", function() {
        closeModal(projectModal);
    });

    // Close the Edit Project modal when the close button is clicked
    editProjectCloseModal.addEventListener("click", function() {
        closeModal(editProjectModal);
    });

    // Close modals when clicking outside of them
    window.addEventListener("click", function(event) {
        if (event.target == projectModal) {
            closeModal(projectModal);
        }
        if (event.target == projectsModal) {
            closeModal(projectsModal);
        }
        if (event.target == editProjectModal) {
            closeModal(editProjectModal);
        }
    });

    // Add click event to each view projects button
    for (let btn of viewProjectsButtons) {
        btn.addEventListener("click", function(e) {
            e.preventDefault();
            const memberId = this.getAttribute("data-member-id");
            const groupId = this.getAttribute("data-group-id");

            // Fetch projects dynamically
            fetchProjects(memberId, groupId);
        });
    }

    // Function to fetch project history
    function fetchProjects(memberId, groupId) {
        console.log("Fetching projects for memberId:", memberId, "groupId:", groupId);

        // Find the group and member in groupData
        const group = groupData.find(g => g.id == groupId);
        if (!group) {
            console.error("Group not found for groupId:", groupId);
            projectsTableBody.innerHTML = '<tr><td colspan="4">Group not found.</td></tr>';
            projectsModal.style.display = "flex";
            return;
        }

        const member = group.members.find(m => m.id == memberId);
        if (!member) {
            console.error("Member not found for memberId:", memberId);
            projectsTableBody.innerHTML = '<tr><td colspan="4">Member not found.</td></tr>';
            projectsModal.style.display = "flex";
            return;
        }

        // Display the projects
        projectsTableBody.innerHTML = '';
        if (member.projects && member.projects.length > 0) {
            member.projects.forEach(project => {
                console.log("Project:", project);
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td>${project.project_name}</td>
                    <td>${parseFloat(project.amount).toFixed(2)}</td>
                    <td>${new Date(project.created_at).toLocaleDateString()}</td>
                    <td class="action-buttons">
                        <a href="?edit_project=${project.id}&member_id=${memberId}&group_id=${groupId}" class="edit-project-btn">Edit</a>
                        <form method="POST" action="" style="display:inline;">
                            <input type="hidden" name="project_id" value="${project.id}">
                            <input type="hidden" name="member_id" value="${memberId}">
                            <input type="hidden" name="group_id" value="${groupId}">
                            <button type="submit" name="remove_project" class="remove-project-btn" 
                                    onclick="return confirm('Are you sure you want to remove this project? This action cannot be undone.');">
                                Remove
                            </button>
                        </form>
                    </td>
                `;
                projectsTableBody.appendChild(row);
            });
        } else {
            const row = document.createElement('tr');
            row.innerHTML = '<td colspan="4">No projects found.</td>';
            projectsTableBody.appendChild(row);
        }
        projectsModal.style.display = "flex";
    }

    // Close the Projects modal when the close button is clicked
    projectsCloseModal.addEventListener("click", function() {
        closeModal(projectsModal);
    });
  </script>
</body>
</html>