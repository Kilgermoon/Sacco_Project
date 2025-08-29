<?php
// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "new_cash";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    $response = ['success' => false, 'error' => "Connection failed: " . $conn->connect_error];
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $response = ['success' => false];

    if (isset($input['action'])) {
        if ($input['action'] === 'submit' || $input['action'] === 'update') {
            $data = $input['data'];
            // Validate required fields
            if (empty($data['date']) || empty($data['serialNo']) || empty($data['details'])) {
                $response['error'] = "Date, Serial Number, and Details are required.";
            } else {
                if ($input['action'] === 'submit') {
                    $stmt = $conn->prepare("INSERT INTO impromptu_payments (date, serial_no, details, group_name, mpesa, paybill, total) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("ssssddd", $data['date'], $data['serialNo'], $data['details'], $data['group'], $data['mpesa'], $data['paybill'], $data['total']);
                } else {
                    $stmt = $conn->prepare("UPDATE impromptu_payments SET date = ?, serial_no = ?, details = ?, group_name = ?, mpesa = ?, paybill = ?, total = ? WHERE id = ?");
                    $stmt->bind_param("ssssdddi", $data['date'], $data['serialNo'], $data['details'], $data['group'], $data['mpesa'], $data['paybill'], $data['total'], $input['dbId']);
                }
                
                if ($stmt->execute()) {
                    $response['success'] = true;
                    if ($input['action'] === 'submit') {
                        $response['dbId'] = $conn->insert_id;
                    }
                } else {
                    $response['error'] = "Database error: " . $conn->error;
                }
                $stmt->close();
            }
        } elseif ($input['action'] === 'delete') {
            $id = $input['id'];
            $stmt = $conn->prepare("DELETE FROM impromptu_payments WHERE id = ?");
            $stmt->bind_param("i", $id);
            
            if ($stmt->execute()) {
                $response['success'] = true;
            } else {
                $response['error'] = "Database error: " . $conn->error;
            }
            $stmt->close();
        }
    }

    header('Content-Type: application/json');
    echo json_encode($response);
    $conn->close();
    exit;
}
?>