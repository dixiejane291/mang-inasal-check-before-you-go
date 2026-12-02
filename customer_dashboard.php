
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/db.php';

$customerId = (int) $_SESSION['user_id'];
$customerName = $_SESSION['full_name'] ?? 'Customer';
$logoPath = 'mang-inasal-logo.png';

$unreadNotificationCount = 0;

// Count unread notifications only if the table exists.
if (isset($conn) && $conn instanceof mysqli) {
    try {
        $tableCheck = $conn->query("SHOW TABLES LIKE 'notifications'");

        if ($tableCheck && $tableCheck->num_rows > 0) {
            $stmt = $conn->prepare("
                SELECT COUNT(*) AS total
                FROM notifications
                WHERE recipient_type = 'customer'
                  AND recipient_id = ?
                  AND is_read = 0
            ");

            if ($stmt) {
                $stmt->bind_param("i", $customerId);

                if ($stmt->execute()) {
                    $result = $stmt->get_result();
                    $row = $result->fetch_assoc();

                    $unreadNotificationCount = (int) ($row['total'] ?? 0);
                }

                $stmt->close();
            }
        }

        if ($tableCheck) {
            $tableCheck->close();
        }
    } catch (Throwable $e) {
        error_log("Notification count error: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customer Dashboard | Mang Inasal</title>

    <style>
        :root {
            --green: #27823b;
            --dark-green: #1d642d;
            --yellow: #f5c542;
            --cream: #fffdf4;
            --white: #ffffff;
            --red: #d32f2f;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: var(--cream);
            color: #263328;
        }

        header {
            background: var(--green);
            color: var(--white);
            padding: 18px 7%;
            display: flex;
            align-items: center;
            gap: 15px;
            border-bottom: 6px solid var(--yellow);
        }

        .logo {
            display: block;
            width: 90px;
            height: 75px;
            object-fit: contain;
            background: white;
            border-radius: 10px;
            padding: 4px;
            flex-shrink: 0;
        }

        .brand {
            min-width: 0;
        }

        header h1 {
            margin: 0 0 6px;
            font-size: 25px;
        }

        header p {
            margin: 0;
            font-size: 14px;
        }

        .header-actions {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .notification-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            padding: 10px;
            border: 2px solid var(--yellow);
            border-radius: 8px;
            background: var(--dark-green);
            color: white;
            text-decoration: none;
            min-width: 48px;
            min-height: 44px;
        }

        .notification-link:hover {
            background: #174d24;
        }

        .bell-icon {
            font-size: 23px;
            line-height: 1;
        }

        .notification-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 19px;
            height: 19px;
            padding: 0 5px;
            border-radius: 50px;
            background: var(--red);
            color: white;
            font-size: 11px;
            font-weight: bold;
        }

        .logout {
            background: var(--yellow);
            color: var(--dark-green);
            text-decoration: none;
            padding: 11px 16px;
            border-radius: 7px;
            font-weight: bold;
            white-space: nowrap;
        }

        .logout:hover {
            background: #e8b72f;
        }

        .container {
            width: 90%;
            max-width: 1100px;
            margin: 35px auto;
        }

        .welcome {
            background: var(--white);
            padding: 25px;
            border-left: 7px solid var(--yellow);
            border-radius: 10px;
            box-shadow: 0 3px 12px #00000010;
        }

        .welcome h2 {
            color: var(--dark-green);
            margin-top: 0;
        }

        .welcome p {
            line-height: 1.7;
        }

        .section-title {
            color: var(--dark-green);
            margin: 30px 0 15px;
        }

        .cards {
            display: grid;
            grid-template-columns: repeat(
                auto-fit,
                minmax(220px, 1fr)
            );
            gap: 20px;
        }

        .card {
            background: var(--white);
            border: 1px solid #e5eadf;
            border-top: 5px solid var(--green);
            padding: 24px;
            border-radius: 12px;
            box-shadow: 0 3px 12px #0000000a;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }

        .card h3 {
            color: var(--dark-green);
            margin-top: 0;
        }

        .card p {
            color: #58645a;
            line-height: 1.6;
            flex-grow: 1;
        }

        .card-icon {
            font-size: 32px;
            margin-bottom: 12px;
        }

        .button {
            display: inline-block;
            background: var(--green);
            color: white;
            text-decoration: none;
            padding: 11px 17px;
            border-radius: 7px;
            font-weight: bold;
            margin-top: 8px;
        }

        .button:hover {
            background: var(--dark-green);
        }

        .notice {
            background: #fff4cc;
            border-left: 5px solid var(--yellow);
            padding: 15px;
            border-radius: 6px;
            line-height: 1.6;
            margin-top: 20px;
        }

        .queue-card {
            border-top-color: var(--yellow);
        }

        .queue-number {
            color: var(--dark-green);
            font-size: 28px;
            font-weight: bold;
        }

        .queue-status {
            background: #fff4cc;
            border-left: 5px solid var(--yellow);
            padding: 12px;
            border-radius: 6px;
            line-height: 1.6;
            width: 100%;
            margin: 8px 0 12px;
        }

        .queue-status p {
            margin: 8px 0;
        }

        .queue-detail {
            font-size: 15px;
            line-height: 1.7;
            margin: 5px 0;
        }

        footer {
            text-align: center;
            padding: 20px;
            background: var(--dark-green);
            color: white;
            margin-top: 50px;
        }

        footer p {
            margin: 5px;
            line-height: 1.5;
        }

        @media (max-width: 600px) {
            header {
                padding: 15px;
                flex-wrap: wrap;
            }

            .logo {
                width: 65px;
                height: 58px;
            }

            header h1 {
                font-size: 20px;
            }

            .header-actions {
                width: 100%;
                margin-left: 0;
                flex-wrap: wrap;
            }

            .container {
                width: 92%;
                margin-top: 22px;
            }

            .welcome {
                padding: 20px;
            }
        }
    </style>
</head>

<body>

<header>
    <img
        src="<?php echo htmlspecialchars($logoPath, ENT_QUOTES, 'UTF-8'); ?>"
        alt="Mang Inasal Logo"
        class="logo"
        onerror="this.style.display='none';"
    >

    <div class="brand">
        <h1>Mang Inasal</h1>
        <p>Check Before You Go</p>
    </div>

    <div class="header-actions">
        <a
            href="customer_notifications.php"
            class="notification-link"
            aria-label="Notifications"
            title="View notifications"
        >
            <span class="bell-icon">&#128276;</span>

            <?php if ($unreadNotificationCount > 0): ?>
                <span class="notification-badge">
                    <?php echo $unreadNotificationCount > 99
                        ? '99+'
                        : $unreadNotificationCount; ?>
                </span>
            <?php endif; ?>
        </a>

        <a href="logout.php" class="logout">Log Out</a>
    </div>
</header>

<main class="container">

    <section class="welcome">
        <h2>
            Welcome,
            <?php echo htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8'); ?>!
        </h2>

        <p>
            Welcome to <strong>Check Before You Go</strong>,
            your Mang Inasal customer dashboard.
        </p>

        <p>
            Check item availability before traveling to the branch,
            place your order, review your order status, and share
            your experience with us.
        </p>

        <div class="notice">
            <strong>Before you travel:</strong>
            Visit the availability page to check the listed status
            of your preferred items. Availability depends on the
            latest information entered by the branch.
        </div>
    </section>

    <h2 class="section-title">Live Customer Queue</h2>

    <section class="cards">

        <article class="card queue-card">
            <div class="card-icon">&#9203;</div>

            <h3>Current Waiting Queue</h3>

            <p>
                Active pickup orders:
                <strong id="waitingCount">Loading...</strong>
            </p>

            <p>
                Estimated total queue time:
                <strong id="waitingTime">Calculating...</strong>
            </p>

            <div class="queue-status">
                <strong>Your Queue Information</strong>

                <p class="queue-detail">
                    Your queue number:
                    <strong id="customerQueueNumber">Loading...</strong>
                </p>

                <p class="queue-detail">
                    Active orders ahead of you:
                    <strong id="ordersAhead">Calculating...</strong>
                </p>

                <p class="queue-detail">
                    Estimated wait for your order:
                    <strong id="customerWaitTime">Calculating...</strong>
                </p>

                <p id="queueMessage">
                    Loading the latest queue information...
                </p>

                <small id="queueUpdated">Updating...</small>
            </div>

            <a href="my_orders.php" class="button">
                View My Orders
            </a>
        </article>

    </section>

    <h2 class="section-title">What would you like to do?</h2>

    <section class="cards">

        <article class="card">
            <div class="card-icon">&#128722;</div>
            <h3>Order Online</h3>
            <p>
                View the menu, choose your food, and place a pickup
                order through the system.
            </p>
            <a href="order.php" class="button">Order Now</a>
        </article>

        <article class="card">
            <div class="card-icon">&#128269;</div>
            <h3>Check Availability</h3>
            <p>
                Check the availability information for items such
                as PM1 and PM2 before traveling to the branch.
            </p>
            <a href="availability.php" class="button">
                Check Items
            </a>
        </article>

        <article class="card">
            <div class="card-icon">&#128203;</div>
            <h3>My Orders</h3>
            <p>
                Review your orders and check their current status,
                such as pending, confirmed, preparing, or ready.
            </p>
            <a href="my_orders.php" class="button">
                View My Orders
            </a>
        </article>

        <article class="card">
            <div class="card-icon">&#11088;</div>
            <h3>Give Feedback</h3>
            <p>
                Share your experience with the food, rice texture,
                taste, and customer service.
            </p>
            <a href="feedback.php" class="button">
                Send Feedback
            </a>
        </article>

    </section>

</main>

<footer>
    <p><strong>Check Before You Go</strong></p>
    <p>Mang Inasal Customer Ordering and Availability System</p>
    <p>&copy; <?php echo date('Y'); ?> All rights reserved.</p>
</footer>

<script>
async function updateQueue() {
    const countElement = document.getElementById('waitingCount');
    const timeElement = document.getElementById('waitingTime');
    const numberElement = document.getElementById('customerQueueNumber');
    const aheadElement = document.getElementById('ordersAhead');
    const customerWaitElement = document.getElementById('customerWaitTime');
    const messageElement = document.getElementById('queueMessage');
    const updatedElement = document.getElementById('queueUpdated');

    try {
        const response = await fetch('queue_status.php', {
            cache: 'no-store'
        });

        if (!response.ok) {
            throw new Error('Unable to load queue information.');
        }

        const data = await response.json();

        if (!data.success) {
            throw new Error(
                data.message || 'Unable to load queue information.'
            );
        }

        countElement.textContent =
            Number(data.waiting_count) + ' orders';

        timeElement.textContent =
            Number(data.estimated_wait_minutes) + ' minutes';

        if (data.customer_queue_number !== null) {
            numberElement.textContent = '#' + data.customer_queue_number;
        } else {
            numberElement.textContent = 'No active order';
        }

        if (data.orders_ahead !== null) {
            aheadElement.textContent = data.orders_ahead;

            customerWaitElement.textContent =
                Number(data.estimated_wait_for_customer) + ' minutes';
        } else {
            aheadElement.textContent = 'No active order';
            customerWaitElement.textContent = 'Not available';
        }

        if (data.customer_order_id !== null) {
            messageElement.textContent =
                'Queue information is based on your most recent active ' +
                'pickup order. Waiting times are estimates and may change.';
        } else {
            messageElement.textContent =
                'You have no active pickup order. Place a pickup order ' +
                'to see your queue information.';
        }

        updatedElement.textContent =
            'Last updated: ' + data.updated_at;

    } catch (error) {
        countElement.textContent = 'Unavailable';
        timeElement.textContent = 'Unavailable';
        numberElement.textContent = 'Unavailable';
        aheadElement.textContent = 'Unavailable';
        customerWaitElement.textContent = 'Unavailable';

        messageElement.textContent =
            'Queue information could not be loaded. Please try again.';

        updatedElement.textContent =
            'Waiting for the next update...';

        console.error('Queue update error:', error);
    }
}

updateQueue();
setInterval(updateQueue, 15000);
</script>

</body>
</html>
