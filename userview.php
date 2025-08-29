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

// Handle logout
if (isset($_GET['logout']) && $_GET['logout'] == 'true') {
    logActivity($conn, $admin_id, 'logout', "Admin logged out");
    session_destroy();
    header("Location: index.php");
    exit();
}

// Fetch all users (excluding the admin)
$sql = "SELECT id, full_name, email, profile_picture FROM users WHERE role != 'admin' ORDER BY full_name";
$stmt_users = $conn->prepare($sql);
$stmt_users->execute();
$users_result = $stmt_users->get_result();
$users = $users_result->fetch_all(MYSQLI_ASSOC);
$stmt_users->close();

// Fetch groups for each user
$user_data = [];
foreach ($users as $user) {
    $user_id = $user['id'];
    $sql = "SELECT id, group_name, created_at FROM groups WHERE created_by = ? ORDER BY group_name";
    $stmt_groups = $conn->prepare($sql);
    $stmt_groups->bind_param("i", $user_id);
    $stmt_groups->execute();
    $groups_result = $stmt_groups->get_result();
    $groups = $groups_result->fetch_all(MYSQLI_ASSOC);
    $stmt_groups->close();

    $user['groups'] = $groups;
    $user['profile_picture'] = $user['profile_picture'] ? htmlspecialchars($user['profile_picture']) : 'https://via.placeholder.com/50';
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
  <title>View Users</title>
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
    .search-bar {
      margin: 20px 0;
      display: flex;
      align-items: center;
      gap: 10px;
      max-width: 1200px;
      margin-left: auto;
      margin-right: auto;
    }
    .search-bar input {
      padding: 10px;
      width: 100%;
      max-width: 400px;
      border: 1px solid #ccc;
      border-radius: 5px;
      font-size: 14px;
    }
    .search-bar input:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.3);
    }
    .user-section {
      background: white;
      padding: 25px;
      border-radius: 10px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.05);
      max-width: 1200px;
      margin: 30px auto;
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
    .user-section table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 10px;
    }
    .user-section table th,
    .user-section table td {
      padding: 15px;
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
    .user-section table td img {
      width: 50px;
      height: 50px;
      border-radius: 50%;
      object-fit: cover;
    }
    .user-section table td ul {
      list-style: none;
      padding: 0;
    }
    .user-section table td ul li {
      margin: 5px 0;
      font-size: 14px;
      color: #333;
    }
    .user-section table td ul li.no-groups {
      color: #666;
      font-style: italic;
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
      .user-section table {
        font-size: 12px;
      }
      .user-section table th,
      .user-section table td {
        padding: 10px;
      }
      .user-section table td img {
        width: 40px;
        height: 40px;
      }
      .search-bar input {
        max-width: 100%;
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
      .user-section table th,
      .user-section table td {
        padding: 8px;
        font-size: 11px;
      }
      .user-section table td img {
        width: 30px;
        height: 30px;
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
      <h1>View Users</h1>
      <div class="user-info">
        <i class="fas fa-calendar-alt"></i>
        <span></span>
        <i class="fas fa-bell"></i>
        <a href="admin_settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
        <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        <span class="status">online</span>
        <a href="userview.php?logout=true" class="logout">Logout</a>
      </div>
    </div>

    <!-- Search Bar -->
    <div class="search-bar">
      <input type="text" id="searchInput" placeholder="Search by user name, email, or group...">
    </div>

    <!-- Users Table -->
    <?php if (count($user_data) > 0): ?>
      <div class="user-section">
        <h2>Users and Their Groups</h2>
        <table>
          <thead>
            <tr>
              <th>Full Name</th>
              <th>Email</th>
              <th>Profile Picture</th>
              <th>Groups</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($user_data as $user): ?>
              <tr class="user-row" data-user="<?php echo htmlspecialchars($user['full_name'] . ' ' . $user['email']); ?>" data-groups="<?php echo htmlspecialchars(implode(' ', array_column($user['groups'], 'group_name'))); ?>">
                <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                <td><?php echo htmlspecialchars($user['email']); ?></td>
                <td><img src="<?php echo $user['profile_picture']; ?>" alt="Profile Picture"></td>
                <td>
                  <?php if (count($user['groups']) > 0): ?>
                    <ul>
                      <?php foreach ($user['groups'] as $group): ?>
                        <li><?php echo htmlspecialchars($group['group_name']); ?> (Created: <?php echo date('d M Y', strtotime($group['created_at'])); ?>)</li>
                      <?php endforeach; ?>
                    </ul>
                  <?php else: ?>
                    <ul><li class="no-groups">No groups assigned</li></ul>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <div class="user-section">
        <p>No users found.</p>
      </div>
    <?php endif; ?>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const searchInput = document.getElementById('searchInput');
      const userRows = document.querySelectorAll('.user-row');

      searchInput.addEventListener('input', function() {
        const searchTerm = this.value.trim().toLowerCase();

        userRows.forEach(row => {
          const userData = row.getAttribute('data-user').toLowerCase();
          const groupsData = row.getAttribute('data-groups').toLowerCase();

          if (searchTerm === '' || userData.includes(searchTerm) || groupsData.includes(searchTerm)) {
            row.classList.remove('hidden');
            row.closest('.user-section').classList.remove('hidden');
          } else {
            row.classList.add('hidden');
          }

          // Hide section if all rows are hidden
          const section = row.closest('.user-section');
          const visibleRows = section.querySelectorAll('.user-row:not(.hidden)');
          if (visibleRows.length === 0) {
            section.classList.add('hidden');
          } else {
            section.classList.remove('hidden');
          }
        });
      });
    });
  </script>
</body>
</html>