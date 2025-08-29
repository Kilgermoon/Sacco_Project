<?php
session_start();

// Redirect to login if no temporary session data
if (!isset($_SESSION['temp_user_id']) || !isset($_SESSION['temp_role']) || $_SESSION['temp_role'] !== 'user') {
    header("Location: index.php");
    exit();
}

// Set UTC timezone
date_default_timezone_set('UTC');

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

// Include the helper function
include 'utils.php';

// Initialize message variable
$error = null;

// Handle OTP verification
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify-otp'])) {
    $otp = isset($_POST['otp']) ? trim($_POST['otp']) : '';
    $user_id = $_SESSION['temp_user_id'];

    if (empty($otp)) {
        $error = "OTP is required!";
    } else {
        // Check OTP
        $sql = "SELECT daily_otp, otp_expiry FROM users WHERE id = ? AND role = 'user'";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $current_time = gmdate('Y-m-d H:i:s');

            if ($user['daily_otp'] === $otp && $user['otp_expiry'] >= $current_time) {
                // OTP is valid, log in the user
                $_SESSION['user_id'] = $_SESSION['temp_user_id'];
                $_SESSION['full_name'] = $_SESSION['temp_full_name'];
                $_SESSION['role'] = $_SESSION['temp_role'];
                unset($_SESSION['temp_user_id'], $_SESSION['temp_full_name'], $_SESSION['temp_role']);
                logActivity($conn, $user_id, 'login_success', "User logged in with daily OTP");
                header("Location: dashboard.php");
                exit();
            } else {
                $error = $user['otp_expiry'] < $current_time ? "OTP has expired!" : "Invalid OTP!";
            }
        } else {
            $error = "User not found!";
        }
        $stmt->close();
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Daily OTP - WEMA Empowerment</title>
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
    <div class="container">
        <div class="left-section">
            <h2>Verify Daily OTP</h2>
            <p>Enter the 5-digit OTP provided by the admin</p>
            <button onclick="window.location.href='index.php'">Back to Login</button>
        </div>
        <div class="form-content">
            <h3>Enter Daily OTP</h3>
            <?php if (isset($error)): ?>
                <div class="message error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <form method="POST">
                <input type="hidden" name="verify-otp" value="verify-otp">
                <div class="form-group">
                    <input type="text" id="otp" name="otp" placeholder="5-Digit OTP" required maxlength="5" pattern="\d{5}">
                </div>
                <div class="signup-button">
                    <button type="submit">Verify OTP</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>