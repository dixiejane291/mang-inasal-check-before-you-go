<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/db.php';

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$customerId = (int)$_SESSION['user_id'];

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
    $notificationStmt->bind_param("i", $customerId);
    $notificationStmt->execute();

    $notificationResult = $notificationStmt->get_result();
    $notificationRow = $notificationResult->fetch_assoc();

    $unreadNotificationCount = (int)($notificationRow['total'] ?? 0);
    $notificationStmt->close();
}

// Get products from the database.
$sql = "SELECT p.id, p.product_name, p.price, p.availability,
               COALESCE(i.stock_quantity, 0) AS stock_quantity
        FROM products p
        LEFT JOIN inventory i ON i.product_id = p.id
        ORDER BY p.product_name ASC";

$result = $conn->query($sql);

if (!$result) {
    die("Unable to load products. Please check your products table.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Availability | Mang Inasal</title>

    <style>
        :root {
            --green: #27823b;
            --dark-green: #1d642d;
            --yellow: #f5c542;
            --cream: #fffdf4;
            --white: #ffffff;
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
            padding: 18px 6%;
            border-bottom: 6px solid var(--yellow);
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .logo {
            width: 75px;
            height: 75px;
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
            background: var(--dark-green);
            color: white;
            border: 2px solid var(--yellow);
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

        .back-button {
            background: var(--yellow);
            color: var(--dark-green);
            padding: 11px 16px;
            border-radius: 7px;
            text-decoration: none;
            font-weight: bold;
            white-space: nowrap;
        }

        .container {
            width: 90%;
            max-width: 1100px;
            margin: 35px auto;
        }

        .intro {
            background: white;
            padding: 25px;
            border-left: 7px solid var(--yellow);
            border-radius: 10px;
            box-shadow: 0 3px 12px #0000000d;
        }

        .intro h2 {
            color: var(--dark-green);
            margin-top: 0;
        }

        .intro p {
            line-height: 1.6;
        }

        .notice {
            background: #fff4c5;
            border: 1px solid #f0d66e;
            border-radius: 8px;
            padding: 13px 16px;
            margin: 20px 0;
            line-height: 1.5;
        }

        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            gap: 20px;
            margin-top: 25px;
        }

        .product-card {
            background: white;
            border: 1px solid #e5eadf;
            border-top: 5px solid var(--green);
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 3px 12px #0000000a;
        }

        .product-card h3 {
            color: var(--dark-green);
            margin: 0 0 12px;
            overflow-wrap: anywhere;
        }

        .price {
            font-size: 21px;
            font-weight: bold;
            margin: 15px 0;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: bold;
        }

        .available {
            background: #dff4df;
            color: #1d642d;
        }

        .unavailable {
            background: #eeeeee;
            color: #555555;
        }

        .empty {
            background: white;
            padding: 25px;
            text-align: center;
            border-radius: 10px;
            grid-column: 1 / -1;
        }

        .button {
            display: inline-block;
            margin-top: 18px;
            background: var(--green);
            color: white;
            text-decoration: none;
            padding: 11px 17px;
            border-radius: 7px;
            font-weight: bold;
        }

        .button:hover {
            background: var(--dark-green);
        }

        footer {
            margin-top: 50px;
            background: var(--dark-green);
            color: white;
            text-align: center;
            padding: 20px;
        }

        @media (max-width: 650px) {
            header {
                padding: 15px;
                flex-wrap: wrap;
            }

            .logo {
                width: 60px;
                height: 60px;
            }

            .brand h1 {
                font-size: 20px;
            }

            .header-actions {
                width: 100%;
                margin-left: 0;
                justify-content: flex-end;
            }

            .container {
                width: 92%;
            }
        }
    </style>
</head>

<body>

<header>
    <img
        class="logo"
        src="mang-inasal-logo.png"
        alt="Mang Inasal Logo"
    >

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

        <a class="back-button" href="customer_dashboard.php">
            Back to Dashboard
        </a>
    </div>
</header>

<main class="container">

    <section class="intro">
        <h2>Check Product Availability</h2>

        <p>
            Planning to visit Mang Inasal?
            Check the availability of our listed products before traveling
            so you can make a better decision before going to the branch.
        </p>

        <?php if ($unreadNotificationCount > 0): ?>
            <p>
                You have <?= $unreadNotificationCount ?>
                unread notification<?= $unreadNotificationCount === 1 ? '' : 's' ?>.
                <a href="customer_notifications.php">View updates</a>
            </p>
        <?php endif; ?>
    </section>

    <div class="notice">
        <strong>Reminder:</strong>
        Availability updates automatically when stock changes or an order is placed.
        The branch inventory should still be updated regularly for accurate results.
    </div>

    <h2>Available Products</h2>

    <section class="product-grid">

        <?php if ($result->num_rows > 0): ?>

            <?php while ($product = $result->fetch_assoc()): ?>

                <?php
                $stockQuantity = (int)$product['stock_quantity'];
                $isAvailable =
                    strtolower(trim($product['availability'])) === 'available'
                    && $stockQuantity > 0;
                ?>

                <article class="product-card">

                    <h3><?= escape($product['product_name']) ?></h3>

                    <div class="price">
                        ₱<?= number_format((float)$product['price'], 2) ?>
                    </div>

                    <span class="status <?= $isAvailable ? 'available' : 'unavailable' ?>">
                        <?= $isAvailable ? 'AVAILABLE' : 'SOLD OUT' ?>
                    </span>
                    <p class="stock-count">Stock: <?= $stockQuantity ?> remaining</p>

                    <?php if ($isAvailable): ?>
                        <br>
                        <a class="button" href="order.php">
                            Order Now
                        </a>
                    <?php endif; ?>

                </article>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="empty">
                <h3>No products have been added yet.</h3>
                <p>
                    Products will appear here after they are added
                    to the database.
                </p>
            </div>

        <?php endif; ?>

    </section>

</main>

<footer>
    <p>&copy; <?= date('Y') ?> Mang Inasal — Check Before You Go</p>
</footer>

</body>
</html>

<?php
$conn->close();
?>