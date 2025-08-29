<?php
session_start();

// Set UTC timezone
date_default_timezone_set('UTC');

// Include PHPMailer
require 'vendor/autoload.php'; // Ensure PHPMailer is installed via Composer
// For manual installation, uncomment the following and comment out the above line:
// require 'PHPMailer/src/PHPMailer.php';
// require 'PHPMailer/src/SMTP.php';
// require 'PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Database connection
// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "u736339932_sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    die("Connection failed: " . $conn->connect_error);
}

// Initialize message variables
$error = null;
$success = null;

// Check if user is authorized to reset password
if (!isset($_SESSION['temp_reset_user_id']) || !isset($_SESSION['temp_reset_email'])) {
    error_log("Unauthorized access to change_password.php: Session variables missing");
    header("Location: index.php");
    exit();
}

$user_id = (int)$_SESSION['temp_reset_user_id'];
$email = $_SESSION['temp_reset_email'];
error_log("Change password attempt for user_id: $user_id, email: $email");

// Handle Verification Code Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify-code'])) {
    $code = trim($_POST['verification-code']);

    if (empty($code)) {
        $error = "Verification code is required!";
    } elseif (!preg_match("/^\d{6}$/", $code)) {
        $error = "Verification code must be a 6-digit number!";
    } else {
        // Log the code being checked
        error_log("Verifying code: $code for user_id: $user_id");

        // Check if code is valid using UTC_TIMESTAMP()
        $sql = "SELECT id, code, expires_at, used FROM password_reset_codes WHERE user_id = ? AND code = ? AND used = FALSE AND expires_at > UTC_TIMESTAMP()";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log("Prepare failed: " . $conn->error);
            $error = "Database error. Please try again.";
        } else {
            $stmt->bind_param("is", $user_id, $code);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                error_log("Valid code found: ID {$row['id']}, expires_at: {$row['expires_at']}");

                // Mark code as used
                $sql = "UPDATE password_reset_codes SET used = TRUE WHERE id = ?";
                $update_stmt = $conn->prepare($sql);
                $update_stmt->bind_param("i", $row['id']);
                if ($update_stmt->execute()) {
                    $_SESSION['verified_reset'] = true;
                    error_log("Code marked as used for user_id: $user_id");
                } else {
                    error_log("Failed to mark code as used: " . $update_stmt->error);
                    $error = "Failed to process code. Please try again.";
                }
                $update_stmt->close();
            } else {
                // Log why the code was invalid
                $sql = "SELECT id, code, expires_at, used FROM password_reset_codes WHERE user_id = ? AND code = ?";
                $debug_stmt = $conn->prepare($sql);
                $debug_stmt->bind_param("is", $user_id, $code);
                $debug_stmt->execute();
                $debug_result = $debug_stmt->get_result();
                if ($debug_result->num_rows > 0) {
                    $row = $debug_result->fetch_assoc();
                    error_log("Code exists but invalid: ID {$row['id']}, used: {$row['used']}, expires_at: {$row['expires_at']}");
                    if ($row['used']) {
                        $error = "This verification code has already been used!";
                    } elseif (strtotime($row['expires_at']) <= time()) {
                        $error = "Verification code has expired!";
                    }
                } else {
                    error_log("No matching code found for user_id: $user_id, code: $code");
                    $error = "Invalid verification code!";
                }
                $debug_stmt->close();
            }
            $stmt->close();
        }
    }
}

// Handle Password Reset Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset-password']) && isset($_SESSION['verified_reset'])) {
    $new_password = $_POST['new-password'];
    $confirm_password = $_POST['confirm-password'];

    if (empty($new_password) || empty($confirm_password)) {
        $error = "All fields are required!";
    } elseif ($new_password !== $confirm_password) {
        $error = "Passwords do not match!";
    } elseif (strlen($new_password) < 8 || !preg_match("/[A-Z]/", $new_password) || !preg_match("/[0-9]/", $new_password) || !preg_match("/[^A-Za-z0-9]/", $new_password)) {
        $error = "Password must be at least 8 characters long, contain an uppercase letter, a number, and a special character!";
    } else {
        // Hash the new password
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

        // Update user's password
        $sql = "UPDATE users SET password = ? WHERE id = ? AND email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sis", $hashed_password, $user_id, $email);
        if ($stmt->execute()) {
            $success = "Password reset successful! Please login with your new password.";
            error_log("Password reset successful for user_id: $user_id");
            // Clear session variables
            unset($_SESSION['temp_reset_user_id'], $_SESSION['temp_reset_email'], $_SESSION['verified_reset']);
            // Redirect to login after 3 seconds
            header("Refresh: 3; URL=index.php");
        } else {
            error_log("Password reset failed: " . $stmt->error);
            $error = "Failed to reset password. Please try again.";
        }
        $stmt->close();
    }
}

// Handle Resend Code Request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend-code'])) {
    // Invalidate previous codes
    $sql = "UPDATE password_reset_codes SET used = TRUE WHERE user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    error_log("Invalidated previous codes for user_id: $user_id");

    // Generate new 6-digit code
    $code = sprintf("%06d", mt_rand(0, 999999));
    $expires_at = gmdate('Y-m-d H:i:s', strtotime('+10 minutes')); // UTC

    // Store new code
    $sql = "INSERT INTO password_reset_codes (user_id, code, expires_at) VALUES (?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iss", $user_id, $code, $expires_at);
    if ($stmt->execute()) {
        error_log("New code generated: $code for user_id: $user_id, expires_at: $expires_at");
        // Send new code via email
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = 'wemaempowerment001@gmail.com';
            $mail->Password = 'cpkkjcmrzeuughuh';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port = 465;

            $mail->setFrom('wemaempowerment001@gmail.com', 'WEMA Empowerment');
            $mail->addAddress($email);

            $mail->isHTML(true);
            $mail->Subject = 'Password Reset Verification Code';
            $mail->Body = "Your new 6-digit verification code is: <b>$code</b>. This code is valid for 10 minutes.";
            $mail->AltBody = "Your new 6-digit verification code is: $code. This code is valid for 10 minutes.";

            $mail->send();
            $success = "New verification code sent to your email!";
            error_log("New code sent to email: $email");
        } catch (Exception $e) {
            error_log("Failed to send email: {$mail->ErrorInfo}");
            $error = "Failed to send verification code. Error: {$mail->ErrorInfo}";
        }
    } else {
        error_log("Failed to store new code: " . $stmt->error);
        $error = "Failed to generate new verification code. Please try again.";
    }
    $stmt->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Change Password - WEMA Empowerment</title>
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

    .submit-button {
      text-align: right;
      margin-top: 15px;
    }

    .submit-button button {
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

    .submit-button button:hover {
      background: #1e40af;
    }

    .resend-link {
      text-align: left;
      margin-top: 10px;
    }

    .resend-link a {
      color: #3b82f6;
      font-size: 14px;
      text-decoration: none;
      transition: color 0.3s;
    }

    .resend-link a:hover {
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

      .submit-button button {
        padding: 8px 16px;
        font-size: 12px;
      }
    }
  </style>
</head>
<body>
  <div class="container">
    <div class="left-section">
      <h2>Change Password</h2>
      <p>Verify your identity to reset your password</p>
      <button onclick="window.location.href='index.php'">Back to Login</button>
    </div>
    <div class="form-content">
      <h3><?php echo isset($_SESSION['verified_reset']) ? 'Set New Password' : 'Verify Code'; ?></h3>
      <?php if (isset($error)): ?>
        <div class="message error"><?php echo htmlspecialchars($error); ?></div>
      <?php elseif (isset($success)): ?>
        <div class="message success"><?php echo htmlspecialchars($success); ?></div>
      <?php endif; ?>

      <?php if (!isset($_SESSION['verified_reset'])): ?>
        <!-- Verification Code Form -->
        <form method="POST">
          <input type="hidden" name="verify-code" value="verify-code">
          <div class="form-group">
            <input type="text" id="verification-code" name="verification-code" placeholder="Enter 6-digit Code" required maxlength="6">
          </div>
          <div class="submit-button">
            <button type="submit">Verify Code</button>
          </div>
          <div class="resend-link">
            <a href="javascript:void(0)" onclick="resendCode()">Resend Code</a>
          </div>
        </form>
        <form method="POST" id="resend-code-form" style="display: none;">
          <input type="hidden" name="resend-code" value="resend-code">
        </form>
      <?php else: ?>
        <!-- Password Reset Form -->
        <form method="POST">
          <input type="hidden" name="reset-password" value="reset-password">
          <div class="form-group">
            <input type="password" id="new-password" name="new-password" placeholder="New Password" required onkeyup="checkPasswordStrength()">
            <i class="fas fa-eye password-toggle" onclick="togglePassword('new-password')"></i>
            <div id="password-strength" class="password-strength"></div>
          </div>
          <div class="form-group">
            <input type="password" id="confirm-password" name="confirm-password" placeholder="Confirm Password" required>
            <i class="fas fa-eye password-toggle" onclick="togglePassword('confirm-password')"></i>
          </div>
          <div class="submit-button">
            <button type="submit">Reset Password</button>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <script>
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
      const password = document.getElementById('new-password').value;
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

    function resendCode() {
      document.getElementById('resend-code-form').submit();
    }
  </script>
</body>
</html>