<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once __DIR__ . '/db.php';

$user_id = (int)$_SESSION['user_id'];
$message = "";
$messageType = "";
$orders = [];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Get this customer's unread notification count.
$unreadNotificationCount = 0;

$notificationStmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM notifications
    WHERE recipient_type = 'customer'
      AND recipient_id = ?
      AND is_read = 0
");

if ($notificationStmt) {
    $notificationStmt->bind_param("i", $user_id);
    $notificationStmt->execute();

    $notificationResult = $notificationStmt->get_result();
    $notificationRow = $notificationResult->fetch_assoc();

    $unreadNotificationCount = (int)($notificationRow['total'] ?? 0);
    $notificationStmt->close();
}

// Get only orders belonging to the logged-in customer.
$orderQuery = $conn->prepare(
    "SELECT id, total_amount, order_status, order_date
     FROM orders
     WHERE user_id = ?
     ORDER BY id DESC"
);

if ($orderQuery) {
    $orderQuery->bind_param("i", $user_id);
    $orderQuery->execute();

    $orderResult = $orderQuery->get_result();

    while ($row = $orderResult->fetch_assoc()) {
        $orders[] = $row;
    }

    $orderQuery->close();
}

// Preserve form values after validation errors.
$selectedOrder = $_POST['order_id'] ?? '';
$foodRating = $_POST['food_rating'] ?? '';
$serviceRating = $_POST['service_rating'] ?? '';
$comments = $_POST['comments'] ?? '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $food_rating = isset($_POST['food_rating'])
        ? (int)$_POST['food_rating'] : 0;

    $service_rating = isset($_POST['service_rating'])
        ? (int)$_POST['service_rating'] : 0;

    $comments = trim($_POST['comments'] ?? '');

    $order_id = (
        isset($_POST['order_id']) &&
        $_POST['order_id'] !== ''
    ) ? filter_var(
        $_POST['order_id'],
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    ) : null;

    if (
        $food_rating < 1 || $food_rating > 5 ||
        $service_rating < 1 || $service_rating > 5
    ) {
        $message = "Please select ratings from 1 to 5.";
        $messageType = "error";

    } elseif (strlen($comments) > 5000) {
        $message = "Comments must not exceed 5000 characters.";
        $messageType = "error";

    } elseif (
        isset($_POST['order_id']) &&
        $_POST['order_id'] !== '' &&
        $order_id === false
    ) {
        $message = "Please select a valid order.";
        $messageType = "error";

    } else {
        // Verify that the selected order belongs to this customer.
        $validOrder = true;

        if ($order_id !== null) {
            $check = $conn->prepare(
                "SELECT id
                 FROM orders
                 WHERE id = ? AND user_id = ?"
            );

            if (!$check) {
                $message = "Unable to verify your order.";
                $messageType = "error";
                $validOrder = false;
            } else {
                $check->bind_param("ii", $order_id, $user_id);
                $check->execute();
                $checkResult = $check->get_result();

                if ($checkResult->num_rows === 0) {
                    $message = "The selected order was not found. Please select one of your own orders.";
                    $messageType = "error";
                    $validOrder = false;
                }

                $check->close();
            }
        }

        if ($validOrder) {
            $stmt = $conn->prepare(
                "INSERT INTO feedback
                 (user_id, order_id, food_rating, service_rating, comments)
                 VALUES (?, ?, ?, ?, ?)"
            );

            if (!$stmt) {
                $message = "Unable to prepare feedback submission.";
                $messageType = "error";
            } else {
                $stmt->bind_param(
                    "iiiis",
                    $user_id,
                    $order_id,
                    $food_rating,
                    $service_rating,
                    $comments
                );

                if ($stmt->execute()) {
                    $stmt->close();
                    $conn->close();

                    header("Location: feedback.php?submitted=1");
                    exit();
                } else {
                    $message = "Unable to submit feedback. Please try again.";
                    $messageType = "error";
                    $stmt->close();
                }
            }
        }
    }
}

if (isset($_GET['submitted']) && $_GET['submitted'] === '1') {
    $message = "Thank you! Your feedback has been submitted successfully.";
    $messageType = "success";

    $selectedOrder = '';
    $foodRating = '';
    $serviceRating = '';
    $comments = '';
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customer Feedback | Mang Inasal</title>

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
            padding: 15px 7%;
            display: flex;
            align-items: center;
            gap: 15px;
            border-bottom: 6px solid #f5c542;
        }

        header img {
            width: 65px;
            height: 65px;
            object-fit: contain;
            background: white;
            border-radius: 8px;
            padding: 4px;
            flex-shrink: 0;
        }

        .brand {
            flex: 1;
        }

        header h1 {
            margin: 0 0 5px;
            font-size: 23px;
        }

        header p {
            margin: 0;
            font-size: 14px;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .notification-link {
            position: relative;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 45px;
            height: 45px;
            flex-shrink: 0;
            background: #1d642d;
            color: white;
            border: 2px solid #f5c542;
            border-radius: 50%;
            text-decoration: none;
            font-size: 23px;
        }

        .notification-link:hover {
            background: #174e24;
        }

        .notification-badge {
            position: absolute;
            top: -7px;
            right: -7px;
            min-width: 21px;
            height: 21px;
            padding: 2px 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #e53935;
            color: white;
            border: 2px solid white;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
        }

        .dashboard-link {
            display: inline-block;
            background: #f5c542;
            color: #1d642d;
            padding: 11px 13px;
            border-radius: 7px;
            text-decoration: none;
            font-weight: bold;
            white-space: nowrap;
        }

        .container {
            width: 92%;
            max-width: 650px;
            margin: 35px auto;
            background: white;
            padding: 28px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
        }

        h2 {
            color: #1d642d;
            margin-top: 0;
        }

        .intro {
            color: #606b60;
            line-height: 1.6;
        }

        label {
            display: block;
            margin-top: 20px;
            margin-bottom: 8px;
            font-weight: bold;
        }

        select,
        textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5c5;
            border-radius: 7px;
            font-size: 15px;
            background: white;
            color: #263528;
        }

        select:focus,
        textarea:focus {
            outline: 2px solid #27823b;
            border-color: #27823b;
        }

        textarea {
            resize: vertical;
            min-height: 110px;
        }

        button {
            width: 100%;
            margin-top: 24px;
            padding: 14px;
            border: none;
            border-radius: 7px;
            background: #f5c542;
            color: #24351f;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #e7b72d;
        }

        .message {
            padding: 12px;
            margin: 18px 0;
            border-radius: 7px;
            line-height: 1.5;
        }

        .success {
            background: #e4f5e7;
            color: #1d642d;
        }

        .error {
            background: #fff0d2;
            color: #754e00;
        }

        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: #1d642d;
            font-weight: bold;
            text-decoration: none;
        }

        .back-link:hover {
            text-decoration: underline;
        }

        .note {
            font-size: 13px;
            color: #687267;
            line-height: 1.5;
            margin-top: 7px;
        }

        .empty-orders {
            padding: 12px;
            margin-top: 12px;
            border-radius: 7px;
            background: #fff8df;
            color: #715b13;
            font-size: 14px;
            line-height: 1.5;
        }

        @media (max-width: 600px) {
            header {
                padding: 12px 4%;
                flex-wrap: wrap;
            }

            header img {
                width: 52px;
                height: 52px;
            }

            header h1 {
                font-size: 19px;
            }

            .header-actions {
                width: 100%;
                justify-content: flex-end;
            }

            .container {
                padding: 20px;
            }
        }
    </style>
</head>

<body>

<header>
    <img src="mang-inasal-logo.png" alt="Mang Inasal Logo">

    <div class="brand">
        <h1>Mang Inasal</h1>
        <p>Check Before You Go</p>
    </div>

    <div class="header-actions">
        <a
            class="notification-link"
            href="customer_notifications.php"
            aria-label="Notifications"
            title="Notifications"
        >
            <span aria-hidden="true">🔔</span>

            <?php if ($unreadNotificationCount > 0): ?>
                <span class="notification-badge">
                    <?= $unreadNotificationCount > 99
                        ? '99+'
                        : $unreadNotificationCount ?>
                </span>
            <?php endif; ?>
        </a>

        <a class="dashboard-link" href="customer_dashboard.php">
            Dashboard
        </a>
    </div>
</header>

<main class="container">

    <h2>Customer Feedback</h2>

    <p class="intro">
        We value your experience! Select your order, rate our food and
        service, and share your comments to help us improve.
    </p>

    <?php if ($unreadNotificationCount > 0): ?>
        <p>
            You have <?= $unreadNotificationCount ?>
            unread notification<?= $unreadNotificationCount === 1 ? '' : 's' ?>.
            <a href="customer_notifications.php">View updates</a>
        </p>
    <?php endif; ?>

    <?php if ($message !== ""): ?>
        <div class="message <?= e($messageType) ?>" role="status">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="feedback.php">

        <label for="order_id">Select Your Order (optional)</label>

        <select id="order_id" name="order_id">
            <option value="">General Feedback (No specific order)</option>

            <?php foreach ($orders as $order): ?>
                <option
                    value="<?= (int)$order['id'] ?>"
                    <?= (string)$selectedOrder === (string)$order['id']
                        ? 'selected' : '' ?>
                >
                    Order #<?= (int)$order['id'] ?>
                    - ₱<?= number_format((float)$order['total_amount'], 2) ?>
                    - <?= e(ucfirst($order['order_status'])) ?>
                    - <?= e($order['order_date']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <p class="note">
            Your orders are displayed automatically. Select the order
            you want to give feedback about.
        </p>

        <?php if (empty($orders)): ?>
            <div class="empty-orders">
                You don't have any orders linked to this account yet.
                You can still submit general feedback without selecting
                an order.
            </div>
        <?php endif; ?>

        <label for="food_rating">Food Quality Rating</label>

        <select id="food_rating" name="food_rating" required>
            <option value="">Choose a rating</option>
            <option value="5" <?= (string)$foodRating === '5' ? 'selected' : '' ?>>5 - Excellent</option>
            <option value="4" <?= (string)$foodRating === '4' ? 'selected' : '' ?>>4 - Very Good</option>
            <option value="3" <?= (string)$foodRating === '3' ? 'selected' : '' ?>>3 - Good</option>
            <option value="2" <?= (string)$foodRating === '2' ? 'selected' : '' ?>>2 - Fair</option>
            <option value="1" <?= (string)$foodRating === '1' ? 'selected' : '' ?>>1 - Poor</option>
        </select>

        <label for="service_rating">Customer Service Rating</label>

        <select id="service_rating" name="service_rating" required>
            <option value="">Choose a rating</option>
            <option value="5" <?= (string)$serviceRating === '5' ? 'selected' : '' ?>>5 - Excellent</option>
            <option value="4" <?= (string)$serviceRating === '4' ? 'selected' : '' ?>>4 - Very Good</option>
            <option value="3" <?= (string)$serviceRating === '3' ? 'selected' : '' ?>>3 - Good</option>
            <option value="2" <?= (string)$serviceRating === '2' ? 'selected' : '' ?>>2 - Fair</option>
            <option value="1" <?= (string)$serviceRating === '1' ? 'selected' : '' ?>>1 - Poor</option>
        </select>

        <label for="comments">Comments or Suggestions</label>

        <textarea
            id="comments"
            name="comments"
            maxlength="5000"
            placeholder="Tell us about the taste, rice texture, service, or your overall experience..."
        ><?= e($comments) ?></textarea>

        <p class="note">
            Please select a rating from 1 to 5 for both questions.
        </p>

        <button type="submit">Submit Feedback</button>

    </form>

    <a class="back-link" href="customer_dashboard.php">
        &larr; Back to Customer Dashboard
    </a>

</main>

</body>
</html>