
<?php

function createNotification(
    mysqli $conn,
    string $recipientType,
    ?int $recipientId,
    ?int $orderId,
    string $message
): bool {
    $sql = "INSERT INTO notifications
            (recipient_type, recipient_id, order_id, message)
            VALUES (?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param(
        "siis",
        $recipientType,
        $recipientId,
        $orderId,
        $message
    );

    $success = $stmt->execute();
    $stmt->close();

    return $success;
}
