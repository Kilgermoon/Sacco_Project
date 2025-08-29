<?php
function logActivity($user_id, $user_name, $action, $component, $details) {
  $servername = "localhost";
$username = "root";
$password = "";
$dbname = "u736339932_sacco";

    $conn = new mysqli($servername, $username, $password, $dbname);

    if ($conn->connect_error) {
        return; // Silently fail if database connection fails
    }

    $timestamp = date("Y-m-d H:i:s");
    $sql = "INSERT INTO activity_logs (user_id, user_name, action, component, details, timestamp) VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("isssss", $user_id, $user_name, $action, $component, $details, $timestamp);
    $stmt->execute();
    $stmt->close();
    $conn->close();
}
?>