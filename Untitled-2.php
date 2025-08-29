<?php
session_start();

// Set time zone to EAT
date_default_timezone_set('Africa/Nairobi');

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Include database connection
include 'config.php';

// CSRF Token Generation
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Check if user is logged in
if (!isset($_SESSION['user'])) {
    header("Location: index.php");
    exit();
}

// Check if user has admin role
try {
    $stmt = $conn->prepare("SELECT role, id FROM larkspur_login WHERE email = :email AND status = 'approved'");
    $stmt->bindParam(':email', $_SESSION['user']);
    $stmt->execute();
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || $user['role'] !== 'admin') {
        $_SESSION['error_message'] = "Access denied. You do not have permission to view the settings page.";
        header("Location: index.php");
        exit();
    }
    $_SESSION['user_id'] = $user['id'];
} catch(PDOException $e) {
    $_SESSION['error_message'] = "Error checking user role: " . $e->getMessage();
    error_log("Error checking user role: " . $e->getMessage());
    header("Location: index.php");
    exit();
}

// Fetch user details
try {
    $stmt = $conn->prepare("SELECT username, email, profile_picture FROM larkspur_login WHERE email = :email");
    $stmt->bindParam(':email', $_SESSION['user']);
    $stmt->execute();
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    $username = htmlspecialchars($user['username'] ?? $_SESSION['user']);
    $email = htmlspecialchars($user['email'] ?? $_SESSION['user']);
    $profile_picture = htmlspecialchars($user['profile_picture'] ?? 'images/larkspur.png');
} catch(PDOException $e) {
    $username = htmlspecialchars($_SESSION['user']);
    $email = htmlspecialchars($_SESSION['user']);
    $profile_picture = 'images/larkspur.png';
    error_log("Error fetching user details: " . $e->getMessage());
}

// Log view activity
try {
    $stmt = $conn->prepare("INSERT INTO user_activities (user_id, action, description, timestamp) VALUES (:user_id, 'view', 'Viewed settings page', NOW())");
    $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
    $stmt->execute();
} catch(PDOException $e) {
    error_log("Error logging view activity: " . $e->getMessage());
}

// Handle form submissions
$success_message = $error_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error_message = "Invalid CSRF token.";
        error_log("CSRF validation failed for user ID: {$_SESSION['user_id']}");
    } else {
        // Update Profile Picture
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
            $file_tmp = $_FILES['profile_picture']['tmp_name'];
            $file_name = $_FILES['profile_picture']['name'];
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            $allowed_ext = ['jpg', 'jpeg', 'png', 'gif'];

            if (!in_array($file_ext, $allowed_ext)) {
                $error_message = "Invalid file format. Only JPG, PNG, and GIF are allowed.";
            } elseif ($_FILES['profile_picture']['size'] > 5 * 1024 * 1024) { // 5MB limit
                $error_message = "File size exceeds 5MB limit.";
            } else {
                $new_file_name = 'profile_' . $_SESSION['user_id'] . '_' . time() . '.' . $file_ext;
                $upload_path = 'images/profiles/' . $new_file_name;
                if (!is_dir('images/profiles')) {
                    mkdir('images/profiles', 0755, true);
                }
                if (move_uploaded_file($file_tmp, $upload_path)) {
                    try {
                        $stmt = $conn->prepare("UPDATE larkspur_login SET profile_picture = :profile_picture WHERE id = :user_id");
                        $stmt->bindParam(':profile_picture', $upload_path);
                        $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                        $stmt->execute();
                        $profile_picture = $upload_path;
                        $success_message = "Profile picture updated successfully.";
                        // Log activity
                        $stmt = $conn->prepare("INSERT INTO user_activities (user_id, action, description, timestamp) VALUES (:user_id, 'update', 'Updated profile picture', NOW())");
                        $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                        $stmt->execute();
                    } catch(PDOException $e) {
                        $error_message = "Error updating profile picture: " . $e->getMessage();
                        error_log($error_message);
                    }
                } else {
                    $error_message = "Failed to upload profile picture.";
                    error_log("Failed to upload profile picture for user ID: {$_SESSION['user_id']}");
                }
            }
        }

        // Update Username
        if (isset($_POST['username']) && !empty(trim($_POST['username']))) {
            $new_username = trim(filter_input(INPUT_POST, 'username', FILTER_SANITIZE_STRING));
            if (strlen($new_username) < 3 || strlen($new_username) > 50) {
                $error_message = "Username must be between 3 and 50 characters.";
            } else {
                try {
                    $stmt = $conn->prepare("SELECT id FROM larkspur_login WHERE username = :username AND id != :user_id");
                    $stmt->bindParam(':username', $new_username);
                    $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                    $stmt->execute();
                    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
                        $error_message = "Username is already in use.";
                    } else {
                        $stmt = $conn->prepare("UPDATE larkspur_login SET username = :username WHERE id = :user_id");
                        $stmt->bindParam(':username', $new_username);
                        $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                        $stmt->execute();
                        $username = $new_username;
                        $success_message = "Username updated successfully.";
                        // Log activity
                        $stmt = $conn->prepare("INSERT INTO user_activities (user_id, action, description, timestamp) VALUES (:user_id, 'update', 'Updated username to $new_username', NOW())");
                        $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                        $stmt->execute();
                    }
                } catch(PDOException $e) {
                    $error_message = "Error updating username: " . $e->getMessage();
                    error_log($error_message);
                }
            }
        }

        // Update Email
        if (isset($_POST['email']) && !empty(trim($_POST['email']))) {
            $new_email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL));
            if (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
                $error_message = "Invalid email format.";
            } else {
                try {
                    $stmt = $conn->prepare("SELECT id FROM larkspur_login WHERE email = :email AND id != :user_id");
                    $stmt->bindParam(':email', $new_email);
                    $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                    $stmt->execute();
                    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
                        $error_message = "Email is already in use.";
                    } else {
                        $stmt = $conn->prepare("UPDATE larkspur_login SET email = :email WHERE id = :user_id");
                        $stmt->bindParam(':email', $new_email);
                        $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                        $stmt->execute();
                        $_SESSION['user'] = $new_email;
                        $email = $new_email;
                        $success_message = "Email updated successfully.";
                        // Log activity
                        $stmt = $conn->prepare("INSERT INTO user_activities (user_id, action, description, timestamp) VALUES (:user_id, 'update', 'Updated email to $new_email', NOW())");
                        $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                        $stmt->execute();
                    }
                } catch(PDOException $e) {
                    $error_message = "Error updating email: " . $e->getMessage();
                    error_log($error_message);
                }
            }
        }

        // Update Password
        if (isset($_POST['current_password'], $_POST['new_password'], $_POST['confirm_password'])) {
            $current_password = $_POST['current_password'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];

            if ($new_password !== $confirm_password) {
                $error_message = "New password and confirmation do not match.";
            } elseif (strlen($new_password) < 8 || !preg_match("/[A-Z]/", $new_password) || !preg_match("/[a-z]/", $new_password) || !preg_match("/[0-9]/", $new_password)) {
                $error_message = "New password must be at least 8 characters long and include uppercase, lowercase, and a number.";
            } else {
                try {
                    $stmt = $conn->prepare("SELECT password FROM larkspur_login WHERE id = :user_id");
                    $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                    $stmt->execute();
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!password_verify($current_password, $user['password'])) {
                        $error_message = "Current password is incorrect.";
                    } else {
                        // Check password history to prevent reuse
                        $stmt = $conn->prepare("SELECT password FROM password_history WHERE email = :email ORDER BY created_at DESC LIMIT 3");
                        $stmt->bindParam(':email', $_SESSION['user']);
                        $stmt->execute();
                        $previous_passwords = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        $password_reused = false;
                        foreach ($previous_passwords as $prev) {
                            if (password_verify($new_password, $prev['password'])) {
                                $password_reused = true;
                                break;
                            }
                        }
                        if ($password_reused) {
                            $error_message = "New password cannot be one of your last three passwords.";
                        } else {
                            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                            $stmt = $conn->prepare("UPDATE larkspur_login SET password = :password WHERE id = :user_id");
                            $stmt->bindParam(':password', $hashed_password);
                            $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                            $stmt->execute();
                            // Log to password history
                            $stmt = $conn->prepare("INSERT INTO password_history (email, password, created_at) VALUES (:email, :password, NOW())");
                            $stmt->bindParam(':email', $_SESSION['user']);
                            $stmt->bindParam(':password', $hashed_password);
                            $stmt->execute();
                            $success_message = "Password updated successfully.";
                            // Log activity
                            $stmt = $conn->prepare("INSERT INTO user_activities (user_id, action, description, timestamp) VALUES (:user_id, 'update', 'Updated password', NOW())");
                            $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                            $stmt->execute();
                        }
                    }
                } catch(PDOException $e) {
                    $error_message = "Error updating password: " . $e->getMessage();
                    error_log($error_message);
                }
            }
        }

        // Update Timezone
        if (isset($_POST['timezone']) && !empty(trim($_POST['timezone']))) {
            $new_timezone = trim(filter_input(INPUT_POST, 'timezone', FILTER_SANITIZE_STRING));
            $valid_timezones = DateTimeZone::listIdentifiers();
            if (!in_array($new_timezone, $valid_timezones)) {
                $error_message = "Invalid timezone selected.";
            } else {
                try {
                    // Note: Store timezone in user profile or a dedicated settings table
                    $stmt = $conn->prepare("UPDATE larkspur_login SET timezone = :timezone WHERE id = :user_id");
                    $stmt->bindParam(':timezone', $new_timezone);
                    $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                    $stmt->execute();
                    $success_message = "Timezone updated to $new_timezone successfully.";
                    // Log activity
                    $stmt = $conn->prepare("INSERT INTO user_activities (user_id, action, description, timestamp) VALUES (:user_id, 'update', 'Updated timezone to $new_timezone', NOW())");
                    $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                    $stmt->execute();
                } catch(PDOException $e) {
                    $error_message = "Error updating timezone: " . $e->getMessage();
                    error_log($error_message);
                }
            }
        }

        // Handle logout
        if (isset($_POST['logout'])) {
            try {
                $stmt = $conn->prepare("UPDATE user_activities SET logout_time = NOW() WHERE user_id = :user_id AND logout_time IS NULL AND action = 'login'");
                $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
                $stmt->execute();
            } catch(PDOException $e) {
                error_log("Error logging logout activity: " . $e->getMessage());
            }
            session_destroy();
            header("Location: index.php");
            exit();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Larkspur Admin Settings</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f9fafb;
        }
        .sidebar {
            width: 256px;
            background-color: #1f2937;
            color: white;
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            display: flex;
            flex-direction: column;
            transition: transform 0.3s ease;
        }
        .sidebar img {
            width: 96px;
            height: 96px;
            border: 3px solid #ffffff;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        .sidebar a {
            transition: all 0.2s ease;
            border-radius: 8px;
            margin: 4px 8px;
            padding: 12px;
        }
        .sidebar a:hover {
            background-color: #374151;
        }
        .sidebar a.active {
            background-color: #dc2626;
            color: white;
        }
        .sidebar a.active i {
            color: white;
        }
        .profile-header {
            position: fixed;
            top: 0;
            left: 256px;
            right: 0;
            background: white;
            padding: 1rem 1.5rem;
            display: flex;
            align-items: center;
            gap: 1.5rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            z-index: 20;
        }
        .profile-header img {
            width: 48px;
            height: 48px;
            border: 2px solid #dc2626;
        }
        .main-content {
            margin-left: 256px;
            margin-top: 80px;
            padding: 2.5rem;
            flex-grow: 1;
        }
        .settings-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
            transition: transform 0.2s ease;
        }
        .settings-card:hover {
            transform: translateY(-2px);
        }
        .error-text {
            color: #dc2626;
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }
        .success-text {
            color: #16a34a;
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }
        #profile-picture-preview {
            display: none;
            max-width: 100%;
            height: auto;
        }
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .sidebar.active {
                transform: translateX(0);
            }
            .profile-header {
                left: 0;
            }
            .main-content {
                margin-left: 0;
                margin-top: 80px;
            }
        }
    </style>
</head>
<body class="min-h-screen flex">
    <!-- Sidebar -->
    <div class="sidebar flex flex-col">
        <div class="flex justify-center py-8">
            <img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile" class="rounded-full object-cover">
        </div>
        <nav class="flex-1 px-4">
            <ul class="space-y-2">
                <li>
                    <a href="admin_dashboard.php" class="flex items-center gap-3 px-4 py-3 text-white hover:bg-gray-700 rounded-lg transition-all">
                        <i class="fas fa-tachometer-alt text-red-600"></i> <span>Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="manage_users.php" class="flex items-center gap-3 px-4 py-3 text-white hover:bg-gray-700 rounded-lg transition-all">
                        <i class="fas fa-users-cog text-red-600"></i> <span>Manage Users</span>
                    </a>
                </li>
                <li>
                    <a href="user_activities.php" class="flex items-center gap-3 px-4 py-3 text-white hover:bg-gray-700 rounded-lg transition-all">
                        <i class="fas fa-user-clock text-red-600"></i> <span>User Activities</span>
                    </a>
                </li>
                <li>
                    <a href="rental_totals.php" class="flex items-center gap-3 px-4 py-3 text-white hover:bg-gray-700 rounded-lg transition-all">
                        <i class="fas fa-money-bill-wave text-red-600"></i> <span>Rental Totals</span>
                    </a>
                </li>
                <li>
                    <a href="payment_alerts.php" class="flex items-center gap-3 px-4 py-3 text-white hover:bg-gray-700 rounded-lg transition-all">
                        <i class="fas fa-bell text-red-600"></i> <span>Payment Alerts</span>
                    </a>
                </li>
                <li>
                    <a href="admin_settings.php" class="flex items-center gap-3 px-4 py-3 text-white bg-red-600 rounded-lg transition-all active">
                        <i class="fas fa-cog text-white"></i> <span>Settings</span>
                    </a>
                </li>
            </ul>
        </nav>
    </div>

    <!-- Profile Header -->
    <header class="profile-header">
        <button id="menu-toggle" class="md:hidden text-gray-600 focus:outline-none">
            <i class="fas fa-bars text-2xl"></i>
        </button>
        <img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile" class="rounded-full object-cover">
        <span class="text-gray-800 font-semibold text-lg">Welcome, <?php echo htmlspecialchars($username); ?> (<?php echo htmlspecialchars($email); ?>)</span>
        <form method="POST" class="ml-auto">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <button type="submit" name="logout" class="bg-red-600 text-white px-5 py-2 rounded-lg hover:bg-red-700 transition-all">Logout</button>
        </form>
    </header>

    <!-- Main Content -->
    <div class="main-content">
        <h1 class="text-3xl font-bold text-gray-900 mb-8">Account Settings</h1>
        <?php if ($success_message) { echo "<p class='success-text'>$success_message</p>"; } ?>
        <?php if ($error_message) { echo "<p class='error-text'>$error_message</p>"; } ?>
        <div class="grid grid-cols-1 gap-6">
            <!-- Profile Picture -->
            <div class="settings-card">
                <h2 class="text-xl font-semibold text-gray-900 mb-4">Change Profile Picture</h2>
                <form method="POST" enctype="multipart/form-data" id="profile-picture-form">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <div class="flex items-center gap-4 mb-4">
                        <img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile" id="current-profile-picture" class="w-20 h-20 rounded-full object-cover">
                        <div class="flex-1">
                            <label class="block text-sm font-medium text-gray-700">Upload New Picture (Max 5MB, JPG/PNG/GIF)</label>
                            <input type="file" name="profile_picture" id="profile_picture" accept="image/jpeg,image/png,image/gif" class="mt-1 block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-red-50 file:text-red-600 hover:file:bg-red-100">
                            <img id="profile-picture-preview" class="mt-2 w-20 h-20 rounded-full object-cover">
                        </div>
                    </div>
                    <button type="submit" class="bg-red-600 text-white px-5 py-2 rounded-lg hover:bg-red-700 transition-all">Update Picture</button>
                </form>
            </div>
            <!-- Username -->
            <div class="settings-card">
                <h2 class="text-xl font-semibold text-gray-900 mb-4">Change Username</h2>
                <form method="POST" id="username-form">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <div class="mb-4">
                        <label for="username" class="block text-sm font-medium text-gray-700">New Username</label>
                        <input type="text" name="username" id="username" value="<?php echo htmlspecialchars($username); ?>" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-red-600 focus:ring-red-600 sm:text-sm" required minlength="3" maxlength="50">
                        <p class="error-text hidden" id="username-error">Username must be between 3 and 50 characters.</p>
                    </div>
                    <button type="submit" class="bg-red-600 text-white px-5 py-2 rounded-lg hover:bg-red-700 transition-all">Update Username</button>
                </form>
            </div>
            <!-- Email -->
            <div class="settings-card">
                <h2 class="text-xl font-semibold text-gray-900 mb-4">Change Email</h2>
                <form method="POST" id="email-form">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <div class="mb-4">
                        <label for="email" class="block text-sm font-medium text-gray-700">New Email</label>
                        <input type="email" name="email" id="email" value="<?php echo htmlspecialchars($email); ?>" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-red-600 focus:ring-red-600 sm:text-sm" required>
                        <p class="error-text hidden" id="email-error">Please enter a valid email address.</p>
                    </div>
                    <button type="submit" class="bg-red-600 text-white px-5 py-2 rounded-lg hover:bg-red-700 transition-all">Update Email</button>
                </form>
            </div>
            <!-- Password -->
            <div class="settings-card">
                <h2 class="text-xl font-semibold text-gray-900 mb-4">Change Password</h2>
                <form method="POST" id="password-form">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <div class="mb-4">
                        <label for="current_password" class="block text-sm font-medium text-gray-700">Current Password</label>
                        <input type="password" name="current_password" id="current_password" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-red-600 focus:ring-red-600 sm:text-sm" required>
                    </div>
                    <div class="mb-4">
                        <label for="new_password" class="block text-sm font-medium text-gray-700">New Password</label>
                        <input type="password" name="new_password" id="new_password" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-red-600 focus:ring-red-600 sm:text-sm" required>
                        <p class="error-text hidden" id="new-password-error">Password must be at least 8 characters, including uppercase, lowercase, and a number.</p>
                    </div>
                    <div class="mb-4">
                        <label for="confirm_password" class="block text-sm font-medium text-gray-700">Confirm New Password</label>
                        <input type="password" name="confirm_password" id="confirm_password" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-red-600 focus:ring-red-600 sm:text-sm" required>
                        <p class="error-text hidden" id="confirm-password-error">Passwords do not match.</p>
                    </div>
                    <button type="submit" class="bg-red-600 text-white px-5 py-2 rounded-lg hover:bg-red-700 transition-all">Update Password</button>
                </form>
            </div>
            <!-- Timezone -->
            <div class="settings-card">
                <h2 class="text-xl font-semibold text-gray-900 mb-4">Change Timezone</h2>
                <form method="POST" id="timezone-form">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <div class="mb-4">
                        <label for="timezone" class="block text-sm font-medium text-gray-700">Select Timezone</label>
                        <select name="timezone" id="timezone" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-red-600 focus:ring-red-600 sm:text-sm" required>
                            <option value="">Select a timezone</option>
                            <?php
                            $timezones = DateTimeZone::listIdentifiers();
                            foreach ($timezones as $tz) {
                                echo "<option value='$tz'" . ($tz === 'Africa/Nairobi' ? ' selected' : '') . ">$tz</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <button type="submit" class="bg-red-600 text-white px-5 py-2 rounded-lg hover:bg-red-700 transition-all">Update Timezone</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Mobile menu toggle
        const menuToggle = document.getElementById('menu-toggle');
        const sidebar = document.querySelector('.sidebar');
        menuToggle.addEventListener('click', () => {
            sidebar.classList.toggle('active');
        });

        // Profile picture preview
        const profilePictureInput = document.getElementById('profile_picture');
        const profilePicturePreview = document.getElementById('profile-picture-preview');
        profilePictureInput.addEventListener('change', function() {
            const file = this.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    profilePicturePreview.src = e.target.result;
                    profilePicturePreview.style.display = 'block';
                };
                reader.readAsDataURL(file);
            } else {
                profilePicturePreview.style.display = 'none';
            }
        });

        // Client-side form validation
        const usernameForm = document.getElementById('username-form');
        const emailForm = document.getElementById('email-form');
        const passwordForm = document.getElementById('password-form');

        usernameForm.addEventListener('submit', function(e) {
            const username = document.getElementById('username').value;
            const usernameError = document.getElementById('username-error');
            if (username.length < 3 || username.length > 50) {
                e.preventDefault();
                usernameError.classList.remove('hidden');
            } else {
                usernameError.classList.add('hidden');
            }
        });

        emailForm.addEventListener('submit', function(e) {
            const email = document.getElementById('email').value;
            const emailError = document.getElementById('email-error');
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                e.preventDefault();
                emailError.classList.remove('hidden');
            } else {
                emailError.classList.add('hidden');
            }
        });

        passwordForm.addEventListener('submit', function(e) {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const newPasswordError = document.getElementById('new-password-error');
            const confirmPasswordError = document.getElementById('confirm-password-error');
            const passwordRegex = /^(?=.*[A-Z])(?=.*[a-z])(?=.*\d).{8,}$/;
            let valid = true;

            if (!passwordRegex.test(newPassword)) {
                e.preventDefault();
                newPasswordError.classList.remove('hidden');
                valid = false;
            } else {
                newPasswordError.classList.add('hidden');
            }

            if (newPassword !== confirmPassword) {
                e.preventDefault();
                confirmPasswordError.classList.remove('hidden');
                valid = false;
            } else {
                confirmPasswordError.classList.add('hidden');
            }

            return valid;
        });
    </script>
</body>
</html>