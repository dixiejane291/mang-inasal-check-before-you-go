
<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection failed.");
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];
$errorMessage = '';
$successMessage = '';

/* Mark one notification or all notifications as read */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';

    if (!is_string($postedToken) ||
        !hash_equals($csrfToken, $postedToken)) {
        $errorMessage = 'Invalid request. Please refresh the page and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'mark_read') {
            $notificationId = filter_input(
                INPUT_POST,
                'notification_id',
                FILTER_VALIDATE_INT
            );

            if ($notificationId && $notificationId > 0) {
                $stmt = $conn->prepare(
                    "UPDATE notifications
                     SET is_read = 1
                     WHERE id = ?
                     AND recipient_type = 'admin'"
                );

                if ($stmt) {
                    $stmt->bind_param('i', $notificationId);

                    if ($stmt->execute()) {
                        $successMessage = 'Notification marked as read.';
                    } else {
                        $errorMessage = 'Unable to update the notification.';
                    }

                    $stmt->close();
                } else {
                    $errorMessage = 'Unable to prepare the database request.';
                }
            } else {
                $errorMessage = 'Invalid notification ID.';
            }
        } elseif ($action === 'mark_all_read') {
            $stmt = $conn->prepare(
                "UPDATE notifications
                 SET is_read = 1
                 WHERE recipient_type = 'admin'
                 AND is_read = 0"
            );

            if ($stmt) {
                if ($stmt->execute()) {
                    $successMessage = 'All notifications marked as read.';
                } else {
                    $errorMessage = 'Unable to update notifications.';
                }

                $stmt->close();
            } else {
                $errorMessage = 'Unable to prepare the database request.';
            }
        }
    }
}

/* Count unread admin notifications */
$unreadCount = 0;

$countResult = $conn->query(
    "SELECT COUNT(*) AS total
     FROM notifications
     WHERE recipient_type = 'admin'
     AND is_read = 0"
);

if ($countResult) {
    $countRow = $countResult->fetch_assoc();
    $unreadCount = (int)($countRow['total'] ?? 0);
    $countResult->free();
}

/* Load notifications */
$result = $conn->query(
    "SELECT id, order_id, message, is_read, created_at
     FROM notifications
     WHERE recipient_type = 'admin'
     ORDER BY created_at DESC, id DESC"
);

function escapeHtml($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Notifications | Mang Inasal</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #f4f7f2;
            color: #263126;
        }

        .header {
            background: #08783e;
            color: white;
            padding: 18px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.12);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .brand img {
            width: 58px;
            height: 58px;
            object-fit: contain;
            background: white;
            border-radius: 50%;
            padding: 4px;
        }

        .brand h2 {
            margin: 0 0 5px;
            font-size: 21px;
        }

        .brand p {
            margin: 0;
            font-size: 13px;
            color: #e2f5e8;
        }

        .header-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-block;
            border: none;
            border-radius: 7px;
            padding: 11px 16px;
            text-decoration: none;
            font-weight: bold;
            font-size: 14px;
            cursor: pointer;
            transition: 0.2s;
        }

        .btn:hover {
            transform: translateY(-1px);
            opacity: 0.9;
        }

        .btn-yellow {
            background: #ffcc00;
            color: #263126;
        }

        .btn-white {
            background: white;
            color: #08783e;
        }

        .btn-green {
            background: #08783e;
            color: white;
        }

        .btn-small {
            padding: 9px 12px;
            font-size: 13px;
        }

        .container {
            width: 90%;
            max-width: 1050px;
            margin: 35px auto;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .page-heading h1 {
            color: #08783e;
            margin: 0 0 8px;
            font-size: 30px;
        }

        .page-heading p {
            color: #657065;
            margin: 0;
            line-height: 1.5;
        }

        .summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 18px;
            margin-bottom: 25px;
        }

        .summary-card {
            background: white;
            border-radius: 12px;
            padding: 22px;
            border-left: 5px solid #08783e;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.05);
        }

        .summary-card span {
            display: block;
            color: #657065;
            font-size: 14px;
            margin-bottom: 8px;
        }

        .summary-card strong {
            color: #08783e;
            font-size: 30px;
        }

        .message {
            padding: 13px 16px;
            margin-bottom: 18px;
            border-radius: 8px;
            font-size: 14px;
        }

        .success {
            background: #e1f5e8;
            color: #126335;
            border: 1px solid #b6e3c5;
        }

        .error {
            background: #fff0ee;
            color: #a1261d;
            border: 1px solid #f0c2bd;
        }

        .notification-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .notification {
            background: white;
            padding: 22px;
            border-radius: 12px;
            border: 1px solid #e1e8df;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.04);
        }

        .notification.unread {
            border-left: 5px solid #ffcc00;
            background: #fffef7;
        }

        .notification-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 12px;
        }

        .notification-title {
            font-size: 17px;
            font-weight: bold;
            color: #08783e;
        }

        .status {
            font-size: 12px;
            font-weight: bold;
            border-radius: 20px;
            padding: 6px 11px;
        }

        .status-unread {
            background: #fff0b3;
            color: #765800;
        }

        .status-read {
            background: #e5e9e5;
            color: #586158;
        }

        .notification p {
            line-height: 1.6;
            margin: 8px 0;
            overflow-wrap: anywhere;
        }

        .order-id {
            font-size: 14px;
            color: #3e4b3e;
        }

        .date {
            color: #7b857b;
            font-size: 12px;
            margin-top: 12px;
        }

        .notification-footer {
            display: flex;
            justify-content: flex-end;
            margin-top: 15px;
        }

        .empty {
            background: white;
            padding: 45px 20px;
            text-align: center;
            border-radius: 12px;
            border: 1px dashed #c8d4c6;
        }

        .empty h3 {
            color: #08783e;
            margin-top: 0;
        }

        .empty p {
            color: #657065;
        }

        .empty-icon {
            font-size: 42px;
            margin-bottom: 10px;
        }

        .footer {
            text-align: center;
            padding: 25px 15px;
            color: #778177;
            font-size: 12px;
        }

        @media (max-width: 600px) {
            .header {
                padding: 15px 5%;
            }

            .brand h2 {
                font-size: 17px;
            }

            .container {
                width: 92%;
                margin: 25px auto;
            }

            .page-heading h1 {
                font-size: 25px;
            }

            .notification {
                padding: 17px;
            }
        }
    </style>
</head>

<body>

<header class="header">
    <div class="brand">
        <img src="mang-inasal-logo.png"
             alt="Mang Inasal Logo"
             onerror="this.style.display='none'">

        <div>
            <h2>Mang Inasal</h2>
            <p>Check Before You Go</p>
        </div>
    </div>

    <div class="header-actions">
        <a href="customer_dashboard.php" class="btn btn-yellow">
            &#8592; Dashboard
        </a>

        <a href="logout.php" class="btn btn-white">
            Logout
        </a>
    </div>
</header>

<main class="container">

    <div class="page-heading">
        <div>
            <h1>Admin Notifications</h1>
            <p>Stay updated about customer orders and system activity.</p>
        </div>

        <?php if ($unreadCount > 0): ?>
            <form method="POST">
                <input type="hidden"
                       name="csrf_token"
                       value="<?= escapeHtml($csrfToken) ?>">

                <input type="hidden"
                       name="action"
                       value="mark_all_read">

                <button type="submit" class="btn btn-green">
                    Mark All as Read
                </button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($successMessage !== ''): ?>
        <div class="message success">
            <?= escapeHtml($successMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>
        <div class="message error">
            <?= escapeHtml($errorMessage) ?>
        </div>
    <?php endif; ?>

    <div class="summary">
        <div class="summary-card">
            <span>Total Notifications</span>
            <strong>
                <?php
                if ($result) {
                    echo (int)$result->num_rows;
                } else {
                    echo '0';
                }
                ?>
            </strong>
        </div>

        <div class="summary-card">
            <span>Unread Notifications</span>
            <strong><?= $unreadCount ?></strong>
        </div>
    </div>

    <?php if (!$result): ?>

        <div class="message error">
            Unable to load notifications. Please check your database table.
        </div>

    <?php elseif ($result->num_rows === 0): ?>

        <div class="empty">
            <div class="empty-icon">&#128276;</div>
            <h3>No Notifications Yet</h3>
            <p>New customer order notifications will appear here.</p>
        </div>

    <?php else: ?>

        <div class="notification-list">

            <?php while ($row = $result->fetch_assoc()): ?>
                <?php $isUnread = (int)$row['is_read'] === 0; ?>

                <article class="notification <?= $isUnread ? 'unread' : '' ?>">

                    <div class="notification-top">
                        <div class="notification-title">
                            <?= $isUnread ? 'New Notification' : 'Notification' ?>
                        </div>

                        <span class="status <?= $isUnread ? 'status-unread' : 'status-read' ?>">
                            <?= $isUnread ? 'Unread' : 'Read' ?>
                        </span>
                    </div>

                    <p><?= escapeHtml($row['message']) ?></p>

                    <?php if ($row['order_id'] !== null): ?>
                        <p class="order-id">
                            <strong>Order ID:</strong>
                            #<?= (int)$row['order_id'] ?>
                        </p>
                    <?php endif; ?>

                    <div class="date">
                        <?= escapeHtml($row['created_at']) ?>
                    </div>

                    <?php if ($isUnread): ?>
                        <div class="notification-footer">
                            <form method="POST">
                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= escapeHtml($csrfToken) ?>">

                                <input type="hidden"
                                       name="action"
                                       value="mark_read">

                                <input type="hidden"
                                       name="notification_id"
                                       value="<?= (int)$row['id'] ?>">

                                <button type="submit" class="btn btn-green btn-small">
                                    &#10003; Mark as Read
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>

                </article>

            <?php endwhile; ?>

        </div>

    <?php endif; ?>

</main>

<footer class="footer">
    &copy; <?= date('Y') ?> Mang Inasal Check Before You Go
</footer>

</body>
</html>
