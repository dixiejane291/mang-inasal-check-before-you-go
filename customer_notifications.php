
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

$message = '';
$error = '';

/*
|--------------------------------------------------------------------------
| Handle notification actions
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_read') {
        $notificationId = filter_input(
            INPUT_POST,
            'notification_id',
            FILTER_VALIDATE_INT
        );

        if ($notificationId) {
            $stmt = $conn->prepare("
                UPDATE notifications
                SET is_read = 1
                WHERE id = ?
                  AND recipient_type = 'customer'
                  AND recipient_id = ?
            ");

            if ($stmt) {
                $stmt->bind_param(
                    "ii",
                    $notificationId,
                    $customerId
                );

                if ($stmt->execute()) {
                    $message = 'Notification marked as read.';
                } else {
                    $error = 'Unable to update the notification.';
                }

                $stmt->close();
            } else {
                $error = 'Unable to prepare the notification update.';
            }
        }
    } elseif ($action === 'mark_all_read') {
        $stmt = $conn->prepare("
            UPDATE notifications
            SET is_read = 1
            WHERE recipient_type = 'customer'
              AND recipient_id = ?
              AND is_read = 0
        ");

        if ($stmt) {
            $stmt->bind_param("i", $customerId);

            if ($stmt->execute()) {
                $message = 'All your notifications have been marked as read.';
            } else {
                $error = 'Unable to mark all notifications as read.';
            }

            $stmt->close();
        } else {
            $error = 'Unable to prepare the notification update.';
        }
    }

    // Redirect after POST to prevent duplicate submissions.
    if ($message !== '') {
        $_SESSION['notification_flash'] = $message;
    } elseif ($error !== '') {
        $_SESSION['notification_error'] = $error;
    }

    header("Location: customer_notifications.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Display one-time messages
|--------------------------------------------------------------------------
*/

$message = $_SESSION['notification_flash'] ?? '';
$error = $_SESSION['notification_error'] ?? '';

unset(
    $_SESSION['notification_flash'],
    $_SESSION['notification_error']
);

/*
|--------------------------------------------------------------------------
| Count customer notifications
|--------------------------------------------------------------------------
*/

$totalNotifications = 0;
$unreadNotifications = 0;
$notifications = [];

$countStmt = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END), 0)
            AS unread
    FROM notifications
    WHERE recipient_type = 'customer'
      AND recipient_id = ?
");

if ($countStmt) {
    $countStmt->bind_param("i", $customerId);

    if ($countStmt->execute()) {
        $countResult = $countStmt->get_result();
        $countRow = $countResult->fetch_assoc();

        $totalNotifications = (int) ($countRow['total'] ?? 0);
        $unreadNotifications = (int) ($countRow['unread'] ?? 0);

        $countResult->free();
    }

    $countStmt->close();
}

/*
|--------------------------------------------------------------------------
| Get notifications for the logged-in customer only
|--------------------------------------------------------------------------
*/

$listStmt = $conn->prepare("
    SELECT id, message, order_id, is_read, created_at
    FROM notifications
    WHERE recipient_type = 'customer'
      AND recipient_id = ?
    ORDER BY is_read ASC, created_at DESC, id DESC
");

if ($listStmt) {
    $listStmt->bind_param("i", $customerId);

    if ($listStmt->execute()) {
        $result = $listStmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $notifications[] = $row;
        }

        $result->free();
    } else {
        $error = 'Unable to load your notifications.';
    }

    $listStmt->close();
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Notifications | Mang Inasal</title>

    <style>
        :root {
            --green: #27823b;
            --dark-green: #1d642d;
            --yellow: #f5c542;
            --cream: #fffdf4;
            --white: #ffffff;
            --red: #d32f2f;
            --text: #263328;
            --muted: #657066;
            --border: #e5eadf;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: var(--cream);
            color: var(--text);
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
            width: 85px;
            height: 72px;
            object-fit: contain;
            background: white;
            border-radius: 10px;
            padding: 4px;
            flex-shrink: 0;
        }

        .brand h1 {
            margin: 0 0 6px;
            font-size: 25px;
        }

        .brand p {
            margin: 0;
            font-size: 14px;
        }

        .header-actions {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header-actions a {
            text-decoration: none;
            font-weight: bold;
            padding: 11px 15px;
            border-radius: 7px;
            white-space: nowrap;
        }

        .dashboard-link {
            color: white;
            border: 1px solid white;
        }

        .dashboard-link:hover {
            background: var(--dark-green);
        }

        .logout {
            background: var(--yellow);
            color: var(--dark-green);
        }

        .logout:hover {
            background: #e8b72f;
        }

        .container {
            width: 90%;
            max-width: 1000px;
            margin: 35px auto;
            min-height: 60vh;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h2 {
            color: var(--dark-green);
            margin: 0 0 10px;
            font-size: 30px;
        }

        .page-heading p {
            color: var(--muted);
            line-height: 1.6;
            margin: 0;
        }

        .summary {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 25px;
        }

        .summary-card {
            background: white;
            padding: 22px;
            border-radius: 10px;
            border-left: 6px solid var(--green);
            box-shadow: 0 3px 12px #0000000a;
        }

        .summary-card.unread {
            border-left-color: var(--yellow);
        }

        .summary-card p {
            color: var(--muted);
            margin: 0 0 8px;
        }

        .summary-card h3 {
            font-size: 30px;
            margin: 0;
            color: var(--dark-green);
        }

        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin: 25px 0 15px;
        }

        .toolbar h3 {
            margin: 0;
            color: var(--dark-green);
        }

        .button {
            display: inline-block;
            border: none;
            cursor: pointer;
            background: var(--green);
            color: white;
            text-decoration: none;
            padding: 11px 15px;
            border-radius: 7px;
            font-weight: bold;
            font-size: 14px;
        }

        .button:hover {
            background: var(--dark-green);
        }

        .button:disabled {
            background: #aab5aa;
            cursor: not-allowed;
        }

        .notification-list {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .notification {
            display: flex;
            align-items: flex-start;
            gap: 15px;
            background: white;
            border: 1px solid var(--border);
            border-left: 5px solid var(--green);
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 3px 10px #00000008;
        }

        .notification.unread {
            background: #fffbed;
            border-left-color: var(--yellow);
        }

        .notification-icon {
            font-size: 27px;
            flex-shrink: 0;
        }

        .notification-content {
            flex: 1;
            min-width: 0;
        }

        .notification-content h4 {
            color: var(--dark-green);
            margin: 0 0 9px;
            font-size: 17px;
        }

        .notification-content p {
            margin: 0 0 12px;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .notification-meta {
            font-size: 13px;
            color: var(--muted);
            line-height: 1.7;
        }

        .status {
            display: inline-block;
            font-size: 12px;
            font-weight: bold;
            padding: 5px 9px;
            border-radius: 20px;
            margin-bottom: 10px;
        }

        .status.unread-status {
            background: #fff0b3;
            color: #755600;
        }

        .status.read-status {
            background: #e6f4e8;
            color: var(--dark-green);
        }

        .mark-read-form {
            margin-top: 12px;
        }

        .mark-read {
            background: white;
            border: 1px solid var(--green);
            color: var(--dark-green);
            padding: 8px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
        }

        .mark-read:hover {
            background: #eaf5eb;
        }

        .empty-state {
            background: white;
            padding: 45px 20px;
            text-align: center;
            border-radius: 12px;
            border: 1px solid var(--border);
        }

        .empty-state .icon {
            font-size: 45px;
            margin-bottom: 10px;
        }

        .empty-state h3 {
            color: var(--dark-green);
        }

        .empty-state p {
            color: var(--muted);
            line-height: 1.6;
        }

        .alert {
            padding: 14px 16px;
            margin-bottom: 18px;
            border-radius: 7px;
            line-height: 1.5;
        }

        .alert.success {
            background: #e8f5e9;
            color: #1d642d;
            border: 1px solid #b7dfbd;
        }

        .alert.error {
            background: #ffebee;
            color: #b71c1c;
            border: 1px solid #f5c2c7;
        }

        footer {
            text-align: center;
            padding: 22px;
            background: var(--dark-green);
            color: white;
            margin-top: 50px;
        }

        footer p {
            margin: 5px;
            line-height: 1.5;
        }

        @media (max-width: 650px) {
            header {
                padding: 15px;
                flex-wrap: wrap;
            }

            .logo {
                width: 65px;
                height: 58px;
            }

            .brand h1 {
                font-size: 20px;
            }

            .header-actions {
                width: 100%;
                margin-left: 0;
                flex-wrap: wrap;
            }

            .container {
                width: 92%;
                margin-top: 24px;
            }

            .page-heading h2 {
                font-size: 25px;
            }

            .summary {
                grid-template-columns: 1fr;
            }

            .notification {
                padding: 15px;
                gap: 10px;
            }

            .toolbar {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>
</head>

<body>

<header>
    <img
        src="<?php echo e($logoPath); ?>"
        alt="Mang Inasal Logo"
        class="logo"
        onerror="this.style.display='none';"
    >

    <div class="brand">
        <h1>Mang Inasal</h1>
        <p>Check Before You Go</p>
    </div>

    <div class="header-actions">
        <a href="customer_dashboard.php" class="dashboard-link">
            &larr; Dashboard
        </a>

        <a href="logout.php" class="logout">
            Log Out
        </a>
    </div>
</header>

<main class="container">

    <section class="page-heading">
        <h2>My Notifications</h2>
        <p>
            Hello, <?php echo e($customerName); ?>!
            Stay updated about your orders and payment status.
        </p>
    </section>

    <?php if ($message !== ''): ?>
        <div class="alert success">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert error">
            <?php echo e($error); ?>
        </div>
    <?php endif; ?>

    <section class="summary">
        <div class="summary-card">
            <p>My Total Notifications</p>
            <h3><?php echo $totalNotifications; ?></h3>
        </div>

        <div class="summary-card unread">
            <p>Unread Notifications</p>
            <h3><?php echo $unreadNotifications; ?></h3>
        </div>
    </section>

    <div class="toolbar">
        <h3>Recent Notifications</h3>

        <form method="POST" action="customer_notifications.php">
            <input type="hidden" name="action" value="mark_all_read">

            <button
                type="submit"
                class="button"
                <?php echo $unreadNotifications === 0 ? 'disabled' : ''; ?>
            >
                Mark All as Read
            </button>
        </form>
    </div>

    <?php if (empty($notifications)): ?>

        <section class="empty-state">
            <div class="icon">&#128276;</div>
            <h3>No Notifications Yet</h3>
            <p>
                You don't have any notifications yet.
                Updates about your orders will appear here.
            </p>
            <a href="my_orders.php" class="button">View My Orders</a>
        </section>

    <?php else: ?>

        <section class="notification-list">

            <?php foreach ($notifications as $notification): ?>
                <?php
                    $isUnread = (int) $notification['is_read'] === 0;
                    $orderId = $notification['order_id'];
                ?>

                <article class="notification <?php echo $isUnread ? 'unread' : ''; ?>">

                    <div class="notification-icon">
                        <?php echo $isUnread ? '&#128276;' : '&#9989;'; ?>
                    </div>

                    <div class="notification-content">

                        <span class="status <?php echo $isUnread ? 'unread-status' : 'read-status'; ?>">
                            <?php echo $isUnread ? 'UNREAD' : 'READ'; ?>
                        </span>

                        <h4>
                            <?php echo $isUnread ? 'New Update' : 'Notification'; ?>
                        </h4>

                        <p>
                            <?php echo e($notification['message']); ?>
                        </p>

                        <div class="notification-meta">
                            <?php if ($orderId !== null && $orderId !== ''): ?>
                                <strong>Order ID:</strong>
                                #<?php echo (int) $orderId; ?><br>
                            <?php endif; ?>

                            <strong>Date:</strong>
                            <?php
                                echo e(
                                    !empty($notification['created_at'])
                                        ? date(
                                            'M d, Y h:i A',
                                            strtotime($notification['created_at'])
                                        )
                                        : 'Date unavailable'
                                );
                            ?>
                        </div>

                        <?php if ($isUnread): ?>
                            <form
                                method="POST"
                                action="customer_notifications.php"
                                class="mark-read-form"
                            >
                                <input
                                    type="hidden"
                                    name="action"
                                    value="mark_read"
                                >

                                <input
                                    type="hidden"
                                    name="notification_id"
                                    value="<?php echo (int) $notification['id']; ?>"
                                >

                                <button type="submit" class="mark-read">
                                    Mark as Read
                                </button>
                            </form>
                        <?php endif; ?>

                    </div>
                </article>

            <?php endforeach; ?>

        </section>

    <?php endif; ?>

</main>

<footer>
    <p><strong>Check Before You Go</strong></p>
    <p>Mang Inasal Customer Ordering and Availability System</p>
    <p>&copy; <?php echo date('Y'); ?> All rights reserved.</p>
</footer>

</body>
</html>
