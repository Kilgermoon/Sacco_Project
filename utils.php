<?php
function logActivity($conn, $user_id, $action, $description = '', $member_id = null) {
    // Ensure the user_activities table exists
    $sql = "CREATE TABLE IF NOT EXISTS user_activities (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        action VARCHAR(50) NOT NULL,
        description TEXT,
        member_id INT NULL,
        timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id),
        FOREIGN KEY (member_id) REFERENCES members(id)
    )";
    $conn->query($sql);

    // Log the activity
    $sql = "INSERT INTO user_activities (user_id, action, description, member_id) VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("issi", $user_id, $action, $description, $member_id);
    $stmt->execute();
    $stmt->close();
}
?>