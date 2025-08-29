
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
$username = "u736339932_root";
$password = "Masaka@966";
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

// Organize data by group and fetch monthly totals
$group_data = [];
foreach ($groups as &$group) {
    $group_id = $group['id'];

    // Fetch savings totals per month
    $savings_totals = [];
    $sql = "SELECT DATE_FORMAT(sp.date, '%Y-%m') as month, SUM(sp.savings_paid) as total 
            FROM savings_paid sp 
            JOIN members m ON sp.member_id = m.id 
            WHERE m.group_id = ? AND sp.savings_paid > 0 
            GROUP BY month";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $group_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $savings_totals[$row['month']] = (float)$row['total'];
    }
    $stmt->close();

    // Fetch boosters totals per month (only positive deposits)
    $booster_totals = [];
    $sql = "SELECT DATE_FORMAT(b.date, '%Y-%m') as month, SUM(b.booster_paid) as total 
            FROM boosters b 
            JOIN members m ON b.member_id = m.id 
            WHERE m.group_id = ? AND b.booster_paid > 0 
            GROUP BY month";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $group_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $booster_totals[$row['month']] = (float)$row['total'];
    }
    $stmt->close();

    // Fetch long-term loan payments per month
    $long_totals = [];
    $sql = "SELECT DATE_FORMAT(payment_date, '%Y-%m') as month, SUM(payment_amount) as total 
            FROM long_term_loan_payments 
            WHERE group_id = ? 
            GROUP BY month";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $group_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $long_totals[$row['month']] = (float)$row['total'];
    }
    $stmt->close();

    // Fetch short-term loan payments per month
    $short_totals = [];
    $sql = "SELECT DATE_FORMAT(payment_date, '%Y-%m') as month, SUM(payment_amount) as total 
            FROM short_term_loan_payments 
            WHERE group_id = ? 
            GROUP BY month";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $group_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $short_totals[$row['month']] = (float)$row['total'];
    }
    $stmt->close();

    // Collect all unique months
    $all_months = array_unique(array_merge(
        array_keys($savings_totals),
        array_keys($booster_totals),
        array_keys($long_totals),
        array_keys($short_totals)
    ));
    rsort($all_months);

    $group['all_months'] = $all_months;
    $group['savings_totals'] = $savings_totals;
    $group['booster_totals'] = $booster_totals;
    $group['long_totals'] = $long_totals;
    $group['short_totals'] = $short_totals;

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
  <title>Groups Updates</title>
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
    .group-section table tr:nth-child(even) {
      background: #f8f9fa;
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
      <li><a href="groups_updates.php"><i class="fas fa-chart-line"></i> Groups Updates</a></li>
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
      <h1>Groups Updates</h1>
      <div class="user-info">
        <i class="fas fa-calendar-alt"></i>
        <span></span>
        <i class="fas fa-bell"></i>
        <a href="admin_settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
        <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        <span class="status">online</span>
        <a href="groups_updates.php?logout=true" class="logout">Logout</a>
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
    </div>

    <!-- Display Groups -->
    <?php if (count($group_data) > 0): ?>
      <?php foreach ($group_data as $group): ?>
        <div class="group-section" data-user="<?php echo htmlspecialchars($group['creator_name'] ?? 'Unassigned'); ?>" data-group="<?php echo htmlspecialchars($group['group_name']); ?>">
          <h2>Group: <?php echo htmlspecialchars($group['group_name']); ?> (Created by: <?php echo htmlspecialchars($group['creator_name'] ?? 'Unassigned'); ?>)</h2>
          <?php if (!empty($group['all_months'])): ?>
            <div style="overflow-x: auto;">
              <table>
                <thead>
                  <tr>
                    <th>Month</th>
                    <th>Savings Total</th>
                    <th>Boosters Total</th>
                    <th>Long-Term Loan Payments</th>
                    <th>Short-Term Loan Payments</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($group['all_months'] as $month): ?>
                    <tr>
                      <td><?php echo htmlspecialchars($month); ?></td>
                      <td><?php echo number_format($group['savings_totals'][$month] ?? 0, 2); ?></td>
                      <td><?php echo number_format($group['booster_totals'][$month] ?? 0, 2); ?></td>
                      <td><?php echo number_format($group['long_totals'][$month] ?? 0, 2); ?></td>
                      <td><?php echo number_format($group['short_totals'][$month] ?? 0, 2); ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <p>No updates found for this group.</p>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="group-section">
        <p>No groups found.</p>
      </div>
    <?php endif; ?>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Search functionality
        const searchUserInput = document.getElementById('searchUser');
        const searchGroupInput = document.getElementById('searchGroup');
        const groupSections = document.querySelectorAll('.group-section');

        function filterGroups() {
            const userTerm = searchUserInput.value.trim().toLowerCase();
            const groupTerm = searchGroupInput.value.trim().toLowerCase();

            groupSections.forEach(section => {
                const userData = (section.getAttribute('data-user') || 'unassigned').toLowerCase();
                const groupData = (section.getAttribute('data-group') || '').toLowerCase();

                const userMatches = userTerm === '' || userData.includes(userTerm);
                const groupMatches = groupTerm === '' || groupData.includes(groupTerm);

                if (userMatches && groupMatches) {
                    section.classList.remove('hidden');
                } else {
                    section.classList.add('hidden');
                }
            });
        }

        if (searchUserInput) searchUserInput.addEventListener('input', filterGroups);
        if (searchGroupInput) searchGroupInput.addEventListener('input', filterGroups);
    });
  </script>
</body>
</html>
