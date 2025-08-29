<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "u736339932_sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

// Initialize message variables
$error = isset($_SESSION['error']) ? $_SESSION['error'] : null;
$success = isset($_SESSION['success']) ? $_SESSION['success'] : null;
unset($_SESSION['error'], $_SESSION['success']);

// Fetch profile picture from database
$user_id = (int)$_SESSION['user_id'];
$sql = "SELECT profile_picture FROM users WHERE id = ?";
$stmt_profile = $conn->prepare($sql);
$stmt_profile->bind_param("i", $user_id);
$stmt_profile->execute();
$result = $stmt_profile->get_result();
$user = $result->fetch_assoc();
$stmt_profile->close();
$profile_picture = $user['profile_picture'] ? htmlspecialchars($user['profile_picture']) : 'https://via.placeholder.com/30';

// Handle group registration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_group'])) {
    $group_name = trim($_POST['group_name'] ?? '');

    if (empty($group_name)) {
        $_SESSION['error'] = "Group name is required!";
    } elseif (strlen($group_name) < 3 || strlen($group_name) > 255) {
        $_SESSION['error'] = "Group name must be between 3 and 255 characters!";
    } else {
        $conn->begin_transaction();
        try {
            $sql = "INSERT INTO groups (group_name, created_by, created_at) VALUES (?, ?, NOW())";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("si", $group_name, $user_id);
            $stmt->execute();
            $group_id = $conn->insert_id;
            $conn->commit();
            $_SESSION['success'] = "Group '$group_name' registered successfully!";
            header("Location: registergroup.php");
            exit();
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error'] = "Failed to register group: Group name may already exist.";
        }
        $stmt->close();
    }
}

// Handle member registration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_member'])) {
    $group_id = (int)($_POST['group_id'] ?? 0);
    $member_no = (int)($_POST['member_no'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $id_no = trim($_POST['id_no'] ?? '');
    $contact = trim($_POST['contact'] ?? '');
    $next_of_kin = trim($_POST['next_of_kin'] ?? '');
    $reg_fee = (float)($_POST['reg_fee'] ?? 0.00);
    $book_fee = (float)($_POST['book_fee'] ?? 0.00);
    $created_at = trim($_POST['created_at'] ?? '');

    if (empty($group_id) || empty($name) || empty($id_no) || empty($contact) || empty($next_of_kin)) {
        $_SESSION['error'] = "All fields except Registration Date are required!";
    } elseif ($member_no <= 0) {
        $_SESSION['error'] = "Member ID/No must be a positive number!";
    } elseif ($reg_fee <= 0 || $book_fee <= 0) {
        $_SESSION['error'] = "Fees must be greater than 0!";
    } elseif (!preg_match('/^\d{7,10}$/', $id_no)) {
        $_SESSION['error'] = "ID number must be 7-10 digits!";
    } elseif (!preg_match('/^\+?\d{10,12}$/', $contact)) {
        $_SESSION['error'] = "Contact must be a valid phone number (10-12 digits)!";
    } elseif (!empty($created_at) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $created_at)) {
        $_SESSION['error'] = "Registration date must be a valid date in YYYY-MM-DD format!";
    } else {
        $sql = "SELECT id FROM groups WHERE id = ? AND created_by = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $group_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            $_SESSION['error'] = "Invalid group selected!";
        } else {
            // Check if member_no is unique within the group
            $sql = "SELECT member_id FROM member_numbers WHERE group_id = ? AND member_no = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ii", $group_id, $member_no);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $_SESSION['error'] = "Member ID/No $member_no is already used in this group!";
            } else {
                $conn->begin_transaction();
                try {
                    // Insert into members table
                    $created_at_value = !empty($created_at) ? $created_at . ' 00:00:00' : date('Y-m-d H:i:s');
                    $sql = "INSERT INTO members (group_id, name, id_no, contact, next_of_kin, reg_fee, book_fee, created_at) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("issssdds", $group_id, $name, $id_no, $contact, $next_of_kin, $reg_fee, $book_fee, $created_at_value);
                    $stmt->execute();
                    $member_id = $conn->insert_id;

                    // Insert into member_numbers table
                    $sql = "INSERT INTO member_numbers (member_id, group_id, member_no) VALUES (?, ?, ?)";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("iii", $member_id, $group_id, $member_no);
                    $stmt->execute();

                    $conn->commit();
                    $_SESSION['success'] = "Member '$name' added successfully!";
                    header("Location: grouplists.php?group_id=$group_id");
                    exit();
                } catch (Exception $e) {
                    $conn->rollback();
                    $_SESSION['error'] = "Failed to add member: ID number may already exist.";
                }
            }
        }
        $stmt->close();
    }
}

// Handle member edit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_member'])) {
    $member_id = (int)($_POST['member_id'] ?? 0);
    $group_id = (int)($_POST['group_id'] ?? 0);
    $member_no = (int)($_POST['member_no'] ?? 0);
    $new_id_no = trim($_POST['id_no'] ?? '');
    $new_name = trim($_POST['name'] ?? '');
    $new_date = trim($_POST['new_date'] ?? '');

    if (empty($member_id) || empty($group_id)) {
        $_SESSION['error'] = "Invalid member or group!";
    } elseif ($member_no <= 0) {
        $_SESSION['error'] = "Member ID/No must be a positive number!";
    } elseif (empty($new_id_no) || empty($new_name)) {
        $_SESSION['error'] = "ID number and name are required!";
    } elseif (!preg_match('/^\d{7,10}$/', $new_id_no)) {
        $_SESSION['error'] = "ID number must be 7-10 digits!";
    } elseif (empty($new_date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $new_date)) {
        $_SESSION['error'] = "Please provide a valid date in YYYY-MM-DD format!";
    } elseif (strtotime($new_date) > time()) {
        $_SESSION['error'] = "Date cannot be in the future!";
    } else {
        $conn->begin_transaction();
        try {
            // Verify member belongs to the group and group is created by the user
            $sql = "SELECT m.id FROM members m JOIN groups g ON m.group_id = g.id WHERE m.id = ? AND m.group_id = ? AND g.created_by = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iii", $member_id, $group_id, $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows === 0) {
                throw new Exception("Invalid member or group!");
            }

            // Check if new id_no is unique (excluding current member)
            $sql = "SELECT id FROM members WHERE id_no = ? AND id != ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("si", $new_id_no, $member_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                throw new Exception("ID number already exists!");
            }

            // Check if member_no is already used in the group (excluding current member)
            $sql = "SELECT member_id, member_no FROM member_numbers WHERE group_id = ? AND member_no = ? AND member_id != ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iii", $group_id, $member_no, $member_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $existing_member = $result->fetch_assoc();

            if ($existing_member) {
                // Swap member_no values using a temporary value
                $existing_member_id = $existing_member['member_id'];
                $current_member_no = (int)$_POST['current_member_no'] ?? 0; // Hidden input to store original member_no
                $temp_member_no = -($member_no + $current_member_no); // Use a negative number unlikely to exist

                // Step 1: Set existing member's member_no to temporary value
                $sql = "UPDATE member_numbers SET member_no = ? WHERE member_id = ? AND group_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("iii", $temp_member_no, $existing_member_id, $group_id);
                $stmt->execute();

                // Step 2: Update current member's member_no to the new value
                $sql = "UPDATE member_numbers SET member_no = ? WHERE member_id = ? AND group_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("iii", $member_no, $member_id, $group_id);
                $stmt->execute();

                // Step 3: Update existing member's member_no to the current member's old value
                $sql = "UPDATE member_numbers SET member_no = ? WHERE member_id = ? AND group_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("iii", $current_member_no, $existing_member_id, $group_id);
                $stmt->execute();
            } else {
                // Update member_no normally if no conflict
                $sql = "UPDATE member_numbers SET member_no = ? WHERE member_id = ? AND group_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("iii", $member_no, $member_id, $group_id);
                $stmt->execute();
            }

            // Update members table
            $sql = "UPDATE members SET id_no = ?, name = ?, created_at = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $new_date_value = $new_date . ' 00:00:00';
            $stmt->bind_param("sssi", $new_id_no, $new_name, $new_date_value, $member_id);
            $stmt->execute();

            $conn->commit();
            $_SESSION['success'] = "Member details updated successfully!";
            header("Location: registergroup.php?group_id=$group_id");
            exit();
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error'] = "Failed to update member: " . $e->getMessage();
        }
        $stmt->close();
    }
}

// Fetch all groups created by the user
$sql = "SELECT id, group_name, created_at FROM groups WHERE created_by = ? ORDER BY group_name";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$groups_result = $stmt->get_result();
$groups = $groups_result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Fetch members for the selected group
$selected_group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : (isset($_POST['group_id']) ? (int)$_POST['group_id'] : (count($groups) > 0 ? $groups[0]['id'] : 0));
$members = [];
$selected_group_name = '';
$group_creation_date = '';
$next_member_no = 1; // Default for new groups
if ($selected_group_id > 0) {
    $sql = "SELECT group_name, created_at FROM groups WHERE id = ? AND created_by = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $selected_group_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $group_data = $result->fetch_assoc();
        $selected_group_name = htmlspecialchars($group_data['group_name']);
        $group_creation_date = htmlspecialchars(date('d M Y', strtotime($group_data['created_at'])));
        $sql = "SELECT m.*, mn.member_no 
                FROM members m 
                LEFT JOIN member_numbers mn ON m.id = mn.member_id AND m.group_id = mn.group_id 
                WHERE m.group_id = ? 
                ORDER BY mn.member_no ASC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $selected_group_id);
        $stmt->execute();
        $members_result = $stmt->get_result();
        $members = $members_result->fetch_all(MYSQLI_ASSOC);
        // Calculate next available member_no
        $sql = "SELECT COALESCE(MAX(member_no), 0) + 1 AS next_member_no FROM member_numbers WHERE group_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $selected_group_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $next_member_no = $result->fetch_assoc()['next_member_no'];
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
  <title>Register Group</title>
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
      background: #f0f2f5;
      display: flex;
      flex-direction: column;
      min-height: 100vh;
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
      position: sticky;
      top: 0;
      z-index: 100;
      margin: 0 30px;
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
    .content-wrapper {
      flex: 1;
      padding: 30px;
      overflow-y: auto;
      scrollbar-width: thin;
      scrollbar-color: rgba(0,0,0,0.3) rgba(0,0,0,0.1);
    }
    .content-wrapper::-webkit-scrollbar {
      width: 8px;
    }
    .content-wrapper::-webkit-scrollbar-track {
      background: rgba(0,0,0,0.1);
      border-radius: 4px;
    }
    .content-wrapper::-webkit-scrollbar-thumb {
      background: rgba(0,0,0,0.3);
      border-radius: 4px;
    }
    .content-wrapper::-webkit-scrollbar-thumb:hover {
      background: rgba(0,0,0,0.5);
    }
    .form-container, .members-table, .group-details {
      background: white;
      padding: 25px;
      border-radius: 10px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.05);
      max-width: 1000px;
      margin: 0 auto 30px;
    }
    .form-container h2, .members-table h2, .group-details h3 {
      font-size: 22px;
      color: #333;
      margin-bottom: 20px;
      font-weight: 600;
    }
    .group-details p {
      font-size: 14px;
      margin-bottom: 10px;
    }
    .form-group {
      margin-bottom: 20px;
    }
    .form-group label {
      display: block;
      margin-bottom: 8px;
      font-weight: 500;
      color: #333;
      font-size: 14px;
    }
    .form-group input, .form-group select {
      width: 100%;
      padding: 12px;
      border: 1px solid #ddd;
      border-radius: 8px;
      font-size: 14px;
      transition: border-color 0.3s;
    }
    .form-group input:focus, .form-group select:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
    }
    .form-row {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
      gap: 15px;
      margin-bottom: 20px;
    }
    button, .add-btn, .edit-btn, .cancel-btn {
      padding: 12px;
      border: none;
      border-radius: 8px;
      font-size: 16px;
      font-weight: 500;
      cursor: pointer;
      transition: background 0.3s, transform 0.1s;
    }
    button, .add-btn {
      background: #1a2a6c;
      color: white;
      width: 100%;
    }
    button:hover, .add-btn:hover {
      background: #4b6cb7;
      transform: translateY(-2px);
    }
    .edit-btn {
      background: #28a745;
      color: white;
      padding: 8px 20px;
      font-size: 13px;
    }
    .edit-btn:hover {
      background: #218838;
      transform: translateY(-2px);
    }
    .cancel-btn {
      background: #6c757d;
      color: white;
      padding: 8px 20px;
      font-size: 13px;
    }
    .cancel-btn:hover {
      background: #5a6268;
      transform: translateY(-2px);
    }
    .message {
      text-align: center;
      margin-bottom: 20px;
      padding: 10px;
      border-radius: 5px;
      font-size: 14px;
    }
    .error {
      color: #721c24;
      background: #f8d7da;
      border: 1px solid #f5c6cb;
    }
    .success {
      color: #155724;
      background: #d4edda;
      border: 1px solid #c3e6cb;
    }
    .search-container {
      position: relative;
      margin-bottom: 20px;
      max-width: 300px;
    }
    .search-container input {
      padding: 10px;
      border: 1px solid #ddd;
      border-radius: 8px;
      font-size: 14px;
      width: 100%;
    }
    .search-container input:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
    }
    .search-results {
      position: absolute;
      top: calc(100% + 5px);
      left: 0;
      right: 0;
      background: white;
      border-radius: 8px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.2);
      max-height: 300px;
      overflow-y: auto;
      z-index: 1000;
      display: none;
    }
    .search-result-item {
      padding: 10px;
      cursor: pointer;
      transition: background 0.2s ease;
      font-size: 14px;
      border-bottom: 1px solid #e0e0e0;
    }
    .search-result-item:last-child {
      border-bottom: none;
    }
    .search-result-item:hover {
      background: #f8f9fa;
    }
    .search-result-item.selected {
      background: #1a2a6c;
      color: white;
    }
    .table-container {
      max-height: 400px;
      overflow-y: auto;
      position: relative;
      margin-top: 20px;
      border: 1px solid #e0e0e0;
      border-radius: 8px;
    }
    .members-table table {
      width: 100%;
      border-collapse: collapse;
    }
    .members-table table th, .members-table table td {
      padding: 15px;
      border: 1px solid #e0e0e0;
      text-align: left;
      font-size: 14px;
    }
    .members-table table th {
      background: #1a2a6c;
      color: white;
      font-weight: 600;
      position: sticky;
      top: 0;
      z-index: 10;
    }
    .members-table table tr:nth-child(even) {
      background: #f8f9fa;
    }
    .modal {
      display: none;
      position: fixed;
      z-index: 1000;
      left: 0;
      top: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.5);
      justify-content: center;
      align-items: center;
    }
    .modal-content {
      background: white;
      padding: 25px;
      border-radius: 10px;
      max-width: 600px;
      width: 90%;
      box-shadow: 0 4px 15px rgba(0,0,0,0.2);
      max-height: 80vh;
      overflow-y: auto;
    }
    .modal-content h2, .modal-content h3 {
      font-size: 22px;
      color: #333;
      margin-bottom: 20px;
      font-weight: 600;
    }
    .modal-content .close {
      float: right;
      font-size: 24px;
      cursor: pointer;
      color: #ff4d4d;
    }
    .modal-content .close:hover {
      color: #cc0000;
    }
    .modal-content .form-group {
      margin-bottom: 20px;
    }
    .modal-content .form-group label {
      display: block;
      margin-bottom: 8px;
      font-weight: 500;
      color: #333;
      font-size: 14px;
    }
    .modal-content .form-group input {
      width: 100%;
      padding: 12px;
      border: 1px solid #ddd;
      border-radius: 8px;
      font-size: 14px;
      transition: border-color 0.3s;
    }
    .modal-content .form-group input:focus {
      outline: none;
      border-color: #1a2a6c;
      box-shadow: 0 0 5px rgba(26, 42, 108, 0.2);
    }
    .modal-content button {
      width: auto;
      padding: 12px 20px;
      border: none;
      border-radius: 8px;
      background: #1a2a6c;
      color: white;
      font-size: 16px;
      font-weight: 500;
      cursor: pointer;
      transition: background 0.3s, transform 0.1s;
    }
    .modal-content button:hover {
      background: #4b6cb7;
      transform: translateY(-2px);
    }
    .modal-buttons {
      display: flex;
      gap: 10px;
      justify-content: flex-end;
      margin-top: 20px;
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
        margin: 0 20px;
      }
      .header .user-info {
        flex-wrap: wrap;
        justify-content: center;
      }
      .content-wrapper {
        padding: 20px;
      }
      .table-container {
        max-height: 300px;
      }
      .members-table table {
        font-size: 12px;
      }
      .members-table table th, .members-table table td {
        padding: 10px;
      }
      .members-table table .edit-btn {
        min-width: 100px;
        padding: 6px 12px;
        font-size: 12px;
      }
      .form-row {
        grid-template-columns: 1fr;
      }
      .search-container input {
        max-width: 100%;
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
      .header {
        margin: 0 10px;
      }
      .content-wrapper {
        padding: 10px;
      }
      .table-container {
        max-height: 250px;
      }
      .members-table table .edit-btn {
        min-width: 90px;
        padding: 5px 10px;
        font-size: 11px;
      }
     
      .sidebar ul {
        max-height: 300px;
      }
    }
  </style>
</head>
<body>
  <div class="sidebar">
    <h2>WEMA EMPOWERMENT</h2>
    <ul>
            <li><a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="registergroup.php"><i class="fas fa-users"></i> Groups</a></li>
            <li><a href="grouplists.php"><i class="fas fa-list"></i> Group Lists</a></li>
            <li><a href="mass_entry.php"><i class="fas fa-file-import"></i> Mass Entry</a></li>
            <li><a href="mass_entry_history.php"><i class="fas fa-history"></i> Entry History</a></li>
            <li><a href="booster.php"><i class="fas fa-rocket"></i> Booster</a></li>
            <li><a href="shorttermloans.php"><i class="fas fa-money-bill-wave"></i> Short-Term Loans</a></li>
            <li><a href="longtermloans.php"><i class="fas fa-hand-holding-usd"></i> Long-Term Loans</a></li>
            <li><a href="loan_payments.php"><i class="fas fa-credit-card"></i> Loan Payments</a></li>
            <li><a href="advance_loan.php"><i class="fas fa-arrow-right"></i> Advance → Loan</a></li>
            <li><a href="project.php"><i class="fas fa-project-diagram"></i> Projects</a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
        </ul>
  </div>

  <div class="main-content">
    <div class="header">
      <h1>Register Group</h1>
      <div class="user-info">
        <i class="fas fa-calendar-alt"></i>
        <span><?php echo date('d M Y'); ?></span>
        <i class="fas fa-bell"></i>
        <a href="settings.php"><img src="<?php echo $profile_picture; ?>" alt="Profile"></a>
        <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        <span class="status">Online</span>
        <a href="dashboard.php?logout=true" class="logout">Logout</a>
      </div>
    </div>

    <div class="content-wrapper">
      <div class="form-container">
        <h2>Register a New Group</h2>
        <?php if ($error): ?>
          <div class="message error"><?php echo htmlspecialchars($error); ?></div>
        <?php elseif ($success): ?>
          <div class="message success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <form method="POST" action="">
          <div class="form-group">
            <label for="group_name">Group Name</label>
            <input type="text" name="group_name" value="<?php echo isset($_POST['group_name']) ? htmlspecialchars($_POST['group_name']) : ''; ?>">
          </div>
          <button type="submit" name="register_group">Register Group</button>
        </form>
      </div>

      <?php if (count($groups) > 0): ?>
        <div class="form-container">
          <h2>Add a Member to Group</h2>
          <div class="search-container">
            <input type="text" id="groupSearch" placeholder="Select or search for a group..." value="<?php echo $selected_group_id ? htmlspecialchars($selected_group_name) : ''; ?>">
            <div class="search-results"></div>
          </div>
          <form method="POST" action="" id="memberForm">
            <input type="hidden" name="group_id" id="groupId" value="<?php echo $selected_group_id; ?>">
            <div class="form-row">
              <div class="form-group">
                <label for="member_no">Member ID/No</label>
                <input type="number" name="member_no" value="<?php echo $next_member_no; ?>" min="1" required>
              </div>
              <div class="form-group">
                <label for="name">Name</label>
                <input type="text" name="name" value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>" required>
              </div>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label for="id_no">ID Number</label>
                <input type="text" name="id_no" value="<?php echo isset($_POST['id_no']) ? htmlspecialchars($_POST['id_no']) : ''; ?>" required>
              </div>
              <div class="form-group">
                <label for="contact">Phone Number</label>
                <input type="text" name="contact" value="<?php echo isset($_SESSION['contact']) ? htmlspecialchars($_SESSION['contact']) : ''; ?>" required>
              </div>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label for="next_of_kin">Next of Kin</label>
                <input type="text" name="next_of_kin" value="<?php echo isset($_POST['next_of_kin']) ? htmlspecialchars($_POST['next_of_kin']) : ''; ?>" required>
              </div>
              <div class="form-group">
                <label for="reg_fee">Registration Fee</label>
                <input type="number" name="reg_fee" step="0.01" min="0" value="<?php echo isset($_POST['reg_fee']) ? htmlspecialchars($_POST['reg_fee']) : '0.00'; ?>" required>
              </div>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label for="book_fee">Book Fee</label>
                <input type="number" name="book_fee" step="0.01" min="0" value="<?php echo isset($_POST['book_fee']) ? htmlspecialchars($_POST['book_fee']) : '0.00'; ?>" required>
              </div>
              <div class="form-group">
                <label for="created_at">Registration Date</label>
                <input type="date" name="created_at" value="<?php echo isset($_POST['created_at']) ? htmlspecialchars($_POST['created_at']) : ''; ?>">
              </div>
            </div>
            <button type="submit" name="register_member">Add Member</button>
          </form>

          <?php if ($selected_group_id && $selected_group_name): ?>
            <div class="group-details">
              <h3>Group Details</h3>
              <p><strong>Name:</strong> <?php echo $selected_group_name; ?></p>
              <p><strong>Date Created:</strong> <?php echo $group_creation_date; ?></p>
              <p><strong>Total Members:</strong> <?php echo count($members); ?></p>
            </div>

            <div class="members-table">
              <h2>Members in <?php echo $selected_group_name; ?></h2>
              <?php if (count($members) > 0): ?>
                <div class="table-container">
                  <table>
                    <thead>
                      <tr>
                        <th>Member No.</th>
                        <th>Name</th>
                        <th>ID Number</th>
                        <th>Phone Number</th>
                        <th>Next of Kin</th>
                        <th>Reg. Fee</th>
                        <th>Book Fee</th>
                        <th>Reg. Date</th>
                        <th>Edit</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($members as $member): ?>
                        <tr>
                          <td><?php echo htmlspecialchars($member['member_no'] ?? 'N/A'); ?></td>
                          <td><?php echo htmlspecialchars($member['name']); ?></td>
                          <td><?php echo htmlspecialchars($member['id_no']); ?></td>
                          <td><?php echo htmlspecialchars($member['contact']); ?></td>
                          <td><?php echo htmlspecialchars($member['next_of_kin']); ?></td>
                          <td><?php echo number_format($member['reg_fee'], 2); ?></td>
                          <td><?php echo number_format($member['book_fee'], 2); ?></td>
                          <td><?php echo htmlspecialchars(date('d M Y', strtotime($member['created_at'] ?? '')) ?: 'N/A'); ?></td>
                          <td>
                            <button class="edit-btn" 
                                    data-member-id="<?php echo $member['id']; ?>" 
                                    data-group-id="<?php echo $selected_group_id; ?>" 
                                    data-current-member-no="<?php echo $member['member_no'] ?? ''; ?>"
                                    data-current-id-no="<?php echo htmlspecialchars($member['id_no']); ?>"
                                    data-current-name="<?php echo htmlspecialchars($member['name']); ?>"
                                    data-current-date="<?php echo date('Y-m-d', strtotime($member['created_at'] ?? '')); ?>">Edit</button>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php else: ?>
                <p>No members in this group yet.</p>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <!-- Edit Member Modal -->
      <div class="modal" id="editMemberModal">
        <div class="modal-content">
          <span class="close">×</span>
          <h2>Edit Member Details</h2>
          <form method="POST" action="" id="editMemberForm">
            <input type="hidden" name="member_id" id="modalMemberId">
            <input type="hidden" name="group_id" id="modalGroupId">
            <input type="hidden" name="current_member_no" id="modalCurrentMemberNo">
            <div class="form-group">
              <label for="member_no">Member ID/No</label>
              <input type="number" name="member_no" id="modalMemberNo" min="1" required>
            </div>
            <div class="form-group">
              <label for="name">Name</label>
              <input type="text" name="name" id="modalName" required>
            </div>
            <div class="form-group">
              <label for="id_no">ID Number</label>
              <input type="text" name="id_no" id="modalIdNo" required>
            </div>
            <div class="form-group">
              <label for="new_date">Registration Date</label>
              <input type="date" name="new_date" id="newDate" max="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <div class="modal-buttons">
              <button type="button" class="cancel-btn" id="cancelEdit">Cancel</button>
              <button type="submit" name="edit_member">Save</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <script>
    const groups = <?php echo json_encode($groups); ?>;
    const searchInput = document.getElementById('groupSearch');
    const searchResults = document.querySelector('.search-results');
    const groupIdInput = document.getElementById('groupId');
    const memberForm = document.getElementById('memberForm');
    const editMemberModal = document.getElementById('editMemberModal');
    const modalMemberId = document.getElementById('modalMemberId');
    const modalGroupId = document.getElementById('modalGroupId');
    const modalMemberNo = document.getElementById('modalMemberNo');
    const modalCurrentMemberNo = document.getElementById('modalCurrentMemberNo');
    const modalIdNo = document.getElementById('modalIdNo');
    const modalName = document.getElementById('modalName');
    const newDateInput = document.getElementById('newDate');
    const cancelEdit = document.getElementById('cancelEdit');

    function populateDropdown(groupsToShow) {
      searchResults.innerHTML = '';
      groupsToShow.forEach(group => {
        const div = document.createElement('div');
        div.className = 'search-result-item';
        div.textContent = group.group_name;
        div.dataset.groupId = group.id;
        if (group.id == groupIdInput.value) {
          div.classList.add('selected');
        }
        div.addEventListener('click', function() {
          groupIdInput.value = this.dataset.groupId;
          searchInput.value = this.textContent;
          searchResults.style.display = 'none';
          memberForm.submit();
        });
        searchResults.appendChild(div);
      });
      searchResults.style.display = groupsToShow.length > 0 ? 'block' : 'none';
    }

    // Show all groups when input is focused or clicked
    searchInput.addEventListener('focus', function() {
      if (!this.value.trim()) {
        populateDropdown(groups);
      } else {
        const query = this.value.toLowerCase();
        const filteredGroups = groups.filter(group => 
          group.group_name.toLowerCase().includes(query)
        );
        populateDropdown(filteredGroups);
      }
    });

    // Filter groups as user types
    searchInput.addEventListener('input', function() {
      const query = this.value.toLowerCase();
      if (query) {
        const filteredGroups = groups.filter(group => 
          group.group_name.toLowerCase().includes(query)
        );
        populateDropdown(filteredGroups);
      } else {
        populateDropdown(groups);
      }
    });

    // Hide dropdown when clicking outside
    document.addEventListener('click', function(e) {
      if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
        searchResults.style.display = 'none';
      }
    });

    // Show dropdown when clicking the input
    searchInput.addEventListener('click', function(e) {
      e.stopPropagation();
      if (!this.value.trim()) {
        populateDropdown(groups);
      }
    });

    // Handle edit buttons
    document.querySelectorAll('.edit-btn').forEach(button => {
      button.addEventListener('click', function() {
        const memberId = this.dataset.memberId;
        const groupId = this.dataset.groupId;
        const currentMemberNo = this.dataset.currentMemberNo;
        const currentIdNo = this.dataset.currentIdNo;
        const currentName = this.dataset.currentName;
        const currentDate = this.dataset.currentDate;
        
        modalMemberId.value = memberId;
        modalGroupId.value = groupId;
        modalMemberNo.value = currentMemberNo;
        modalCurrentMemberNo.value = currentMemberNo;
        modalIdNo.value = currentIdNo;
        modalName.value = currentName;
        newDateInput.value = currentDate;
        editMemberModal.style.display = 'flex';
      });
    });

    // Close modal on cancel
    cancelEdit.addEventListener('click', function() {
      editMemberModal.style.display = 'none';
    });

    // Close modal when clicking outside
    editMemberModal.addEventListener('click', function(e) {
      if (e.target === editMemberModal) {
        editMemberModal.style.display = 'none';
      }
    });
  </script>
</body>
</html>