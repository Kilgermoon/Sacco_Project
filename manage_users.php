<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

// Check if user is an admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

// Handle logout
if (isset($_GET['logout']) && $_GET['logout'] == 'true') {
    session_destroy();
    header("Location: index.php");
    exit();
}

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch profile picture from the database
$user_id = $_SESSION['user_id'];
$sql = "SELECT profile_picture FROM users WHERE id = ?";
$stmt_profile = $conn->prepare($sql);
$stmt_profile->bind_param("i", $user_id);
$stmt_profile->execute();
$result = $stmt_profile->get_result();
$user = $result->fetch_assoc();
$stmt_profile->close();
$profile_picture = $user['profile_picture'] ? $user['profile_picture'] : 'https://via.placeholder.com/30';

// Handle form submission for adding/updating users
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
        $password = $_POST['password'];

        if ($_POST['action'] === 'add') {
            // Add new user
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $sql = "INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'user')";
            $stmt = $conn->prepare($sql);
            $full_name = $_POST['full_name'] ?? 'New User'; // Default name if not provided
            $stmt->bind_param("sss", $full_name, $email, $hashed_password);
            
            if ($stmt->execute()) {
                $message = "User added successfully!";
            } else {
                $message = "Error adding user: " . $conn->error;
            }
            $stmt->close();
        } elseif ($_POST['action'] === 'update' && isset($_POST['user_id'])) {
            // Update existing user
            $user_id_to_update = (int)$_POST['user_id'];
            $sql = "UPDATE users SET email = ?, password = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt->bind_param("ssi", $email, $hashed_password, $user_id_to_update);
            
            if ($stmt->execute()) {
                $message = "User updated successfully!";
            } else {
                $message = "Error updating user: " . $conn->error;
            }
            $stmt->close();
        }
    }
}

// Fetch all users
$sql = "SELECT id, full_name, email FROM users";
$result = $conn->query($sql);
$users = [];
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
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
  <title>Manage Users</title>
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
    .content {
      margin-top: 20px;
    }
    .card {
      background: white;
      padding: 20px;
      border-radius: 10px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.05);
      margin-bottom: 20px;
    }
    .card h3 {
      font-size: 18px;
      color: #333;
      margin-bottom: 15px;
    }
    .search-bar {
      margin-bottom: 15px;
    }
    .search-bar input {
      width: 100%;
      max-width: 300px;
      padding: 8px;
      border: 1px solid #ddd;
      border-radius: 5px;
      font-size: 14px;
      transition: border-color 0.3s;
    }
    .search-bar input:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
    }
    table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 10px;
    }
    th, td {
      padding: 10px;
      text-align: left;
      border-bottom: 1px solid #ddd;
    }
    th {
      background-color: #1a2a6c;
      color: white;
    }
    button {
      background-color: #1a2a6c;
      color: white;
      border: none;
      padding: 8px 16px;
      cursor: pointer;
      border-radius: 5px;
      transition: background 0.3s;
    }
    button:hover {
      background-color: #4b6cb7;
    }
    .form-group {
      margin-bottom: 15px;
    }
    .form-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
    }
    .form-group input {
      width: 100%;
      padding: 8px;
      border: 1px solid #ddd;
      border-radius: 5px;
    }
    .form-group .password-wrapper {
      position: relative;
      display: flex;
      align-items: center;
    }
    .form-group .password-wrapper input {
      padding-right: 40px;
    }
    .form-group .password-wrapper .toggle-password {
      position: absolute;
      right: 10px;
      cursor: pointer;
      color: #666;
      transition: color 0.3s;
    }
    .form-group .password-wrapper .toggle-password:hover {
      color: #1a2a6c;
    }
    .form-group .strength-bar {
      height: 5px;
      width: 100%;
      background: #ddd;
      margin-top: 5px;
      border-radius: 3px;
      overflow: hidden;
    }
    .form-group .strength-bar div {
      height: 100%;
      transition: width 0.3s, background-color 0.3s;
    }
    .form-group .strength-text {
      font-size: 12px;
      margin-top: 5px;
      color: #666;
    }
    .weak {
      background-color: #ff4d4d;
      width: 33%;
    }
    .medium {
      background-color: #ffa500;
      width: 66%;
    }
    .strong {
      background-color: #28a745;
      width: 100%;
    }
    .message {
      padding: 10px;
      margin-bottom: 15px;
      border-radius: 5px;
    }
    .message.success {
      background-color: #d4edda;
      color: #155724;
    }
    .message.error {
      background-color: #f8d7da;
      color: #721c24;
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
      .form-group input[name="email"],
      .form-group input[name="password"] {
        width: 150px;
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
      .form-group input[name="email"],
      .form-group input[name="password"] {
        width: 120px;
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
      <h1>Manage Users</h1>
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

    <!-- Content -->
    <div class="content">
      <!-- Add New User Form -->
      <div class="card">
        <h3>Add New User</h3>
        <?php if ($message): ?>
          <div class="message <?php echo strpos($message, 'successfully') !== false ? 'success' : 'error'; ?>">
            <?php echo htmlspecialchars($message); ?>
          </div>
        <?php endif; ?>
        <form method="POST">
          <input type="hidden" name="action" value="add">
          <div class="form-group">
            <label for="full_name">Full Name</label>
            <input type="text" id="full_name" name="full_name" placeholder="Enter full name" required>
          </div>
          <div class="form-group">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" placeholder="Enter email" required>
          </div>
          <div class="form-group">
            <label for="password">Password</label>
            <div class="password-wrapper">
              <input type="password" id="password" name="password" placeholder="Enter password" required class="password-input">
              <i class="fas fa-eye toggle-password"></i>
            </div>
            <div class="strength-bar"><div></div></div>
            <div class="strength-text">Password Strength: Weak</div>
          </div>
          <button type="submit">Add User</button>
        </form>
      </div>

      <!-- User List -->
      <div class="card">
        <h3>User List</h3>
        <div class="search-bar">
          <input type="text" id="user-search" placeholder="Search by email...">
        </div>
        <table id="user-table">
          <thead>
            <tr>
              <th>ID</th>
              <th>Full Name</th>
              <th>Email</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($users as $user): ?>
              <tr class="user-row">
                <td><?php echo htmlspecialchars($user['id']); ?></td>
                <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                <td class="user-email"><?php echo htmlspecialchars($user['email']); ?></td>
                <td>
                  <form method="POST" style="display:inline;">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                    <div class="form-group" style="display:inline-block; margin-right:10px;">
                      <input type="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required style="width:200px;">
                    </div>
                    <div class="form-group" style="display:inline-block; margin-right:10px;">
                      <div class="password-wrapper">
                        <input type="password" name="password" placeholder="New password" required style="width:200px;" class="password-input">
                        <i class="fas fa-eye toggle-password"></i>
                      </div>
                      <div class="strength-bar"><div></div></div>
                      <div class="strength-text">Password Strength: Weak</div>
                    </div>
                    <button type="submit">Update</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <script>
    // Search functionality
    document.getElementById('user-search').addEventListener('input', function() {
        const searchTerm = this.value.trim().toLowerCase();
        const rows = document.querySelectorAll('#user-table .user-row');

        rows.forEach(row => {
            const email = row.querySelector('.user-email').textContent.toLowerCase();
            if (email.includes(searchTerm)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    });

    // Password visibility toggle
    document.querySelectorAll('.toggle-password').forEach(toggle => {
        toggle.addEventListener('click', function() {
            const passwordInput = this.previousElementSibling;
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                this.classList.remove('fa-eye');
                this.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                this.classList.remove('fa-eye-slash');
                this.classList.add('fa-eye');
            }
        });
    });

    // Password strength indicator
    document.querySelectorAll('.password-input').forEach(input => {
        input.addEventListener('input', function() {
            const password = this.value;
            const strengthBar = this.parentElement.nextElementSibling.querySelector('div');
            const strengthText = this.parentElement.nextElementSibling.nextElementSibling;

            let strength = 0;
            if (password.length >= 8) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[a-z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;

            if (strength <= 2) {
                strengthBar.className = 'weak';
                strengthText.textContent = 'Password Strength: Weak';
                strengthText.style.color = '#ff4d4d';
            } else if (strength <= 4) {
                strengthBar.className = 'medium';
                strengthText.textContent = 'Password Strength: Medium';
                strengthText.style.color = '#ffa500';
            } else {
                strengthBar.className = 'strong';
                strengthText.textContent = 'Password Strength: Strong';
                strengthText.style.color = '#28a745';
            }
        });
    });
  </script>
</body>
</html>