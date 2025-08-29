<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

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

// Fetch user details and check role
$user_id = $_SESSION['user_id'];
$sql = "SELECT full_name, profile_picture, role FROM users WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

$full_name = $user['full_name'];
$profile_picture = $user['profile_picture'] ? $user['profile_picture'] : 'https://via.placeholder.com/30';

// Restrict access to admin only
if ($user['role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

// Fetch all groups
$sql = "SELECT id, group_name FROM groups ORDER BY group_name";
$stmt_groups = $conn->prepare($sql);
$stmt_groups->execute();
$groups_result = $stmt_groups->get_result();
$groups = $groups_result->fetch_all(MYSQLI_ASSOC);
$stmt_groups->close();

// Fetch members and projects for each group
$group_data = [];
foreach ($groups as &$group) {
    // Fetch members for this group
    $sql = "SELECT id, name, contact FROM members WHERE group_id = ? ORDER BY name";
    $stmt_members = $conn->prepare($sql);
    $stmt_members->bind_param("i", $group['id']);
    $stmt_members->execute();
    $members_result = $stmt_members->get_result();
    $members = $members_result->fetch_all(MYSQLI_ASSOC);
    $stmt_members->close();

    // Fetch projects for each member
    foreach ($members as &$member) {
        $member['projects'] = [];
        $sql = "SELECT project_name, amount, created_at 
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

// Close the database connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Project View</title>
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
    }
    .sidebar h2 {
      font-size: 26px;
      margin-bottom: 30px;
      text-align: center;
    }
    .sidebar ul {
      list-style: none;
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
    .group-section {
      background: white;
      padding: 25px;
      border-radius: 10px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.05);
      max-width: 1000px;
      margin: 30px auto;
    }
    .group-section h2 {
      font-size: 22px;
      color: #333;
      margin-bottom: 15px;
      font-weight: 600;
    }
    .search-bar {
      margin-bottom: 20px;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .search-bar input {
      width: 100%;
      max-width: 300px;
      padding: 10px;
      border: 1px solid #ddd;
      border-radius: 8px;
      font-size: 14px;
      transition: border-color 0.3s;
    }
    .search-bar input:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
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
    .group-section table .nested-table {
      width: 100%;
      border-collapse: collapse;
      margin: 10px 0;
    }
    .group-section table .nested-table th, .group-section table .nested-table td {
      padding: 10px;
      border: 1px solid #e0e0e0;
      font-size: 13px;
    }
    .group-section table .nested-table th {
      background: #4b6cb7;
      color: white;
    }
    .group-section table .nested-table tr:nth-child(even) {
      background: #f0f4f8;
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
      .group-section table {
        font-size: 12px;
      }
      .group-section table th, .group-section table td {
        padding: 10px;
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
      .group-section table {
        font-size: 11px;
      }
      .group-section table th, .group-section table td {
        padding: 8px;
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
      <h1>Admin Project View</h1>
      <div class="user-info">
        <i class="fas fa-calendar-alt"></i>
        <span></span>
        <i class="fas fa-bell"></i>
        <a href="settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
        <span class="user-name"><?php echo htmlspecialchars($full_name); ?></span>
        <span class="status">online</span>
        <a href="dashboard.php?logout=true" class="logout">Logout</a>
      </div>
    </div>

    <!-- Display Groups, Members, and Projects -->
    <?php if (count($group_data) > 0): ?>
      <?php foreach ($group_data as $group): ?>
        <div class="group-section">
          <h2>Projects for Members in <?php echo htmlspecialchars($group['group_name']); ?></h2>
          <div class="search-bar">
            <input type="text" class="search-input" placeholder="Search by Member, Project, or Group..." data-group-id="<?php echo $group['id']; ?>">
          </div>
          <?php
          $has_members = !empty($group['members']);
          ?>
          <?php if ($has_members): ?>
            <table class="member-table" data-group-id="<?php echo $group['id']; ?>">
              <thead>
                <tr>
                  <th>Member Name</th>
                  <th>Contact</th>
                  <th>Projects</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($group['members'] as $member): ?>
                  <tr class="member-row">
                    <td class="member-name"><?php echo htmlspecialchars($member['name']); ?></td>
                    <td><?php echo htmlspecialchars($member['contact'] ?: '-'); ?></td>
                    <td class="projects-cell">
                      <?php if (!empty($member['projects'])): ?>
                        <table class="nested-table">
                          <thead>
                            <tr>
                              <th>Project Name</th>
                              <th>Amount</th>
                              <th>Assigned At</th>
                            </tr>
                          </thead>
                          <tbody>
                            <?php foreach ($member['projects'] as $project): ?>
                              <tr class="project-row">
                                <td class="project-name"><?php echo htmlspecialchars($project['project_name']); ?></td>
                                <td><?php echo number_format($project['amount'], 2); ?></td>
                                <td><?php echo date('Y-m-d H:i:s', strtotime($project['created_at'])); ?></td>
                              </tr>
                            <?php endforeach; ?>
                          </tbody>
                        </table>
                      <?php else: ?>
                        No projects assigned.
                      <?php endif; ?>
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
        <p>No groups found.</p>
      </div>
    <?php endif; ?>
  </div>

  <script>
    // Add event listeners to all search inputs
    document.querySelectorAll('.search-input').forEach(input => {
        input.addEventListener('input', function() {
            const searchTerm = this.value.trim().toLowerCase();
            const groupId = this.getAttribute('data-group-id');

            // Find the corresponding table for this group
            const table = document.querySelector(`.member-table[data-group-id="${groupId}"]`);
            const rows = table.querySelectorAll('.member-row');

            rows.forEach(row => {
                const memberName = row.querySelector('.member-name').textContent.toLowerCase();
                const projectsCell = row.querySelector('.projects-cell');
                const projectRows = projectsCell.querySelectorAll('.project-row');
                let hasMatchingProject = false;

                // Check if any project matches the search term
                if (projectRows.length > 0) {
                    projectRows.forEach(projectRow => {
                        const projectName = projectRow.querySelector('.project-name').textContent.toLowerCase();
                        if (projectName.includes(searchTerm)) {
                            hasMatchingProject = true;
                            projectRow.style.display = ''; // Show matching project row
                        } else {
                            projectRow.style.display = 'none'; // Hide non-matching project row
                        }
                    });
                }

                // Check if the member name or group name matches the search term
                const groupName = document.querySelector(`.group-section h2`).textContent.toLowerCase();
                const matchesMember = memberName.includes(searchTerm);
                const matchesGroup = groupName.includes(searchTerm);
                const shouldShowRow = matchesMember || matchesGroup || hasMatchingProject;

                // Show or hide the member row based on matches
                if (shouldShowRow) {
                    row.style.display = '';
                    // If the member matches or group matches, show all projects
                    if (matchesMember || matchesGroup) {
                        projectRows.forEach(projectRow => {
                            projectRow.style.display = '';
                        });
                    }
                } else {
                    row.style.display = 'none';
                }
            });
        });
    });
  </script>
</body>
</html>