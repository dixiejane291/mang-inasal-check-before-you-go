
<?php
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);

    echo json_encode([
        'success' => false,
        'message' => 'Please log in to view the customer queue.'
    ]);

    exit;
}

require_once __DIR__ . '/db.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $customerId = (int)$_SESSION['user_id'];

    // Find this customer's most recent active pickup order.
    $customerOrderStmt = $conn->prepare("
        SELECT id, queue_number, order_date
        FROM orders
        WHERE user_id = ?
          AND LOWER(order_type) = 'pickup'
          AND LOWER(order_status) IN (
              'pending',
              'confirmed',
              'preparing',
              'ready'
          )
        ORDER BY id DESC
        LIMIT 1
    ");

    $customerOrderStmt->bind_param("i", $customerId);
    $customerOrderStmt->execute();

    $customerOrderResult = $customerOrderStmt->get_result();
    $customerOrder = $customerOrderResult->fetch_assoc();

    $customerOrderStmt->close();

    // Count all active pickup orders.
    $queueStmt = $conn->prepare("
        SELECT COUNT(*) AS waiting_count
        FROM orders
        WHERE LOWER(order_type) = 'pickup'
          AND LOWER(order_status) IN (
              'pending',
              'confirmed',
              'preparing',
              'ready'
          )
    ");

    $queueStmt->execute();

    $queueResult = $queueStmt->get_result();
    $queueData = $queueResult->fetch_assoc();

    $waitingCount = (int)($queueData['waiting_count'] ?? 0);

    $queueStmt->close();

    // Estimate five minutes per active pickup order.
    $estimatedWaitMinutes = $waitingCount * 5;

    // Count active pickup orders placed before the customer's order.
    $ordersAhead = null;

    if ($customerOrder) {
        $currentOrderId = (int)$customerOrder['id'];

        $aheadStmt = $conn->prepare("
            SELECT COUNT(*) AS orders_ahead
            FROM orders
            WHERE id < ?
              AND LOWER(order_type) = 'pickup'
              AND LOWER(order_status) IN (
                  'pending',
                  'confirmed',
                  'preparing',
                  'ready'
              )
        ");

        $aheadStmt->bind_param("i", $currentOrderId);
        $aheadStmt->execute();

        $aheadResult = $aheadStmt->get_result();
        $aheadData = $aheadResult->fetch_assoc();

        $ordersAhead = (int)($aheadData['orders_ahead'] ?? 0);

        $aheadStmt->close();
    }

    echo json_encode([
        'success' => true,
        'waiting_count' => $waitingCount,
        'estimated_wait_minutes' => $estimatedWaitMinutes,
        'customer_order_id' => $customerOrder
            ? (int)$customerOrder['id']
            : null,
        'customer_queue_number' => $customerOrder
            && $customerOrder['queue_number'] !== null
                ? (int)$customerOrder['queue_number']
                : null,
        'orders_ahead' => $ordersAhead,
        'estimated_wait_for_customer' => $ordersAhead !== null
            ? $ordersAhead * 5
            : null,
        'updated_at' => date('Y-m-d H:i:s')
    ]);

} catch (Throwable $e) {
    error_log("Queue status error: " . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Unable to load the queue status.'
    ]);
}
?>
