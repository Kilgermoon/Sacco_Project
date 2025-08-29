<?php
$servername = "localhost";
$username = "root";
$password = "";
$database = "cashbook";

$conn = new mysqli($servername, $username, $password, $database);

if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Connection failed: ' . $conn->connect_error]);
    exit;
}

try {
    // Get the input data from the request body
    $input = json_decode(file_get_contents('php://input'), true);
    $id = isset($input['id']) ? intval($input['id']) : 0;

    // Validate the ID
    if ($id <= 0) {
        throw new Exception('Invalid ID');
    }

    // Prepare the DELETE statement
    $stmt = $conn->prepare("DELETE FROM cmpb WHERE id = ?");
    if (!$stmt) {
        throw new Exception('Prepare failed: ' . $conn->error);
    }

    // Bind the ID parameter
    $stmt->bind_param("i", $id);

    // Execute the statement
    if ($stmt->execute()) {
        // Check if any rows were affected (i.e., if the record existed)
        if ($stmt->affected_rows > 0) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'success', 'message' => 'CMPB record deleted successfully']);
        } else {
            throw new Exception('No record found with the provided ID');
        }
    } else {
        throw new Exception('Execute failed: ' . $stmt->error);
    }

    // Close the statement
    $stmt->close();
} catch (Exception $e) {
    // Log the error for debugging
    error_log('Delete CMPB Error: ' . $e->getMessage());
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

// Close the database connection
$conn->close();
?>