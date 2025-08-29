<?php
session_start();

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

// Include the helper function for logging activities
include 'utils.php';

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $meeting_id = isset($_POST['meeting_id']) ? (int)$_POST['meeting_id'] : 0;
    $new_attendant_id = isset($_POST['new_attendant']) ? (int)$_POST['new_attendant'] : 0;
    $admin_id = $_SESSION['user_id'];

    if ($meeting_id > 0 && $new_attendant_id > 0) {
        // Verify the meeting exists
        $sql = "SELECT id FROM next_meeting WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $meeting_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            $stmt->close();
            $conn->close();
            header("Location: all_meetings.php?error=Invalid meeting ID");
            exit();
        }
        $stmt->close();

        // Verify the user exists
        $sql = "SELECT id FROM users WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $new_attendant_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            $stmt->close();
            $conn->close();
            header("Location: all_meetings.php?error=Invalid user ID");
            exit();
        }
        $stmt->close();

        // Update the attendant
        $sql = "UPDATE next_meeting SET user_id = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $new_attendant_id, $meeting_id);
        if ($stmt->execute()) {
            // Log the activity
            logActivity($conn, $admin_id, 'update_attendant', "Changed attendant for meeting ID $meeting_id to user ID $new_attendant_id");
            $stmt->close();
            $conn->close();
            header("Location: all_meetings.php?success=Attendant updated successfully");
            exit();
        } else {
            error_log("Failed to update attendant: " . $stmt->error);
            $stmt->close();
            $conn->close();
            header("Location: all_meetings.php?error=Failed to update attendant");
            exit();
        }
    } else {
        $conn->close();
        header("Location: all_meetings.php?error=Invalid input");
        exit();
    }
} else {
    $conn->close();
    header("Location: all_meetings.php");
    exit();
}
?>