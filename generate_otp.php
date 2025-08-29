<?php
// generate_otp.php
include 'utils.php';

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

function generateDailyOTPs($conn) {
    $current_time = gmdate('Y-m-d H:i:s');
    $expiry_time = gmdate('Y-m-d H:i:s', strtotime('+24 hours'));

    $sql = "SELECT id FROM users WHERE role = 'user'";
    $result = $conn->query($sql);

    while ($user = $result->fetch_assoc()) {
        $otp = sprintf("%05d", mt_rand(0, 99999));
        $sql_update = "UPDATE users SET daily_otp = ?, otp_expiry = ? WHERE id = ?";
        $stmt = $conn->prepare($sql_update);
        $stmt->bind_param("ssi", $otp, $expiry_time, $user['id']);
        $stmt->execute();
        $stmt->close();
    }
}

generateDailyOTPs($conn);
$conn->close();
?>