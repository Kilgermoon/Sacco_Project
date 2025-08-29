<?php
session_start();

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: dashboard.php");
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

// Initialize message variables
$error = null;
$success = null;

// Fetch current admin data
$user_id = (int)$_SESSION['user_id'];
$sql = "SELECT full_name, email, profile_picture FROM users WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

$current_full_name = $user['full_name'];
$current_email = $user['email'];
$current_profile_picture = $user['profile_picture'] ? $user['profile_picture'] : 'https://via.placeholder.com/100';

// Fetch current system settings
$settings = [];
$sql = "SELECT setting_name, setting_value FROM system_settings";
$result = $conn->query($sql);
while ($row = $result->fetch_assoc()) {
    $settings[$row['setting_name']] = $row['setting_value'];
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $new_full_name = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
    $new_email = isset($_POST['email']) ? trim($_POST['email']) : '';

    if (empty($new_full_name) || empty($new_email)) {
        $error = "Full Name and Email are required!";
    } else {
        // Check if the new email is already in use by another user
        $check_email = "SELECT id FROM users WHERE email = ? AND id != ?";
        $stmt = $conn->prepare($check_email);
        $stmt->bind_param("si", $new_email, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $error = "Email is already in use by another user!";
        } else {
            // Handle profile picture upload
            $profile_picture_path = $user['profile_picture'];
            if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = 'uploads/';
                // Create uploads directory if it doesn't exist
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                $file_tmp = $_FILES['profile_picture']['tmp_name'];
                $file_name = $_FILES['profile_picture']['name'];
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                $allowed_exts = ['jpg', 'jpeg', 'png', 'gif'];

                if (!in_array($file_ext, $allowed_exts)) {
                    $error = "Only JPG, JPEG, PNG, and GIF files are allowed!";
                } else {
                    $new_file_name = $user_id . '_' . time() . '.' . $file_ext;
                    $destination = $upload_dir . $new_file_name;

                    if (move_uploaded_file($file_tmp, $destination)) {
                        $profile_picture_path = $destination;
                        // Delete old profile picture if it exists and is not the placeholder
                        if ($user['profile_picture'] && $user['profile_picture'] !== 'https://via.placeholder.com/100' && file_exists($user['profile_picture'])) {
                            unlink($user['profile_picture']);
                        }
                    } else {
                        $error = "Failed to upload profile picture!";
                    }
                }
            }

            if (!$error) {
                // Update the admin's profile
                $sql = "UPDATE users SET full_name = ?, email = ?, profile_picture = ? WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("sssi", $new_full_name, $new_email, $profile_picture_path, $user_id);
                if ($stmt->execute()) {
                    // Update session data
                    $_SESSION['full_name'] = $new_full_name;
                    $success = "Profile updated successfully!";
                    $current_full_name = $new_full_name;
                    $current_email = $new_email;
                    $current_profile_picture = $profile_picture_path;
                    // Log the activity
                    logActivity($conn, $user_id, 'update_profile', "Updated admin profile");
                } else {
                    $error = "Failed to update profile: " . $stmt->error;
                }
                $stmt->close();
            }
        }
    }
}

// Handle system settings update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_settings'])) {
    $short_term_loan_interest_rate = isset($_POST['short_term_loan_interest_rate']) ? (float)$_POST['short_term_loan_interest_rate'] : 0;
    $long_term_loan_interest_rate = isset($_POST['long_term_loan_interest_rate']) ? (float)$_POST['long_term_loan_interest_rate'] : 0;
    $long_term_max_loan_multiplier = isset($_POST['long_term_max_loan_multiplier']) ? (int)$_POST['long_term_max_loan_multiplier'] : 0;

    if ($short_term_loan_interest_rate <= 0 || $long_term_loan_interest_rate <= 0 || $long_term_max_loan_multiplier <= 0) {
        $error = "All system settings must be positive numbers!";
    } else {
        $conn->begin_transaction();
        try {
            // Update or insert short-term loan interest rate
            $sql = "INSERT INTO system_settings (setting_name, setting_value, updated_by) 
                    VALUES ('short_term_loan_interest_rate', ?, ?) 
                    ON DUPLICATE KEY UPDATE setting_value = ?, updated_by = ?, updated_at = NOW()";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("didi", $short_term_loan_interest_rate, $user_id, $short_term_loan_interest_rate, $user_id);
            $stmt->execute();
            $stmt->close();

            // Update or insert long-term loan interest rate
            $sql = "INSERT INTO system_settings (setting_name, setting_value, updated_by) 
                    VALUES ('long_term_loan_interest_rate', ?, ?) 
                    ON DUPLICATE KEY UPDATE setting_value = ?, updated_by = ?, updated_at = NOW()";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("didi", $long_term_loan_interest_rate, $user_id, $long_term_loan_interest_rate, $user_id);
            $stmt->execute();
            $stmt->close();

            // Update or insert long-term max loan multiplier
            $sql = "INSERT INTO system_settings (setting_name, setting_value, updated_by) 
                    VALUES ('long_term_max_loan_multiplier', ?, ?) 
                    ON DUPLICATE KEY UPDATE setting_value = ?, updated_by = ?, updated_at = NOW()";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iidi", $long_term_max_loan_multiplier, $user_id, $long_term_max_loan_multiplier, $user_id);
            $stmt->execute();
            $stmt->close();

            // Remove old max_loan_multiplier if it exists
            $sql = "DELETE FROM system_settings WHERE setting_name = 'max_loan_multiplier'";
            $conn->query($sql);

            $conn->commit();
            $success = "System settings updated successfully!";
            // Update the settings array for display
            $settings['short_term_loan_interest_rate'] = $short_term_loan_interest_rate;
            $settings['long_term_loan_interest_rate'] = $long_term_loan_interest_rate;
            $settings['long_term_max_loan_multiplier'] = $long_term_max_loan_multiplier;
            unset($settings['max_loan_multiplier']);
            // Log the activity
            logActivity($conn, $user_id, 'update_settings', "Updated system settings");
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Failed to update system settings: " . $e->getMessage();
        }
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Settings</title>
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
      padding: 20px;
      background: #f5f7fa;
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
    .settings-form {
      background: white;
      padding: 20px;
      border-radius: 5px;
      box-shadow: 0 2px 5px rgba(0,0,0,0.1);
      max-width: 500px;
      margin: 20px auto;
    }
    .settings-form h2 {
      font-size: 20px;
      margin-bottom: 20px;
    }
    .form-group {
      margin-bottom: 15px;
    }
    .form-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: bold;
    }
    .form-group input[type="text"],
    .form-group input[type="email"],
    .form-group input[type="number"] {
      width: 100%;
      padding: 10px;
      border: 1px solid #ccc;
      border-radius: 5px;
      font-size: 14px;
    }
    .form-group input:focus {
      outline: none;
      border-color: #1a2a6c;
    }
    .form-group img {
      width: 100px;
      height: 100px;
      border-radius: 50%;
      margin-bottom: 10px;
      object-fit: cover;
    }
    button {
      width: 100%;
      padding: 10px;
      border: none;
      border-radius: 5px;
      background: #1a2a6c;
      color: white;
      font-size: 16px;
      cursor: pointer;
    }
    button:hover {
      background: #4b6cb7;
    }
    .message {
      text-align: center;
      margin-bottom: 15px;
      font-size: 14px;
    }
    .error {
      color: red;
    }
    .success {
      color: green;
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
      }
      .header .user-info {
        flex-wrap: wrap;
        justify-content: center;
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
      <h1>Admin Settings</h1>
      <div class="user-info">
        <i class="fas fa-calendar-alt"></i>
        <span></span>
        <i class="fas fa-bell"></i>
        <a href="admin_settings.php"><img src="<?php echo htmlspecialchars($current_profile_picture); ?>" alt="Profile"></a>
        <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        <span class="status">online</span>
        <a href="admin_dashboard.php?logout=true" class="logout">Logout</a>
      </div>
    </div>

    <!-- Admin Profile Update Form -->
    <div class="settings-form">
      <h2>Update Admin Profile</h2>
      <?php if (isset($error)): ?>
        <div class="message error"><?php echo htmlspecialchars($error); ?></div>
      <?php elseif (isset($success)): ?>
        <div class="message success"><?php echo htmlspecialchars($success); ?></div>
      <?php endif; ?>
      <form method="POST" action="" enctype="multipart/form-data">
        <div class="form-group">
          <label for="profile_picture">Profile Picture</label>
          <img src="<?php echo htmlspecialchars($current_profile_picture); ?>" alt="Current Profile Picture">
          <input type="file" name="profile_picture" accept="image/*">
        </div>
        <div class="form-group">
          <label for="full_name">Full Name</label>
          <input type="text" name="full_name" value="<?php echo htmlspecialchars($current_full_name); ?>" required>
        </div>
        <div class="form-group">
          <label for="email">Email</label>
          <input type="email" name="email" value="<?php echo htmlspecialchars($current_email); ?>" required>
        </div>
        <button type="submit" name="update_profile">Update Profile</button>
      </form>
    </div>

    <!-- System Settings Form -->
    <div class="settings-form">
      <h2>System Settings</h2>
      <form method="POST" action="">
        <div class="form-group">
          <label for="short_term_loan_interest_rate">Short-Term Loan Interest Rate (% per month)</label>
          <input type="number" step="0.01" name="short_term_loan_interest_rate" value="<?php echo htmlspecialchars($settings['short_term_loan_interest_rate'] ?? '10.00'); ?>" required>
        </div>
        <div class="form-group">
          <label for="long_term_loan_interest_rate">Long-Term Loan Interest Rate (% per month)</label>
          <input type="number" step="0.01" name="long_term_loan_interest_rate" value="<?php echo htmlspecialchars($settings['long_term_loan_interest_rate'] ?? '1.50'); ?>" required>
        </div>
        <div class="form-group">
          <label for="long_term_max_loan_multiplier">Long-Term Max Loan Multiplier (x times savings)</label>
          <input type="number" step="1" name="long_term_max_loan_multiplier" value="<?php echo htmlspecialchars($settings['long_term_max_loan_multiplier'] ?? '3'); ?>" required>
        </div>
        <button type="submit" name="update_settings">Update System Settings</button>
      </form>
    </div>
  </div>
</body>
</html>