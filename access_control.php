<?php
function hasAccess($user_id, $section_name) {
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "sacco";

    $conn = new mysqli($servername, $username, $password, $dbname);

    if ($conn->connect_error) {
        return false; // Deny access if database connection fails
    }

    // Admins have access to all sections
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
        $conn->close();
        return true;
    }

    // Check if the user has access to the section
    $sql = "SELECT us.id FROM user_sections us 
            JOIN sections s ON us.section_id = s.id 
            WHERE us.user_id = ? AND s.section_name = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("is", $user_id, $section_name);
    $stmt->execute();
    $result = $stmt->get_result();
    $has_access = $result->num_rows > 0;

    $stmt->close();
    $conn->close();

    return $has_access;
}

function getAllowedSections($user_id) {
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "sacco";

    $conn = new mysqli($servername, $username, $password, $dbname);

    if ($conn->connect_error) {
        return []; // Return empty array if database connection fails
    }

    // Admins have access to all sections
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
        $sql = "SELECT section_name FROM sections";
        $result = $conn->query($sql);
        $sections = [];
        while ($row = $result->fetch_assoc()) {
            $sections[] = $row['section_name'];
        }
        $conn->close();
        return $sections;
    }

    // Fetch sections for normal users
    $sql = "SELECT s.section_name FROM user_sections us 
            JOIN sections s ON us.section_id = s.id 
            WHERE us.user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $sections = [];
    while ($row = $result->fetch_assoc()) {
        $sections[] = $row['section_name'];
    }

    $stmt->close();
    $conn->close();

    return $sections;
}
?>