
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Only administrators may access this page.
if (strtolower($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit("Access denied. Please log in using an administrator account.");
}

// Original database connection preserved.
$conn = new mysqli("localhost", "root", "", "mang_inasal_db");

if ($conn->connect_error) {
    error_log("Admin database connection failed: " . $conn->connect_error);
    die("Unable to connect to the database. Please try again later.");
}

$conn->set_charset("utf8mb4");

date_default_timezone_set('Asia/Manila');

// Secure output helper.
function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// CSRF protection token.
if (empty($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['admin_csrf_token'];

$adminName = $_SESSION['full_name'] ?? 'Administrator';

// PICKUP QUEUE MANAGEMENT
$queueMessage = '';
$allowedQueueModes = ['Open', 'Full', 'Closed'];

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['save_queue_mode'])
) {
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken)
        || !hash_equals($csrfToken, $submittedToken)
    ) {
        $queueMessage = 'Invalid request. Please refresh the page and try again.';
    } else {
        $newMode = $_POST['queue_mode'] ?? '';

        if (in_array($newMode, $allowedQueueModes, true)) {
            $stmt = $conn->prepare(
                "UPDATE pickup_queue_settings
                 SET queue_mode = ?
                 WHERE id = 1"
            );

            if ($stmt) {
                $stmt->bind_param("s", $newMode);

                if ($stmt->execute()) {
                    $queueMessage = 'Pickup queue mode saved.';
                } else {
                    error_log("Queue update failed: " . $stmt->error);
                    $queueMessage = 'Unable to save the pickup queue mode.';
                }

                $stmt->close();
            } else {
                error_log("Queue statement preparation failed: " . $conn->error);
                $queueMessage = 'Unable to save the pickup queue mode.';
            }
        } else {
            $queueMessage = 'Invalid pickup queue mode.';
        }
    }
}

// Read current queue mode.
$queueMode = 'Open';

$settingsResult = $conn->query(
    "SELECT queue_mode
     FROM pickup_queue_settings
     WHERE id = 1
     LIMIT 1"
);

if ($settingsResult && $settingsResult->num_rows > 0) {
    $settingsRow = $settingsResult->fetch_assoc();

    if (in_array($settingsRow['queue_mode'], $allowedQueueModes, true)) {
        $queueMode = $settingsRow['queue_mode'];
    }

    $settingsResult->free();
} elseif (!$settingsResult) {
    error_log("Queue settings query failed: " . $conn->error);
}

// Dashboard count helper.
function getCount($conn, $sql) {
    $result = $conn->query($sql);

    if (!$result) {
        error_log("Dashboard count query failed: " . $conn->error);
        return 0;
    }

    $row = $result->fetch_assoc();
    $count = (int) ($row['total'] ?? 0);

    $result->free();

    return $count;
}

// Dashboard statistics.
$productCount = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM products"
);

$orderCount = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM orders"
);

$feedbackCount = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM feedback"
);

// Count unread administrator notifications.
$unreadNotificationCount = getCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM notifications
     WHERE recipient_type = 'admin'
     AND is_read = 0"
);

// Count available products.
$availableCount = getCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM products
     WHERE availability = 'Available'"
);

// Product inventory.
$products = $conn->query(
    "SELECT id, product_name, price, availability
     FROM products
     ORDER BY id DESC"
);

if (!$products) {
    error_log("Product query failed: " . $conn->error);
}

// Recent orders.
$orders = $conn->query(
    "SELECT o.id, o.user_id, o.total_amount,
            o.payment_method, o.payment_status, o.order_status
     FROM orders o
     ORDER BY o.id DESC
     LIMIT 10"
);

if (!$orders) {
    error_log("Orders query failed: " . $conn->error);
}

// Recent feedback.
$feedback = $conn->query(
    "SELECT f.id, f.user_id, f.order_id, f.food_rating,
            f.service_rating, f.comments, f.created_at
     FROM feedback f
     ORDER BY f.id DESC
     LIMIT 10"
);

if (!$feedback) {
    error_log("Feedback query failed: " . $conn->error);
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | Mang Inasal</title>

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
            font-size: 14px;
        }

        .container {
            width: 94%;
            max-width: 1250px;
            margin: 30px auto;
        }

        .welcome {
            margin-bottom: 25px;
        }

        .welcome h2 {
            color: #1d642d;
            margin-bottom: 7px;
        }

        .cards {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 30px;
        }

        .card {
            background: white;
            padding: 22px;
            border-radius: 10px;
            border-left: 5px solid #f5c542;
            box-shadow: 0 3px 10px rgba(0,0,0,0.06);
        }

        .card p {
            margin: 0 0 10px;
            color: #657064;
        }

        .card h3 {
            margin: 0;
            font-size: 30px;
            color: #1d642d;
        }

        .section {
            background: white;
            padding: 22px;
            border-radius: 10px;
            margin-bottom: 25px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.06);
        }

        .section h2 {
            margin-top: 0;
            color: #1d642d;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        th, td {
            padding: 12px;
            border-bottom: 1px solid #e6eae2;
            text-align: left;
            font-size: 14px;
            vertical-align: top;
        }

        th {
            background: #eaf5e8;
            color: #1d642d;
        }

        .status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: bold;
        }

        .available {
            background: #e0f4e4;
            color: #1d642d;
        }

        .unavailable {
            background: #fff0d2;
            color: #795400;
        }

        .comments {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            max-width: 280px;
        }

        .nav-links {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 20px 0;
        }

        .nav-links a {
            display: inline-block;
            padding: 11px 16px;
            border-radius: 6px;
            background: #f5c542;
            color: #24351f;
            text-decoration: none;
            font-weight: bold;
        }

        .nav-links a:hover {
            background: #e7b72d;
        }

        .empty {
            color: #687267;
            padding: 15px 0;
        }

        /* Pickup Queue Management */
        .queue-form {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            margin-top: 15px;
        }

        .queue-form label {
            font-weight: bold;
        }

        .queue-form select {
            padding: 11px;
            border: 1px solid #ccd5c8;
            border-radius: 6px;
            font-size: 14px;
            min-width: 240px;
        }

        .queue-form button {
            padding: 11px 18px;
            background: #27823b;
            color: white;
            border: none;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
        }

        .queue-form button:hover {
            background: #1d642d;
        }

        .queue-message {
            padding: 10px 12px;
            background: #eaf5e8;
            color: #1d642d;
            border-radius: 6px;
            line-height: 1.5;
        }

        footer {
            text-align: center;
            padding: 20px;
            color: #687267;
        }

        @media (max-width: 850px) {
            .cards {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 480px) {
            .cards {
                grid-template-columns: 1fr;
            }

            header h1 {
                font-size: 19px;
            }

            .section {
                padding: 15px;
            }

            .queue-form {
                align-items: stretch;
                flex-direction: column;
            }

            .queue-form select,
            .queue-form button {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<header>
    <img src="mang-inasal-logo.png" alt="Mang Inasal Logo">

    <div>
        <h1>Mang Inasal Admin Dashboard</h1>
        <p>Check Before You Go</p>
    </div>
</header>

<main class="container">

    <div class="welcome">
        <h2>Welcome, <?= e($adminName) ?>!</h2>
        <p>Manage and monitor your system information below.</p>
    </div>

    <nav class="nav-links">
        <a href="customer_dashboard.php">Customer Dashboard</a>
        <a href="manage_products.php">Manage Products</a>
        <a href="availability.php">Product Availability</a>
        <a href="manage_orders.php">Manage Orders</a>
        <a href="order.php">Place an Order</a>
        <a href="my_orders.php">My Orders</a>
        <a href="feedback.php">Submit Feedback</a>
        <a href="admin_feedback.php">View Customer Feedback</a>
        <a href="logout.php">Logout</a>
    </nav>

    <!-- Dashboard Statistics -->
    <div class="cards">

        <div class="card">
            <p>Total Products</p>
            <h3><?= $productCount ?></h3>
        </div>

        <div class="card">
            <p>Available Products</p>
            <h3><?= $availableCount ?></h3>
        </div>

        <div class="card">
            <p>Total Orders</p>
            <h3><?= $orderCount ?></h3>
        </div>

        <div class="card">
            <p>Customer Feedback</p>
            <h3><?= $feedbackCount ?></h3>
        </div>

    </div>

    <!-- Pickup Queue Management -->
    <section class="section">

        <h2>Pickup Queue Management</h2>

        <p>
            Current Queue Mode:

            <span class="status <?= $queueMode === 'Open' ? 'available' : 'unavailable' ?>">
                <?= e($queueMode) ?>
            </span>
        </p>

        <?php if ($queueMessage !== ''): ?>
            <p class="queue-message">
                <?= e($queueMessage) ?>
            </p>
        <?php endif; ?>

        <p>
            <strong>Open:</strong> Pickup orders can be accepted.<br>
            <strong>Full:</strong> The pickup queue is temporarily full.<br>
            <strong>Closed:</strong> The pickup queue is closed.
        </p>

        <form class="queue-form" method="POST" action="admin.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($csrfToken) ?>"
            >

            <label for="queue_mode">
                Change pickup queue mode:
            </label>

            <select name="queue_mode" id="queue_mode" required>

                <option value="Open" <?= $queueMode === 'Open' ? 'selected' : '' ?>>
                    Open
                </option>

                <option value="Full" <?= $queueMode === 'Full' ? 'selected' : '' ?>>
                    Full
                </option>

                <option value="Closed" <?= $queueMode === 'Closed' ? 'selected' : '' ?>>
                    Closed
                </option>

            </select>

            <button type="submit" name="save_queue_mode" value="1">
                Save Queue Mode
            </button>

        </form>

    </section>

    <!-- Product Inventory -->
    <section class="section">

        <h2>Product Inventory</h2>

        <?php if ($products && $products->num_rows > 0): ?>

            <div class="table-wrap">
                <table>

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Product Name</th>
                            <th>Price</th>
                            <th>Availability</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php while ($product = $products->fetch_assoc()): ?>

                        <?php
                            $isAvailable = $product['availability'] === 'Available';
                        ?>

                        <tr>
                            <td><?= (int) $product['id'] ?></td>

                            <td><?= e($product['product_name']) ?></td>

                            <td>
                                ₱<?= number_format((float) $product['price'], 2) ?>
                            </td>

                            <td>
                                <span class="status <?= $isAvailable ? 'available' : 'unavailable' ?>">
                                    <?= e($product['availability']) ?>
                                </span>
                            </td>
                        </tr>

                    <?php endwhile; ?>

                    </tbody>
                </table>
            </div>

        <?php else: ?>

            <p class="empty">No products have been added yet.</p>

        <?php endif; ?>

    </section>

    <!-- Recent Customer Orders -->
    <section class="section">

        <h2>Recent Customer Orders</h2>

        <?php if ($orders && $orders->num_rows > 0): ?>

            <div class="table-wrap">
                <table>

                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Customer ID</th>
                            <th>Total Amount</th>
                            <th>Payment Method</th>
                            <th>Payment Status</th>
                            <th>Order Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php while ($order = $orders->fetch_assoc()): ?>

                        <tr>
                            <td><?= (int) $order['id'] ?></td>

                            <td><?= (int) $order['user_id'] ?></td>

                            <td>
                                ₱<?= number_format((float) $order['total_amount'], 2) ?>
                            </td>

                            <td><?= e($order['payment_method'] ?? '') ?></td>

                            <td><?= e($order['payment_status'] ?? '') ?></td>

                            <td><?= e($order['order_status'] ?? '') ?></td>
                        </tr>

                    <?php endwhile; ?>

                    </tbody>
                </table>
            </div>

        <?php else: ?>

            <p class="empty">No customer orders yet.</p>

        <?php endif; ?>

    </section>

    <!-- Recent Customer Feedback -->
    <section class="section">

        <h2>Recent Customer Feedback</h2>

        <?php if ($feedback && $feedback->num_rows > 0): ?>

            <div class="table-wrap">
                <table>

                    <thead>
                        <tr>
                            <th>Feedback ID</th>
                            <th>Customer ID</th>
                            <th>Order ID</th>
                            <th>Food Rating</th>
                            <th>Service Rating</th>
                            <th>Comments</th>
                            <th>Date Submitted</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php while ($item = $feedback->fetch_assoc()): ?>

                        <tr>
                            <td><?= (int) $item['id'] ?></td>

                            <td>
                                <?= $item['user_id'] === null
                                    ? '—'
                                    : (int) $item['user_id'] ?>
                            </td>

                            <td>
                                <?= $item['order_id'] === null
                                    ? '—'
                                    : (int) $item['order_id'] ?>
                            </td>

                            <td><?= (int) $item['food_rating'] ?>/5</td>

                            <td><?= (int) $item['service_rating'] ?>/5</td>

                            <td class="comments">
                                <?= e($item['comments'] ?? '') ?>
                            </td>

                            <td><?= e($item['created_at']) ?></td>
                        </tr>

                    <?php endwhile; ?>

                    </tbody>
                </table>
            </div>

        <?php else: ?>

            <p class="empty">No customer feedback yet.</p>

        <?php endif; ?>

    </section>

</main>

<footer>
    Mang Inasal Check Before You Go System
</footer>

</body>
</html>
