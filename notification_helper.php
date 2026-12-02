
<?php

function createNotification(
    mysqli $conn,
    string $recipientType,
    ?int $recipientId,
    ?int $orderId,
    string $message
): bool {

    try {

        $allowedRecipientTypes = [
            'customer',
            'admin'
        ];

        if (!in_array($recipientType, $allowedRecipientTypes, true)) {
            error_log("Notification error: Invalid recipient type.");
            return false;
        }

        if ($message === '') {
            error_log("Notification error: Empty notification message.");
            return false;
        }

        $sql = "INSERT INTO notifications
                (recipient_type, recipient_id, order_id, message)
                VALUES (?, ?, ?, ?)";

        $stmt = $conn->prepare($sql);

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

    } catch (Throwable $e) {

        error_log(
            "Notification creation error: " . $e->getMessage()
        );

        return false;
    }
}
