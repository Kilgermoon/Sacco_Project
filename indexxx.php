<?php
session_start();

// Set UTC timezone
date_default_timezone_set('UTC');

// Include the helper function and PHPMailer
include 'utils.php';
require 'vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Initialize message variables
$error = null;
$success = null;

// Check if system is in crash mode
$crash_mode = isset($_SESSION['crash_mode']) ? $_SESSION['crash_mode'] : true;

// Handle Reset Request
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['reset']) && $_GET['reset'] === 'true') {
    $_SESSION['crash_mode'] = false;
    header("Location: index.php");
    exit();
}

// Handle Forgot Password Request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['forgot-password'])) {
    $email = isset($_POST['forgot-email']) ? trim($_POST['forgot-email']) : '';

    if (empty($email)) {
        $error = "Email is required!";
    } else {
        $sql = "SELECT id, full_name, role FROM users WHERE email = ? AND role = 'admin'";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $user_id = $user['id'];
            $code = sprintf("%06d", mt_rand(0, 999999));
            $expires_at = gmdate('Y-m-d H:i:s', strtotime('+10 minutes'));

            $sql = "INSERT INTO password_reset_codes (user_id, code, expires_at) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iss", $user_id, $code, $expires_at);
            if ($stmt->execute()) {
                $mail = new PHPMailer(true);
                try {
                    $mail->isSMTP();
                    $mail->Host = 'smtp.gmail.com';
                    $mail->SMTPAuth = true;
                    $mail->Username = 'wemaempowerment001@gmail.com';
                    $mail->Password = 'your_app_password'; // Replace with valid App Password
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                    $mail->Port = 465;

                    $mail->setFrom('wemaempowerment001@gmail.com', 'WEMA Empowerment');
                    $mail->addAddress($email);
                    $mail->isHTML(true);
                    $mail->Subject = 'Password Reset Verification Code';
                    $mail->Body = "Your 6-digit verification code is: <b>$code</b>. Valid for 10 minutes.";
                    $mail->AltBody = "Your 6-digit verification code is: $code. Valid for 10 minutes.";

                    $mail->send();
                    $_SESSION['temp_reset_user_id'] = $user_id;
                    $_SESSION['temp_reset_email'] = $email;
                    header("Location: change_password.php");
                    exit();
                } catch (Exception $e) {
                    $error = "Failed to send verification code. Error: {$mail->ErrorInfo}";
                }
            } else {
                $error = "Failed to generate verification code.";
            }
        } else {
            $error = "No admin account found with this email!";
        }
        $stmt->close();
    }
}

// Handle Signup
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['signup'])) {
    $fullname = isset($_POST['signup-fullname']) ? trim($_POST['signup-fullname']) : '';
    $email = isset($_POST['signup-email']) ? trim($_POST['signup-email']) : '';
    $password = isset($_POST['signup-password']) ? $_POST['signup-password'] : '';
    $confirm_password = isset($_POST['signup-confirm-password']) ? $_POST['signup-confirm-password'] : '';

    if (!preg_match("/^[a-zA-Z\s]+$/", $fullname)) {
        $error = "Full name should only contain letters and spaces!";
    } elseif (empty($fullname) || empty($email) || empty($password) || empty($confirm_password)) {
        $error = "All fields are required!";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match!";
    } else {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $check_email = "SELECT email FROM users WHERE email = ?";
        $stmt = $conn->prepare($check_email);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $error = "Email already exists!";
        } else {
            $sql = "INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'user')";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sss", $fullname, $email, $hashed_password);
            if ($stmt->execute()) {
                $success = "Signup successful! Please login.";
                $user_id = $conn->insert_id;
                logActivity($conn, $user_id, 'signup', "User signed up with email: $email");
            } else {
                $error = "Signup failed.";
            }
        }
        $stmt->close();
    }
}

// Handle Login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if ($crash_mode) {
        $error = "System Crash Alert! System Crash!";
        $reset_link = "http://localhost/sacco_system/reset.php?reset=true";
        $mail = new PHPMailer(true);
        try {
            $mail->SMTPDebug = 2;
            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = 'wemaempowerment001@gmail.com';
            $mail->Password = 'your_app_password'; // Replace with valid App Password
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port = 465;

            $mail->setFrom('wemaempowerment001@gmail.com', 'WEMA Empowerment');
            $mail->addAddress('masakarobert966@gmail.com');
            $mail->isHTML(true);
            $mail->Subject = 'System Crash Alert - Reset Link';
            $mail->Body = "System crash detected. Reset: <a href='$reset_link'>Reset System</a>";
            $mail->AltBody = "System crash detected. Reset link: $reset_link";

            ob_start();
            $mail->send();
            $debug_output = ob_get_clean();
            file_put_contents('C:\xampp\htdocs\sacco_system\phpmailer_debug.log', date('Y-m-d H:i:s') . "\n" . $debug_output . "\n", FILE_APPEND);
        } catch (Exception $e) {
            $error .= " Failed to send reset email. Error: {$mail->ErrorInfo}";
            file_put_contents('C:\xampp\htdocs\sacco_system\phpmailer_debug.log', date('Y-m-d H:i:s') . "\nError: {$mail->ErrorInfo}\n", FILE_APPEND);
        }
    } else {
        $email = isset($_POST['login-email']) ? trim($_POST['login-email']) : '';
        $password = isset($_POST['login-password']) ? $_POST['login-password'] : '';

        if (empty($email) || empty($password)) {
            $error = "All fields are required!";
        } else {
            $sql = "SELECT id, full_name, password, role FROM users WHERE email = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows > 0) {
                $user = $result->fetch_assoc();
                if (password_verify($password, $user['password'])) {
                    $_SESSION['temp_user_id'] = $user['id'];
                    $_SESSION['temp_full_name'] = $user['full_name'];
                    $_SESSION['temp_role'] = $user['role'];

                    logActivity($conn, $user['id'], 'login_attempt', "User attempted login with email: $email");

                    if ($user['role'] === 'admin') {
                        $otp = sprintf("%06d", mt_rand(0, 999999));
                        $sql = "UPDATE users SET otp = ? WHERE id = ?";
                        $stmt = $conn->prepare($sql);
                        $stmt->bind_param("si", $otp, $user['id']);
                        $stmt->execute();

                        $mail = new PHPMailer(true);
                        try {
                            $mail->isSMTP();
                            $mail->Host = 'smtp.gmail.com';
                            $mail->SMTPAuth = true;
                            $mail->Username = 'wemaempowerment001@gmail.com';
                            $mail->Password = 'your_app_password'; // Replace with valid App Password
                            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                            $mail->Port = 465;

                            $mail->setFrom('wemaempowerment001@gmail.com', 'WEMA Empowerment');
                            $mail->addAddress($email);
                            $mail->isHTML(true);
                            $mail->Subject = 'Your OTP for Admin Login';
                            $mail->Body = "Your 6-digit OTP is: <b>$otp</b>. Enter to verify login.";
                            $mail->AltBody = "Your 6-digit OTP is: $otp. Enter to verify login.";

                            $mail->send();
                            $sql = "SELECT email, full_name FROM users WHERE super_admin = 1";
                            $super_admin_result = $conn->query($sql);
                            while ($super_admin = $super_admin_result->fetch_assoc()) {
                                $super_admin_mail = new PHPMailer(true);
                                $super_admin_mail->isSMTP();
                                $super_admin_mail->Host = 'smtp.gmail.com';
                                $super_admin_mail->SMTPAuth = true;
                                $super_admin_mail->Username = 'wemaempowerment001@gmail.com';
                                $super_admin_mail->Password = 'your_app_password';
                                $super_admin_mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                                $super_admin_mail->Port = 465;

                                $super_admin_mail->setFrom('wemaempowerment001@gmail.com', 'WEMA Empowerment');
                                $super_admin_mail->addAddress($super_admin['email']);
                                $eat_time = date('Y-m-d H:i:s', strtotime('+3 hours'));
                                $super_admin_mail->isHTML(true);
                                $super_admin_mail->Subject = 'Admin Login Notification';
                                $super_admin_mail->Body = "<div style='background-color: #1e40af; padding: 15px; border-radius: 5px;'><p style='color: #ffffff; font-weight: bold;'>Admin login:</p><p style='color: #ffffff;'>Name: {$user['full_name']}</p><p style='color: #ffffff;'>Email: {$email}</p><p style='color: #ffffff;'>Time: {$eat_time} EAT</p></div>";
                                $super_admin_mail->AltBody = "Admin login:\nName: {$user['full_name']}\nEmail: {$email}\nTime: {$eat_time} EAT";

                                $super_admin_mail->send();
                            }
                            header("Location: verify_otp.php");
                            exit();
                        } catch (Exception $e) {
                            $error = "Failed to send OTP. Error: {$mail->ErrorInfo}";
                        }
                    } else {
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['role'] = $user['role'];
                        unset($_SESSION['temp_user_id'], $_SESSION['temp_full_name'], $_SESSION['temp_role']);
                        header("Location: dashboard.php");
                        exit();
                    }
                } else {
                    $error = "Incorrect password!";
                }
            } else {
                $error = "User not found!";
            }
            $stmt->close();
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
  <title>Login & Signup - WEMA Empowerment</title>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Segoe+UI:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }

    body {
      min-height: 100vh;
      background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%);
      display: flex;
      justify-content: center;
      align-items: center;
      overflow: hidden;
    }

    .container {
      background: white;
      border-radius: 25px;
      box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
      width: 100%;
      max-width: 650px;
      display: flex;
      overflow: hidden;
      transition: transform 0.5s ease, opacity 0.5s ease;
    }

    .container.hidden {
      transform: translateY(20px);
      opacity: 0;
      display: none;
    }

    .container.visible {
      transform: translateY(0);
      opacity: 1;
      display: flex;
    }

    .left-section {
      background: url('Uploads/images (5).jpeg') no-repeat center center;
      background-size: cover;
      color: white;
      padding: 40px;
      width: 40%;
      display: flex;
      flex-direction: column;
      justify-content: center;
      border-radius: 25px 0 0 25px;
      position: relative;
    }

    .left-section::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: rgba(0, 0, 0, 0.3);
      border-radius: 25px 0 0 25px;
    }

    .left-section h2,
    .left-section p,
    .left-section button {
      position: relative;
    }

    .left-section h2 {
      font-size: 28px;
      font-weight: 600;
      margin-bottom: 10px;
    }

    .left-section p {
      font-size: 14px;
      opacity: 0.9;
    }

    .left-section button {
      margin-top: 20px;
      background: white;
      color: #1e40af;
      border: 2px solid white;
      padding: 10px 20px;
      border-radius: 25px;
      font-size: 14px;
      font-weight: 500;
      cursor: pointer;
      transition: background 0.3s, color 0.3s;
    }

    .left-section button:hover {
      background: transparent;
      color: white;
    }

    .form-content {
      padding: 40px;
      width: 60%;
      text-align: left;
    }

    h3 {
      font-size: 22px;
      color: #1e40af;
      margin-bottom: 20px;
      font-weight: 600;
    }

    .message {
      padding: 10px;
      margin-bottom: 15px;
      border-radius: 5px;
      font-size: 14px;
      text-align: center;
    }

    .error {
      background-color: #f8d7da;
      color: #721c24;
      border: 1px solid #f5c6cb;
    }

    .crash-alert {
      animation: blink 0.7s infinite !important;
      background-color: #ff0000 !important;
      color: #ffffff !important;
      border: 1px solid #cc0000 !important;
      font-weight: bold !important;
      font-size: 16px;
    }

    @keyframes blink {
      0% { opacity: 1; background-color: #ff0000; }
      50% { opacity: 0; background-color: #cc0000; }
      100% { opacity: 1; background-color: #ff0000; }
    }

    .success {
      background-color: #d4edda;
      color: #155724;
      border: 1px solid #c3e6cb;
    }

    .form-group {
      margin-bottom: 15px;
      text-align: left;
      position: relative;
    }

    .form-group input {
      width: 100%;
      padding: 12px;
      border: 1px solid #e5e7eb;
      border-radius: 10px;
      font-size: 14px;
      transition: border-color 0.3s, box-shadow 0.3s;
    }

    .form-group input:focus {
      outline: none;
      border-color: #3b82f6;
      box-shadow: 0 0 5px rgba(59, 130, 246, 0.2);
    }

    .form-group .password-toggle {
      position: absolute;
      right: 12px;
      top: 50%;
      transform: translateY(-50%);
      cursor: pointer;
      color: #666;
      font-size: 16px;
      transition: color 0.3s;
    }

    .form-group .password-toggle:hover {
      color: #3b82f6;
    }

    .password-strength {
      margin-top: 8px;
      font-size: 12px;
      color: #666;
    }

    .password-strength.weak {
      color: #e3342f;
    }

    .password-strength.medium {
      color: #ffed4a;
    }

    .password-strength.strong {
      color: #38c172;
    }

    .signup-button {
      text-align: right;
      margin-top: 15px;
    }

    .signup-button button {
      background: #3b82f6;
      color: white;
      border: none;
      padding: 10px 20px;
      border-radius: 25px;
      font-size: 14px;
      font-weight: 500;
      cursor: pointer;
      transition: background 0.3s;
    }

    .signup-button button:hover {
      background: #1e40af;
    }

    .forgot-password {
      text-align: left;
      margin-top: 10px;
    }

    .forgot-password a {
      color: #3b82f6;
      font-size: 14px;
      text-decoration: none;
      transition: color 0.3s;
    }

    .forgot-password a:hover {
      color: #1e40af;
      text-decoration: underline;
    }

    @media (max-width: 480px) {
      .container {
        flex-direction: column;
        max-width: 90%;
      }

      .left-section,
      .form-content {
        width: 100%;
        padding: 25px;
      }

      .left-section {
        border-radius: 25px 25px 0 0;
      }

      .form-content {
        border-radius: 0 0 25px 25px;
      }

      h3 {
        font-size: 18px;
      }

      .form-group input {
        padding: 10px;
        font-size: 12px;
      }

      .signup-button button {
        padding: 8px 16px;
        font-size: 12px;
      }
    }
  </style>
</head>
<body>
  <div class="container visible" id="login-form">
    <div class="left-section">
      <h2>Welcome Back!</h2>
      <p>Please enter your personal details to confirm you are a user or an admin</p>
      <button onclick="showSignup()">Sign Up</button>
    </div>
    <div class="form-content">
      <h3>Login to Your Account</h3>
      <?php if (isset($error)): ?>
        <div class="message <?php echo $error === 'System Crash Alert! System Crash!' ? 'crash-alert' : 'error'; ?>"><?php echo htmlspecialchars($error); ?></div>
      <?php elseif (isset($success)): ?>
        <div class="message success"><?php echo htmlspecialchars($success); ?></div>
      <?php endif; ?>
      <form method="POST">
        <input type="hidden" name="login" value="login">
        <div class="form-group">
          <input type="email" id="login-email" name="login-email" placeholder="Email" required>
        </div>
        <div class="form-group">
          <input type="password" id="login-password" name="login-password" placeholder="Password" required>
          <i class="fas fa-eye password-toggle" onclick="togglePassword('login-password')"></i>
        </div>
        <div class="forgot-password">
          <a href="javascript:void(0)" onclick="showForgotPassword()">Forgot Password?</a>
        </div>
        <div class="signup-button">
          <button type="submit">Sign In</button>
        </div>
      </form>
    </div>
  </div>

  <div class="container hidden" id="signup-form">
    <div class="left-section">
      <h2>Create Account!</h2>
      <p>Please enter your personal details to confirm you are a user or an admin</p>
      <button onclick="showLogin()">Sign In</button>
    </div>
    <div class="form-content">
      <h3>Create a New Account</h3>
      <?php if (isset($error)): ?>
        <div class="message <?php echo $error === 'System Crash Alert! System Crash!' ? 'crash-alert' : 'error'; ?>"><?php echo htmlspecialchars($error); ?></div>
      <?php elseif (isset($success)): ?>
        <div class="message success"><?php echo htmlspecialchars($success); ?></div>
      <?php endif; ?>
      <form method="POST">
        <input type="hidden" name="signup" value="signup">
        <div class="form-group">
          <input type="text" id="signup-fullname" name="signup-fullname" placeholder="Name" required>
        </div>
        <div class="form-group">
          <input type="email" id="signup-email" name="signup-email" placeholder="Email" required>
        </div>
        <div class="form-group">
          <input type="password" id="signup-password" name="signup-password" placeholder="Password" required onkeyup="checkPasswordStrength()">
          <i class="fas fa-eye password-toggle" onclick="togglePassword('signup-password')"></i>
          <div id="password-strength" class="password-strength"></div>
        </div>
        <div class="form-group">
          <input type="password" id="signup-confirm-password" name="signup-confirm-password" placeholder="Confirm Password" required>
          <i class="fas fa-eye password-toggle" onclick="togglePassword('signup-confirm-password')"></i>
        </div>
        <div class="signup-button">
          <button type="submit">Sign Up</button>
        </div>
      </form>
    </div>
  </div>

  <div class="container hidden" id="forgot-password-form">
    <div class="left-section">
      <h2>Reset Password</h2>
      <p>Enter your admin email to receive a verification code</p>
      <button onclick="showLogin()">Back to Login</button>
    </div>
    <div class="form-content">
      <h3>Forgot Password</h3>
      <?php if (isset($error)): ?>
        <div class="message <?php echo $error === 'System Crash Alert! System Crash!' ? 'crash-alert' : 'error'; ?>"><?php echo htmlspecialchars($error); ?></div>
      <?php elseif (isset($success)): ?>
        <div class="message success"><?php echo htmlspecialchars($success); ?></div>
      <?php endif; ?>
      <form method="POST">
        <input type="hidden" name="forgot-password" value="forgot-password">
        <div class="form-group">
          <input type="email" id="forgot-email" name="forgot-email" placeholder="Admin Email" required>
        </div>
        <div class="signup-button">
          <button type="submit">Send Verification Code</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function showLogin() {
      document.getElementById('login-form').classList.remove('hidden');
      document.getElementById('login-form').classList.add('visible');
      document.getElementById('signup-form').classList.remove('visible');
      document.getElementById('signup-form').classList.add('hidden');
      document.getElementById('forgot-password-form').classList.remove('visible');
      document.getElementById('forgot-password-form').classList.add('hidden');
    }

    function showSignup() {
      document.getElementById('login-form').classList.remove('visible');
      document.getElementById('login-form').classList.add('hidden');
      document.getElementById('signup-form').classList.remove('hidden');
      document.getElementById('signup-form').classList.add('visible');
      document.getElementById('forgot-password-form').classList.remove('visible');
      document.getElementById('forgot-password-form').classList.add('hidden');
    }

    function showForgotPassword() {
      document.getElementById('login-form').classList.remove('visible');
      document.getElementById('login-form').classList.add('hidden');
      document.getElementById('signup-form').classList.remove('visible');
      document.getElementById('signup-form').classList.add('hidden');
      document.getElementById('forgot-password-form').classList.remove('hidden');
      document.getElementById('forgot-password-form').classList.add('visible');
    }

    function togglePassword(fieldId) {
      const field = document.getElementById(fieldId);
      const icon = field.nextElementSibling;
      if (field.type === 'password') {
        field.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
      } else {
        field.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
      }
    }

    function checkPasswordStrength() {
      const password = document.getElementById('signup-password').value;
      const strengthText = document.getElementById('password-strength');
      let strength = 0;
      if (password.length >= 8) strength++;
      if (password.match(/[A-Z]/)) strength++;
      if (password.match(/[0-9]/)) strength++;
      if (password.match(/[^A-Za-z0-9]/)) strength++;

      if (password.length === 0) {
        strengthText.textContent = '';
        strengthText.className = 'password-strength';
      } else if (strength <= 1) {
        strengthText.textContent = 'Weak';
        strengthText.className = 'password-strength weak';
      } else if (strength <= 3) {
        strengthText.textContent = 'Medium';
        strengthText.className = 'password-strength medium';
      } else {
        strengthText.textContent = 'Strong';
        strengthText.className = 'password-strength strong';
      }
    }
  </script>
</body>
</html>