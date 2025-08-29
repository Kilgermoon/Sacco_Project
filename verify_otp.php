<?php
session_start();

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Set EAT timezone
date_default_timezone_set('Africa/Nairobi');

include 'utils.php';

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    die("Connection failed: " . $conn->connect_error);
}

// Set MySQL timezone to EAT
$conn->query("SET time_zone = '+03:00'");

$error = null;
$success = null;

// Check session
if (!isset($_SESSION['temp_user_id']) || !isset($_SESSION['temp_role']) || $_SESSION['temp_role'] !== 'admin') {
    error_log("Session validation failed: temp_user_id=" . ($_SESSION['temp_user_id'] ?? 'unset') . ", temp_role=" . ($_SESSION['temp_role'] ?? 'unset'));
    header("Location: index.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_otp'])) {
    $entered_otp = isset($_POST['otp']) ? trim($_POST['otp']) : '';
    $user_id = $_SESSION['temp_user_id'];

    // Log input
    error_log("Entered OTP: '$entered_otp', User ID: $user_id, Length: " . strlen($entered_otp));

    if (empty($entered_otp)) {
        $error = "Please enter the OTP!";
    } elseif (!preg_match('/^\d{6}$/', $entered_otp)) {
        $error = "OTP must be a 6-digit number!";
    } else {
        $sql = "SELECT otp, otp_expiry FROM users WHERE id = ? AND role = 'admin'";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log("Prepare failed: " . $conn->error);
            $error = "Database error. Please try again.";
        } else {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();

            if ($user) {
                $current_time = date('Y-m-d H:i:s');
                error_log("Stored OTP: '{$user['otp']}', Expiry: '{$user['otp_expiry']}', Current Time: '$current_time'");
                error_log("OTP Comparison: entered='$entered_otp' vs stored='{$user['otp']}', equal=" . ($entered_otp == $user['otp'] ? 'true' : 'false'));
                error_log("Expiry Check: expiry='{$user['otp_expiry']}' >= current='$current_time', valid=" . ($user['otp_expiry'] >= $current_time ? 'true' : 'false'));

                if ($user['otp'] == $entered_otp && $user['otp_expiry'] >= $current_time) {
                    // OTP is valid, clear OTP from database
                    $sql = "UPDATE users SET otp = NULL, otp_expiry = NULL WHERE id = ?";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();

                    // Set session variables and redirect
                    $_SESSION['user_id'] = $_SESSION['temp_user_id'];
                    $_SESSION['full_name'] = $_SESSION['temp_full_name'];
                    $_SESSION['role'] = $_SESSION['temp_role'];
                    unset($_SESSION['temp_user_id'], $_SESSION['temp_full_name'], $_SESSION['temp_role']);

                    logActivity($conn, $_SESSION['user_id'], 'otp_verified', "Admin verified OTP and logged in");
                    header("Location: admin_dashboard.php");
                    exit();
                } else {
                    $error = $user['otp'] != $entered_otp ? "Invalid OTP! Entered does not match stored." : "OTP has expired!";
                }
            } else {
                $error = "User not found or not an admin!";
                error_log("No user found for ID: $user_id");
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
    <title>Verify OTP - WEMA Empowerment</title>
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

        .button-group {
            display: flex;
            justify-content: space-between;
            margin-top: 15px;
        }

        .button-group button {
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

        .button-group button:hover {
            background: #1e40af;
        }

        .button-group .back-button {
            background: #6b7280;
        }

        .button-group .back-button:hover {
            background: #4b5563;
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

            .button-group button {
                padding: 8px 16px;
                font-size: 12px;
            }
        }
    </style>
</head>
<body>
    <div class="container visible">
        <div class="left-section">
            <h2>Verify OTP</h2>
            <p>A 6-digit code has been sent to your email. Please enter it below.</p>
            <button onclick="window.location.href='index.php'">Back to Login</button>
        </div>
        <div class="form-content">
            <h3>Verify Your OTP</h3>
            <?php if (isset($error)): ?>
                <div class="message error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <form method="POST">
                <input type="hidden" name="verify_otp" value="verify_otp">
                <div class="form-group">
                    <input type="text" name="otp" placeholder="Enter 6-digit OTP" required maxlength="6" pattern="\d{6}">
                </div>
                <div class="button-group">
                    <button type="submit">Verify OTP</button>
                    <button type="button" class="back-button" onclick="window.location.href='index.php'">Back</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>