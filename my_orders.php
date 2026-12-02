
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/db.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
date_default_timezone_set('Asia/Manila');

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$customerId = (int)$_SESSION['user_id'];
$customerName = $_SESSION['full_name'] ?? 'Customer';

$orders = [];
$message = '';
$minutesPerOrder = 5;

try {
    $stmt = $conn->prepare("
        SELECT
            o.id,
            o.total_amount,
            o.order_status,
            o.order_date,
            o.payment_method,
            o.payment_status,
            o.queue_number,
            o.queue_status,
            (
                SELECT COUNT(*)
                FROM orders AS ahead
                WHERE
                    COALESCE(ahead.queue_number, ahead.id)
                        < COALESCE(o.queue_number, o.id)
                    AND ahead.queue_status IN ('Waiting', 'In Progress')
                    AND LOWER(COALESCE(ahead.order_status, ''))
                        NOT IN ('ready', 'completed', 'cancelled')
            ) AS orders_ahead
        FROM orders AS o
        WHERE o.user_id = ?
        ORDER BY o.order_date DESC, o.id DESC
    ");

    $stmt->bind_param("i", $customerId);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $row['orders_ahead'] = (int)$row['orders_ahead'];

        $row['estimated_minutes'] =
            $row['orders_ahead'] * $minutesPerOrder;

        $row['estimated_pickup_time'] = date(
            'g:i A',
            time() + ($row['estimated_minutes'] * 60)
        );

        $orders[] = $row;
    }

    $stmt->close();

} catch (Throwable $e) {
    error_log("My orders error: " . $e->getMessage());
    $message = "Unable to load your orders. Please check the orders table structure.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Orders | Mang Inasal</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #fffdf4;
    color: #263328;
}

header {
    background: #27823b;
    color: white;
    padding: 18px 5%;
    border-bottom: 6px solid #f5c542;
}

.header-content {
    max-width: 1100px;
    margin: auto;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}

/* Mang Inasal logo and brand */
.brand {
    display: flex;
    align-items: center;
    gap: 12px;
}

.brand img {
    width: 60px;
    height: 60px;
    object-fit: contain;
    background: white;
    padding: 4px;
    border-radius: 8px;
}

header h1 {
    margin: 0;
    font-size: 26px;
}

header p {
    margin: 5px 0 0;
}

.header-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.nav-link {
    display: inline-block;
    padding: 11px 15px;
    border-radius: 6px;
    background: #f5c542;
    color: #1d642d;
    text-decoration: none;
    font-weight: bold;
}

.nav-link:hover {
    background: #e8b72f;
}

.container {
    width: 92%;
    max-width: 1000px;
    margin: 30px auto;
}

.panel {
    background: white;
    border-radius: 10px;
    padding: 24px;
    margin-bottom: 20px;
    box-shadow: 0 3px 12px #00000010;
}

h2 {
    color: #1d642d;
}

.order-card {
    border: 1px solid #e3e8df;
    border-left: 5px solid #27823b;
    border-radius: 9px;
    padding: 20px;
    margin: 18px 0;
    overflow-wrap: anywhere;
}

.order-header {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.order-header h3 {
    margin: 0;
    color: #1d642d;
}

.status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    background: #fff0bd;
    color: #684c00;
    font-weight: bold;
    font-size: 13px;
}

.details {
    line-height: 1.8;
    margin-top: 12px;
}

.total {
    color: #1d642d;
    font-size: 21px;
    font-weight: bold;
    margin-top: 8px;
}

.estimate {
    background: #eaf5e8;
    border-left: 4px solid #27823b;
    border-radius: 7px;
    padding: 14px;
    margin-top: 16px;
    line-height: 1.7;
}

.estimate h4 {
    color: #1d642d;
    margin: 0 0 5px;
}

.estimate-time {
    color: #1d642d;
    font-size: 22px;
    font-weight: bold;
}

.estimate-note {
    color: #566453;
    font-size: 13px;
    margin-bottom: 0;
}

.empty {
    background: #f5f8ef;
    padding: 22px;
    border-radius: 8px;
    line-height: 1.7;
}

.error {
    padding: 14px;
    background: #ffe9e3;
    color: #b71c1c;
    border-left: 4px solid #d32f2f;
    border-radius: 6px;
    overflow-wrap: anywhere;
}

footer {
    text-align: center;
    background: #1d642d;
    color: white;
    padding: 20px;
    margin-top: 40px;
}

@media (max-width: 600px) {
    header h1 {
        font-size: 21px;
    }

    .brand img {
        width: 50px;
        height: 50px;
    }

    .panel {
        padding: 17px;
    }

    .order-card {
        padding: 15px;
    }

    .header-actions {
        width: 100%;
    }
}
</style>
</head>

<body>

<header>
    <div class="header-content">

        <div class="brand">
            <img
                src="mang-inasal-logo.png"
                alt="Mang Inasal Logo"
            >

            <div>
                <h1>Mang Inasal</h1>
                <p>Check Before You Go</p>
            </div>
        </div>

        <div class="header-actions">
            <a href="customer_dashboard.php" class="nav-link">
                Dashboard
            </a>

            <a href="order.php" class="nav-link">
                Place an Order
            </a>

            <a href="logout.php" class="nav-link">
                Log Out
            </a>
        </div>

    </div>
</header>

<main class="container">

    <section class="panel">
        <h2>My Orders</h2>

        <p>
            Hello, <strong><?= escape($customerName) ?></strong>!
        </p>

        <p>
            Review your orders, payment details, current queue status,
            and estimated pickup waiting time.
        </p>

        <?php if (isset($_GET['success']) && $_GET['success'] == '1'): ?>
            <p style="color:#168447;font-weight:bold;">
                Your order was submitted successfully!
                Its payment status is pending until verified.
            </p>
        <?php endif; ?>

        <?php if ($message !== ''): ?>

            <div class="error">
                <?= escape($message) ?>
            </div>

        <?php elseif (empty($orders)): ?>

            <div class="empty">
                <h3>No orders yet</h3>

                <p>
                    You have not placed any orders using this account.
                    Choose your favorite available items to get started.
                </p>

                <a href="order.php" class="nav-link">
                    Place Your First Order
                </a>
            </div>

        <?php else: ?>

            <p>
                Total orders:
                <strong><?= count($orders) ?></strong>
            </p>

            <?php foreach ($orders as $order): ?>
                <?php
                    $queueStatus = trim(
                        (string)($order['queue_status'] ?? '')
                    );

                    $orderStatus = trim(
                        (string)($order['order_status'] ?? 'Pending')
                    );

                    $normalizedQueue = strtolower($queueStatus);
                    $normalizedOrder = strtolower($orderStatus);

                    $isFinished = in_array(
                        $normalizedQueue,
                        ['ready for pickup', 'completed', 'cancelled'],
                        true
                    ) || in_array(
                        $normalizedOrder,
                        ['ready', 'completed', 'cancelled'],
                        true
                    );

                    $isActivelyQueued = in_array(
                        $queueStatus,
                        ['Waiting', 'In Progress'],
                        true
                    );

                    $hasQueueStatus = $queueStatus !== '';
                ?>

                <article class="order-card">

                    <div class="order-header">
                        <h3>
                            Order #<?= (int)$order['id'] ?>
                        </h3>

                        <span class="status">
                            <?= escape($orderStatus ?: 'Pending') ?>
                        </span>
                    </div>

                    <div class="details">

                        <div>
                            <strong>Order date:</strong>
                            <?= escape($order['order_date'] ?? 'Not available') ?>
                        </div>

                        <div>
                            <strong>Payment method:</strong>
                            <?= escape($order['payment_method'] ?? 'Not specified') ?>
                        </div>

                        <div>
                            <strong>Payment status:</strong>
                            <?= escape($order['payment_status'] ?? 'Pending') ?>
                        </div>

                        <div>
                            <strong>Pickup queue status:</strong>
                            <?= escape(
                                $queueStatus !== ''
                                    ? $queueStatus
                                    : 'Not updated yet'
                            ) ?>
                        </div>

                        <div class="total">
                            Total: ₱<?= number_format(
                                (float)$order['total_amount'],
                                2
                            ) ?>
                        </div>

                    </div>

                    <div class="estimate">
                        <h4>Estimated Pickup Waiting Time</h4>

                        <?php if ($isFinished): ?>

                            <strong>
                                <?php
                                if (
                                    $normalizedQueue === 'completed' ||
                                    $normalizedOrder === 'completed'
                                ) {
                                    echo 'Order completed';
                                } elseif (
                                    $normalizedQueue === 'cancelled' ||
                                    $normalizedOrder === 'cancelled'
                                ) {
                                    echo 'Order cancelled';
                                } else {
                                    echo 'Ready for pickup';
                                }
                                ?>
                            </strong>

                            <p class="estimate-note">
                                This order is no longer counted as waiting in the queue.
                            </p>

                        <?php elseif (!$hasQueueStatus): ?>

                            <strong>Waiting for queue status</strong>

                            <p class="estimate-note">
                                The estimated time will be available once the
                                administrator updates this order's queue status
                                to Waiting or In Progress.
                            </p>

                        <?php elseif ($isActivelyQueued): ?>

                            <div class="estimate-time">
                                <?= (int)$order['estimated_minutes'] ?> minutes
                            </div>

                            <div style="margin-top: 10px;">
                                <strong>Estimated Pickup Time:</strong>

                                <div class="estimate-time">
                                    <?= escape($order['estimated_pickup_time']) ?>
                                </div>
                            </div>

                            <div>
                                <?= (int)$order['orders_ahead'] ?>
                                active order(s) ahead of you
                            </div>

                            <p class="estimate-note">
                                Calculated at 5 minutes per active order ahead.
                                This is an estimate, not a guaranteed pickup time.
                                Refresh this page to recalculate the estimate.
                            </p>

                        <?php else: ?>

                            <strong>Estimate unavailable</strong>

                            <p class="estimate-note">
                                Your order's queue status is not currently
                                included in the waiting-time calculation.
                            </p>

                        <?php endif; ?>
                    </div>

                </article>
            <?php endforeach; ?>

        <?php endif; ?>

    </section>

</main>

<footer>
    <p><strong>Check Before You Go</strong></p>
    <p>Mang Inasal Customer Ordering System</p>
    <p>&copy; <?= date('Y') ?> All rights reserved.</p>
</footer>

</body>
</html>
