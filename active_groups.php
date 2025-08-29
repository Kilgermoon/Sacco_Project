<?php
session_start();

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

// Include the helper function for logging activities
include 'utils.php';

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    error_log("Connection failed: " . $conn->connect_error);
    die("Database connection failed. Please try again later.");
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
    logActivity($conn, $user_id, 'logout', "Admin logged out");
    session_destroy();
    header("Location: index.php");
    exit();
}

// Get current time in EAT (UTC+3) for header display
$current_eat_time = new DateTime('now', new DateTimeZone('Africa/Nairobi'));
$current_eat_display = $current_eat_time->format('d M Y h:i A');

// Get selected month from GET parameter or default to current month
$selected_month = isset($_GET['month']) ? $_GET['month'] : $current_eat_time->format('Y-m');
// Calculate start and end dates for the selected month in UTC
$month_start = (new DateTime($selected_month . '-01'))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d 00:00:00');
$month_end = (new DateTime($selected_month . '-01'))->modify('last day of this month')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d 23:59:59');

// Fetch all groups with their activity status and user in charge for the selected month
$sql = "
    SELECT 
        g.id, 
        g.group_name, 
        g.created_by, 
        COUNT(m.id) as total_members, 
        u.full_name as attendant_name, 
        MAX(
            GREATEST(
                COALESCE(sp.created_at, '1970-01-01 00:00:00'),
                COALESCE(ltlp.created_at, '1970-01-01 00:00:00'),
                COALESCE(b.created_at, '1970-01-01 00:00:00'),
                COALESCE(stlp.created_at, '1970-01-01 00:00:00'),
                COALESCE(nm.created_at, '1970-01-01 00:00:00')
            )
        ) as last_activity,
        CASE 
            WHEN (
                COUNT(sp.id) > 0 OR 
                COUNT(ltlp.id) > 0 OR 
                COUNT(b.id) > 0 OR 
                COUNT(stlp.id) > 0 OR 
                COUNT(nm.id) > 0
            ) THEN 'Active' 
            ELSE 'Inactive' 
        END as status
    FROM groups g
    LEFT JOIN savings_paid sp ON g.id = sp.member_id 
        AND sp.created_at BETWEEN ? AND ?
    LEFT JOIN long_term_loan_payments ltlp ON g.id = ltlp.group_id 
        AND ltlp.created_at BETWEEN ? AND ?
    LEFT JOIN members m ON g.id = m.group_id
    LEFT JOIN boosters b ON m.id = b.member_id 
        AND b.created_at BETWEEN ? AND ?
    LEFT JOIN short_term_loan_payments stlp ON g.id = stlp.group_id 
        AND stlp.created_at BETWEEN ? AND ?
    LEFT JOIN next_meeting nm ON g.id = nm.group_id 
        AND nm.created_at BETWEEN ? AND ?
    LEFT JOIN users u ON g.created_by = u.id
    GROUP BY g.id, g.group_name, g.created_by, u.full_name
    ORDER BY g.group_name";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("ssssssssss", $month_start, $month_end, $month_start, $month_end, $month_start, $month_end, $month_start, $month_end, $month_start, $month_end);
    $stmt->execute();
    $result = $stmt->get_result();
    $active_groups = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    error_log("Error preparing statement for active groups: " . $conn->error);
    $active_groups = [];
}

// Close the database connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Active Groups</title>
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
    .search-bar {
      margin: 20px 0;
      display: flex;
      align-items: center;
      gap: 20px;
      flex-wrap: wrap;
    }
    .search-bar .search-container {
      position: relative;
      width: 100%;
      max-width: 300px;
    }
    .search-bar .search-container input {
      width: 100%;
      padding: 12px 16px 12px 40px;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      font-size: 14px;
      background: #f8fafc;
      transition: all 0.3s ease;
    }
    .search-bar .search-container input:focus {
      outline: none;
      border-color: #4b6cb7;
      box-shadow: 0 0 0 3px rgba(75, 108, 183, 0.2);
    }
    .search-bar .search-container input:hover {
      border-color: #4b6cb7;
    }
    .search-bar .search-container i {
      position: absolute;
      left: 12px;
      top: 50%;
      transform: translateY(-50%);
      color: #6b7280;
      font-size: 16px;
    }
    .search-bar select {
      padding: 12px 16px;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      font-size: 14px;
      width: 100%;
      max-width: 300px;
      background: #f8fafc;
      transition: all 0.3s ease;
    }
    .search-bar select:focus {
      outline: none;
      border-color: #4b6cb7;
      box-shadow: 0 0 0 3px rgba(75, 108, 183, 0.2);
    }
    .search-bar button {
      padding: 12px 16px;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      font-size: 14px;
      background: #f8fafc;
      cursor: pointer;
      transition: all 0.3s ease;
    }
    .search-bar button.active {
      background: #4b6cb7;
      color: white;
      border-color: #4b6cb7;
    }
    .search-bar button:hover {
      background: #4b6cb7;
      color: white;
      border-color: #4b6cb7;
    }
    .group-section {
      background: white;
      padding: 25px;
      border-radius: 10px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.05);
      margin-bottom: 30px;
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
    .group-section table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 10px;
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
    }
    .group-section table tr:nth-child(even) {
      background: #f8f9fa;
    }
    .status-active {
      color: #28a745;
      font-weight: 500;
    }
    .status-inactive {
      color: #dc3545;
      font-weight: 500;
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
      .search-bar {
        flex-direction: column;
        gap: 12px;
      }
      .search-bar .search-container,
      .search-bar select,
      .search-bar button {
        width: 100%;
        max-width: 300px;
      }
      .group-section table {
        font-size: 12px;
      }
      .group-section table th, .group-section table td {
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
      .search-bar .search-container,
      .search-bar select,
      .search-bar button {
        max-width: 100%;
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
    </ul>
  </div>

  <!-- Main Content -->
  <div class="main-content">
    <!-- Header -->
    <div class="header">
      <h1>Active Groups</h1>
      <div class="user-info">
        <i class="fas fa-calendar-alt"></i>
        <span><?php echo htmlspecialchars($current_eat_display); ?></span>
        <i class="fas fa-bell"></i>
        <a href="admin_settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
        <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        <span class="status">online</span>
        <a href="active_groups.php?logout=true" class="logout">Logout</a>
      </div>
    </div>

    <!-- Search Bar -->
    <div class="search-bar">
      <div class="search-container">
        <i class="fas fa-search"></i>
        <input type="text" id="groupSearchInput" placeholder="Search by group name...">
      </div>
      <div class="search-container">
        <i class="fas fa-search"></i>
        <input type="text" id="attendantSearchInput" placeholder="Search by attendant...">
      </div>
      <select id="monthFilter" onchange="window.location.href='active_groups.php?month=' + this.value">
        <option value="">All Months</option>
        <?php
        // Generate month options for the past 12 months from current date
        $currentDate = new DateTime('now', new DateTimeZone('Africa/Nairobi'));
        for ($i = 0; $i < 12; $i++) {
            $monthDate = (clone $currentDate)->modify("-$i months");
            $value = $monthDate->format('Y-m');
            $display = $monthDate->format('F Y');
            $selected = $value === $selected_month ? 'selected' : '';
            echo "<option value=\"$value\" $selected>$display</option>";
        }
        ?>
      </select>
      <button id="activeFilter" class="filter-button">Active</button>
      <button id="inactiveFilter" class="filter-button">Inactive</button>
    </div>

    <!-- Active Groups -->
    <div class="group-section">
      <h2>Active and Inactive Groups</h2>
      <?php if (count($active_groups) > 0): ?>
        <table>
          <thead>
            <tr>
              <th>Group Name</th>
              <th>Number of Members</th>
              <th>Attendant</th>
              <th>Last Activity</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($active_groups as $group): ?>
              <?php
              // Format last activity date in EAT (UTC+3) or show 'None' if null or default
              $last_activity = $group['last_activity'] && $group['last_activity'] !== '1970-01-01 00:00:00'
                  ? (new DateTime($group['last_activity'], new DateTimeZone('UTC')))
                      ->setTimezone(new DateTimeZone('Africa/Nairobi'))
                      ->format('d M Y h:i A') 
                  : 'None';
              // Store raw date for filtering (YYYY-MM format)
              $last_activity_filter = $group['last_activity'] && $group['last_activity'] !== '1970-01-01 00:00:00'
                  ? (new DateTime($group['last_activity'], new DateTimeZone('UTC')))
                      ->setTimezone(new DateTimeZone('Africa/Nairobi'))
                      ->format('Y-m') 
                  : '';
              // Determine status class for styling
              $status_class = $group['status'] === 'Active' ? 'status-active' : 'status-inactive';
              ?>
              <tr data-group="<?php echo htmlspecialchars($group['group_name']); ?>" 
                  data-attendant="<?php echo htmlspecialchars($group['attendant_name'] ?? 'Unknown'); ?>"
                  data-last-activity="<?php echo htmlspecialchars($last_activity_filter); ?>"
                  data-status="<?php echo htmlspecialchars($group['status']); ?>">
                <td><?php echo htmlspecialchars($group['group_name']); ?></td>
                <td><?php echo htmlspecialchars($group['total_members']); ?></td>
                <td><?php echo htmlspecialchars($group['attendant_name'] ?? 'Unknown'); ?></td>
                <td><?php echo htmlspecialchars($last_activity); ?></td>
                <td class="<?php echo $status_class; ?>"><?php echo htmlspecialchars($group['status']); ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p>No groups found.</p>
      <?php endif; ?>
    </div>
  </div>

  <script>
    // Search and filter functionality
    const groupSearchInput = document.getElementById('groupSearchInput');
    const attendantSearchInput = document.getElementById('attendantSearchInput');
    const activeFilter = document.getElementById('activeFilter');
    const inactiveFilter = document.getElementById('inactiveFilter');
    const groupRows = document.querySelectorAll('.group-section table tbody tr');
    let activeStatusFilter = '';

    function filterResults() {
      const groupSearchTerm = groupSearchInput.value.trim().toLowerCase();
      const attendantSearchTerm = attendantSearchInput.value.trim().toLowerCase();

      groupRows.forEach(row => {
        const groupName = row.getAttribute('data-group').toLowerCase();
        const attendantName = row.getAttribute('data-attendant').toLowerCase();
        const status = row.getAttribute('data-status');

        const groupMatches = groupSearchTerm === '' || groupName.includes(groupSearchTerm);
        const attendantMatches = attendantSearchTerm === '' || attendantName.includes(attendantSearchTerm);
        const statusMatches = activeStatusFilter === '' || status === activeStatusFilter;

        row.classList.toggle('hidden', !(groupMatches && attendantMatches && statusMatches));
      });

      // Update button styles
      activeFilter.classList.toggle('active', activeStatusFilter === 'Active');
      inactiveFilter.classList.toggle('active', activeStatusFilter === 'Inactive');
    }

    groupSearchInput.addEventListener('input', filterResults);
    attendantSearchInput.addEventListener('input', filterResults);

    activeFilter.addEventListener('click', () => {
      activeStatusFilter = activeStatusFilter === 'Active' ? '' : 'Active';
      filterResults();
    });

    inactiveFilter.addEventListener('click', () => {
      activeStatusFilter = activeStatusFilter === 'Inactive' ? '' : 'Inactive';
      filterResults();
    });
  </script>
</body>
</html>