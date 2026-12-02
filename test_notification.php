
<?php
require_once 'db.php';

$message = "Test notification: The notification system is connected.";

$sql = "INSERT INTO notifications
        (recipient_type, recipient_id, order_id, message)
        VALUES ('admin', NULL, NULL, ?)";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Error preparing notification: " . htmlspecialchars($conn->error));
}

$stmt->bind_param("s", $message);

if ($stmt->execute()) {
    echo "Success! The test notification was saved.";
} else {
    echo "Error saving notification: " . htmlspecialchars($stmt->error);
}

$stmt->close();
?>
