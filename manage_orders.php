
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if (strtolower($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit("Access denied. Please log in using an administrator account.");
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/notification_helper.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

$message = "";
$messageType = "";

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $order_id = (int)($_POST['order_id'] ?? 0);
    $order_status = $_POST['order_status'] ?? '';
    $payment_status = $_POST['payment_status'] ?? '';
    $queue_status = $_POST['queue_status'] ?? '';

    $allowedOrderStatuses = [
        'Pending',
        'Preparing',
        'Ready',
        'Completed',
        'Cancelled'
    ];

    $allowedPaymentStatuses = [
        'Pending',
        'Paid',
        'Failed',
        'Refunded'
    ];

    $allowedQueueStatuses = [
        'Waiting',
        'In Progress',
        'Ready for Pickup',
        'Completed',
        'Cancelled'
    ];

    if (
        $order_id < 1 ||
        !in_array($order_status, $allowedOrderStatuses, true) ||
        !in_array($payment_status, $allowedPaymentStatuses, true) ||
        !in_array($queue_status, $allowedQueueStatuses, true)
    ) {
        $message = "Invalid order or status selection.";
        $messageType = "error";
    } else {
        // Keep the order status and queue status synchronized.
        if ($order_status === 'Ready') {
            $queue_status = 'Ready for Pickup';
        } elseif ($order_status === 'Completed') {
            $queue_status = 'Completed';
        } elseif ($order_status === 'Cancelled') {
            $queue_status = 'Cancelled';
        } elseif (
            in_array($order_status, ['Pending', 'Preparing'], true) &&
            in_array(
                $queue_status,
                ['Ready for Pickup', 'Completed', 'Cancelled'],
                true
            )
        ) {
            $queue_status = 'Waiting';
        }

        $oldStmt = $conn->prepare(
            "SELECT user_id, order_status, payment_status, queue_status
             FROM orders
             WHERE id = ?"
        );

        $oldStmt->bind_param("i", $order_id);
        $oldStmt->execute();

        $oldResult = $oldStmt->get_result();
        $oldOrder = $oldResult->fetch_assoc();
        $oldStmt->close();

        if (!$oldOrder) {
            $message = "The selected order could not be found.";
            $messageType = "error";
        } else {
            $customerId = (int)$oldOrder['user_id'];
            $oldOrderStatus = (string)$oldOrder['order_status'];
            $oldPaymentStatus = (string)$oldOrder['payment_status'];
            $oldQueueStatus = (string)($oldOrder['queue_status'] ?? '');

            $orderStatusChanged =
                $oldOrderStatus !== $order_status;

            $paymentStatusChanged =
                $oldPaymentStatus !== $payment_status;

            $queueStatusChanged =
                $oldQueueStatus !== $queue_status;

            $updateStmt = $conn->prepare(
                "UPDATE orders
                 SET order_status = ?,
                     payment_status = ?,
                     queue_status = ?
                 WHERE id = ?"
            );

            $updateStmt->bind_param(
                "sssi",
                $order_status,
                $payment_status,
                $queue_status,
                $order_id
            );

            if ($updateStmt->execute()) {
                $updateStmt->close();

                try {
                    if ($orderStatusChanged) {
                        createNotification(
                            $conn,
                            'customer',
                            $customerId,
                            $order_id,
                            "Your order #{$order_id} status has changed from {$oldOrderStatus} to {$order_status}."
                        );
                    }

                    if ($paymentStatusChanged) {
                        createNotification(
                            $conn,
                            'customer',
                            $customerId,
                            $order_id,
                            "The payment status for order #{$order_id} has changed from {$oldPaymentStatus} to {$payment_status}."
                        );
                    }

                    if ($queueStatusChanged) {
                        $oldQueueLabel = $oldQueueStatus !== ''
                            ? $oldQueueStatus
                            : 'Not updated';

                        createNotification(
                            $conn,
                            'customer',
                            $customerId,
                            $order_id,
                            "The pickup queue status for order #{$order_id} has changed from {$oldQueueLabel} to {$queue_status}."
                        );
                    }
                } catch (Throwable $e) {
                    error_log(
                        "Order notification error: " . $e->getMessage()
                    );
                }

                header("Location: manage_orders.php?success=1");
                exit();
            } else {
                $updateStmt->close();
                $message = "Unable to update the order.";
                $messageType = "error";
            }
        }
    }
}

if (isset($_GET['success'])) {
    $message = "Order and queue statuses updated successfully!";
    $messageType = "success";
}

$orders = $conn->query(
    "SELECT id, user_id, total_amount, payment_method,
            payment_status, order_status, queue_status
     FROM orders
     ORDER BY id DESC"
);

if (!$orders) {
    die("Unable to load orders. Please check your orders table.");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Orders | Mang Inasal</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f5f8f1;
    color: #263528;
}

header {
    background: #27823b;
    color: white;
    padding: 16px 5%;
    display: flex;
    align-items: center;
    gap: 15px;
    border-bottom: 5px solid #f5c542;
}

header img {
    width: 60px;
    height: 60px;
    object-fit: contain;
    background: white;
    padding: 4px;
    border-radius: 8px;
}

header h1 {
    margin: 0 0 5px;
    font-size: 23px;
}

header p {
    margin: 0;
}

.container {
    width: 94%;
    max-width: 1250px;
    margin: 30px auto;
}

.back-link {
    display: inline-block;
    background: #27823b;
    color: white;
    padding: 11px 15px;
    border-radius: 6px;
    text-decoration: none;
    font-weight: bold;
    margin-bottom: 20px;
}

.back-link:hover {
    background: #1d642d;
}

.panel {
    background: white;
    padding: 24px;
    border-radius: 10px;
    box-shadow: 0 3px 10px rgba(0,0,0,0.06);
}

h2 {
    color: #1d642d;
    margin-top: 0;
}

.message {
    padding: 12px;
    border-radius: 6px;
    margin-bottom: 20px;
}

.success {
    background: #e4f5e7;
    color: #1d642d;
}

.error {
    background: #fff0d2;
    color: #795400;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1150px;
}

th, td {
    padding: 12px;
    border-bottom: 1px solid #e6eae2;
    text-align: left;
    vertical-align: middle;
}

th {
    background: #eaf5e8;
    color: #1d642d;
}

select {
    width: 100%;
    min-width: 125px;
    padding: 9px;
    border: 1px solid #cbd5c5;
    border-radius: 6px;
    background: white;
}

button {
    background: #f5c542;
    color: #24351f;
    border: none;
    padding: 10px 12px;
    border-radius: 6px;
    font-weight: bold;
    cursor: pointer;
}

button:hover {
    background: #e7b72d;
}

.empty {
    color: #687267;
}

@media (max-width: 600px) {
    .panel {
        padding: 15px;
    }

    header h1 {
        font-size: 20px;
    }
}
</style>
</head>

<body>

<header>
    <img src="mang-inasal-logo.png" alt="Mang Inasal Logo">

    <div>
        <h1>Manage Customer Orders</h1>
        <p>Check Before You Go</p>
    </div>
</header>

<main class="container">

    <a class="back-link" href="admin.php">
        &larr; Back to Admin Dashboard
    </a>

    <section class="panel">
        <h2>All Customer Orders</h2>

        <?php if ($message !== ''): ?>
            <div class="message <?= escape($messageType) ?>">
                <?= escape($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($orders->num_rows > 0): ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Customer ID</th>
                        <th>Total</th>
                        <th>Payment Method</th>
                        <th>Payment Status</th>
                        <th>Order Status</th>
                        <th>Queue Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>
                <?php while ($order = $orders->fetch_assoc()): ?>
                    <?php
                    $currentOrderStatus =
                        (string)($order['order_status'] ?? 'Pending');

                    $currentPaymentStatus =
                        (string)($order['payment_status'] ?? 'Pending');

                    $currentQueueStatus =
                        (string)($order['queue_status'] ?? 'Waiting');
                    ?>

                    <tr>
                        <form method="POST" action="manage_orders.php">
                            <td>
                                <?= (int)$order['id'] ?>
                                <input
                                    type="hidden"
                                    name="order_id"
                                    value="<?= (int)$order['id'] ?>"
                                >
                            </td>

                            <td><?= (int)$order['user_id'] ?></td>

                            <td>
                                ₱<?= number_format(
                                    (float)$order['total_amount'],
                                    2
                                ) ?>
                            </td>

                            <td>
                                <?= escape(
                                    $order['payment_method'] ?? ''
                                ) ?>
                            </td>

                            <td>
                                <select name="payment_status" required>
                                    <?php foreach (
                                        ['Pending', 'Paid', 'Failed', 'Refunded']
                                        as $status
                                    ): ?>
                                        <option
                                            value="<?= escape($status) ?>"
                                            <?= $currentPaymentStatus === $status
                                                ? 'selected' : '' ?>
                                        >
                                            <?= escape($status) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>

                            <td>
                                <select name="order_status" required>
                                    <?php foreach (
                                        ['Pending', 'Preparing', 'Ready', 'Completed', 'Cancelled']
                                        as $status
                                    ): ?>
                                        <option
                                            value="<?= escape($status) ?>"
                                            <?= $currentOrderStatus === $status
                                                ? 'selected' : '' ?>
                                        >
                                            <?= escape($status) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>

                            <td>
                                <select name="queue_status" required>
                                    <?php
                                    $queueStatuses = [
                                        'Waiting',
                                        'In Progress',
                                        'Ready for Pickup',
                                        'Completed',
                                        'Cancelled'
                                    ];

                                    if (
                                        $currentQueueStatus !== '' &&
                                        !in_array(
                                            $currentQueueStatus,
                                            $queueStatuses,
                                            true
                                        )
                                    ) {
                                        $queueStatuses[] = $currentQueueStatus;
                                    }

                                    foreach ($queueStatuses as $status):
                                    ?>
                                        <option
                                            value="<?= escape($status) ?>"
                                            <?= $currentQueueStatus === $status
                                                ? 'selected' : '' ?>
                                        >
                                            <?= escape($status) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>

                            <td>
                                <button type="submit">
                                    Save Changes
                                </button>
                            </td>
                        </form>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <p class="empty">There are no customer orders yet.</p>
        <?php endif; ?>
    </section>

</main>

</body>
</html>

<?php
$conn->close();
?>
