<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/notification_helper.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$customerId = (int)$_SESSION['user_id'];
$customerName = $_SESSION['full_name'] ?? 'Customer';

$message = '';
$products = [];
$unreadNotificationCount = 0;
$queueMode = 'Open';

$allowedPaymentMethods = [
    'GCash',
    'Maya',
    'BPI Online Banking',
    'BDO Online Banking',
    'UnionBank Online Banking'
];

// Get unread notifications.
try {
    $check = $conn->query("SHOW TABLES LIKE 'notifications'");

    if ($check && $check->num_rows > 0) {
        $stmt = $conn->prepare("
            SELECT COUNT(*) AS total
            FROM notifications
            WHERE recipient_type = 'customer'
              AND recipient_id = ?
              AND is_read = 0
        ");

        $stmt->bind_param("i", $customerId);
        $stmt->execute();

        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $unreadNotificationCount = (int)($row['total'] ?? 0);

        $stmt->close();
    }

    if ($check) {
        $check->close();
    }
} catch (Throwable $e) {
    error_log("Notification count error: " . $e->getMessage());
}

// Load products.
try {
    $productQuery = $conn->query("
        SELECT p.id, p.product_name, p.price, p.availability,
               COALESCE(i.stock_quantity, 0) AS stock_quantity
        FROM products p
        LEFT JOIN inventory i ON i.product_id = p.id
        ORDER BY p.product_name ASC
    ");

    while ($row = $productQuery->fetch_assoc()) {
        $products[] = $row;
    }
} catch (Throwable $e) {
    error_log("Product loading error: " . $e->getMessage());
    $message = "Unable to load products. Please check the products table in phpMyAdmin.";
}

// Read the current pickup queue mode.
try {
    $queueResult = $conn->query("
        SELECT queue_mode
        FROM pickup_queue_settings
        WHERE id = 1
        LIMIT 1
    ");

    if ($queueResult && $queueResult->num_rows > 0) {
        $queueRow = $queueResult->fetch_assoc();
        $queueMode = $queueRow['queue_mode'];
    }
} catch (Throwable $e) {
    error_log("Pickup queue check error: " . $e->getMessage());
    $queueMode = 'Unavailable';
}

// Process order submission.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Do not accept orders when the pickup queue is full or closed.
    if ($queueMode === 'Full') {
        $message = "The pickup queue is currently full. Please try again later.";
    } elseif ($queueMode === 'Closed') {
        $message = "The pickup queue is currently closed. Please try again later.";
    } elseif ($queueMode !== 'Open') {
        $message = "Unable to check the pickup queue. Please try again later.";
    }

    if ($message === '') {
        $quantities = $_POST['quantity'] ?? [];
        $paymentMethod = trim($_POST['payment_method'] ?? '');
        $paymentAccount = trim($_POST['payment_account'] ?? '');

        if (!is_array($quantities)) {
            $quantities = [];
            $message = "Invalid product quantities.";
        }

        if ($message === '') {
            if (!in_array($paymentMethod, $allowedPaymentMethods, true)) {
                $message = "Please select a valid payment method.";
            } elseif (!preg_match('/^[0-9+\-\s]{4,30}$/', $paymentAccount)) {
                $message = "Enter a valid demo number or payment reference.";
            }
        }

        if ($message === '') {
            $selectedItems = [];
            $totalAmount = 0;
            $error = '';

            try {
                $stmt = $conn->prepare("
                    SELECT p.product_name, p.price, p.availability,
                           COALESCE(i.stock_quantity, 0) AS stock_quantity
                    FROM products p
                    LEFT JOIN inventory i ON i.product_id = p.id
                    WHERE p.id = ?
                ");

                foreach ($quantities as $productId => $quantity) {
                    $productId = filter_var($productId, FILTER_VALIDATE_INT);
                    $quantity = filter_var($quantity, FILTER_VALIDATE_INT);

                    if (
                        $productId === false ||
                        $productId === null ||
                        $productId < 1 ||
                        $quantity === false ||
                        $quantity === null ||
                        $quantity < 0 ||
                        $quantity > 100
                    ) {
                        $error = "Please enter valid whole-number quantities.";
                        break;
                    }

                    if ($quantity === 0) {
                        continue;
                    }

                    $stmt->bind_param("i", $productId);
                    $stmt->execute();

                    $result = $stmt->get_result();
                    $product = $result->fetch_assoc();

                    if (!$product) {
                        $error = "A selected product could not be found.";
                        break;
                    }

                    if (
                        strtolower(trim((string)$product['availability'])) !== 'available' ||
                        (int)$product['stock_quantity'] < 1
                    ) {
                        $error = escape($product['product_name']) . " is SOLD OUT.";
                        break;
                    }

                    if ((int)$product['stock_quantity'] < $quantity) {
                        $error = "Not enough stock for " . escape($product['product_name']) . ". Available stock: " . (int)$product['stock_quantity'] . ".";
                        break;
                    }

                    $price = (float)$product['price'];
                    $subtotal = round($price * $quantity, 2);
                    $totalAmount += $subtotal;

                    $selectedItems[] = [
                        'id' => $productId,
                        'quantity' => $quantity,
                        'price' => $price,
                        'subtotal' => $subtotal
                    ];
                }

                $stmt->close();

                if ($error !== '') {
                    $message = $error;
                } elseif (empty($selectedItems)) {
                    $message = "Please select at least one product.";
                } else {
                    $conn->begin_transaction();

                    try {
                        // Lock and re-check inventory to prevent overselling when
                        // two customers order the same product at the same time.
                        $stockCheckStmt = $conn->prepare(
                            "SELECT stock_quantity FROM inventory WHERE product_id = ? FOR UPDATE"
                        );
                        $stockUpdateStmt = $conn->prepare(
                            "UPDATE inventory SET stock_quantity = stock_quantity - ? WHERE product_id = ? AND stock_quantity >= ?"
                        );
                        $availabilityUpdateStmt = $conn->prepare(
                            "UPDATE products SET availability = CASE WHEN (SELECT stock_quantity FROM inventory WHERE product_id = ?) > 0 THEN 'available' ELSE 'unavailable' END WHERE id = ?"
                        );

                        foreach ($selectedItems as $item) {
                            $productIdForStock = (int)$item['id'];
                            $requestedQuantity = (int)$item['quantity'];
                            $stockCheckStmt->bind_param("i", $productIdForStock);
                            $stockCheckStmt->execute();
                            $stockResult = $stockCheckStmt->get_result();
                            $stockRow = $stockResult->fetch_assoc();

                            if (!$stockRow || (int)$stockRow['stock_quantity'] < $requestedQuantity) {
                                $availableStock = $stockRow ? (int)$stockRow['stock_quantity'] : 0;
                                throw new RuntimeException(
                                    "Not enough stock for one of your selected products. Available stock: " . $availableStock . ". Please refresh the page."
                                );
                            }

                            $stockUpdateStmt->bind_param(
                                "iii",
                                $requestedQuantity,
                                $productIdForStock,
                                $requestedQuantity
                            );
                            $stockUpdateStmt->execute();
                            if ($stockUpdateStmt->affected_rows !== 1) {
                                throw new RuntimeException("Stock changed while placing your order. Please try again.");
                            }

                            $availabilityUpdateStmt->bind_param("ii", $productIdForStock, $productIdForStock);
                            $availabilityUpdateStmt->execute();
                        }
                        $stockCheckStmt->close();
                        $stockUpdateStmt->close();
                        $availabilityUpdateStmt->close();

                        $paymentStatus = 'Pending';
                        $orderStatus = 'Pending';

                        $orderStmt = $conn->prepare("
                            INSERT INTO orders
                            (
                                user_id,
                                total_amount,
                                payment_method,
                                payment_account,
                                payment_status,
                                order_status
                            )
                            VALUES (?, ?, ?, ?, ?, ?)
                        ");

                        $orderStmt->bind_param(
                            "idssss",
                            $customerId,
                            $totalAmount,
                            $paymentMethod,
                            $paymentAccount,
                            $paymentStatus,
                            $orderStatus
                        );

                        $orderStmt->execute();

                        // Get the newly created order ID.
                        $orderId = (int)$conn->insert_id;
                        $orderStmt->close();

                        // Assign a queue number to this order.
                        // The queue number matches the order ID.
                        $queueStmt = $conn->prepare("
                            UPDATE orders
                            SET queue_number = ?
                            WHERE id = ?
                        ");

                        $queueStmt->bind_param(
                            "ii",
                            $orderId,
                            $orderId
                        );

                        $queueStmt->execute();
                        $queueStmt->close();

                        // Save the order items.
                        $itemStmt = $conn->prepare("
                            INSERT INTO order_items
                            (order_id, product_id, quantity, unit_price, subtotal)
                            VALUES (?, ?, ?, ?, ?)
                        ");

                        foreach ($selectedItems as $item) {
                            $itemStmt->bind_param(
                                "iiidd",
                                $orderId,
                                $item['id'],
                                $item['quantity'],
                                $item['price'],
                                $item['subtotal']
                            );

                            $itemStmt->execute();
                        }

                        $itemStmt->close();

                        // Save the order and queue number together.
                        $conn->commit();

                        // Notify the admin. Notification failure should not
                        // undo a successfully saved order.
                        try {
                            createNotification(
                                $conn,
                                'admin',
                                null,
                                $orderId,
                                "New order #{$orderId} has been placed by {$customerName}."
                            );
                        } catch (Throwable $notificationError) {
                            error_log(
                                "Admin notification error: "
                                . $notificationError->getMessage()
                            );
                        }

                        header(
                            "Location: my_orders.php?success=1&order_id="
                            . $orderId
                        );
                        exit;

                    } catch (Throwable $e) {
                        $conn->rollback();

                        error_log("Order saving error: " . $e->getMessage());

                        $message = $e instanceof RuntimeException
                            ? $e->getMessage()
                            : "Unable to save your order. Please check your database table structure and try again.";
                    }
                }
            } catch (Throwable $e) {
                error_log("Order processing error: " . $e->getMessage());
                $message = "Unable to process your order. Please check the database and try again.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Place an Order | Mang Inasal</title>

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
    padding: 16px 4%;
    border-bottom: 6px solid #f5c542;
}

.header-content {
    max-width: 1100px;
    margin: auto;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
}

.brand-logo {
    width: 62px;
    height: 62px;
    object-fit: contain;
    background: white;
    border-radius: 8px;
    padding: 4px;
}

.brand h1 {
    margin: 0;
    font-size: 26px;
}

.brand p {
    margin: 5px 0 0;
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
    color: white;
    text-decoration: none;
    border: 2px solid #f5c542;
    border-radius: 50%;
    background: #1d642d;
    font-size: 23px;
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
    padding: 11px 14px;
    color: #1d642d;
    background: #f5c542;
    border-radius: 6px;
    text-decoration: none;
    font-weight: bold;
}

.container {
    width: 92%;
    max-width: 950px;
    margin: 30px auto;
}

.panel {
    background: white;
    border-radius: 10px;
    padding: 22px;
    margin-bottom: 20px;
    box-shadow: 0 3px 12px #00000010;
}

h2, h3 {
    color: #1d642d;
}

.product {
    display: grid;
    grid-template-columns: 1fr 130px;
    gap: 15px;
    padding: 15px 0;
    border-bottom: 1px solid #ddd;
}

input, select {
    width: 100%;
    padding: 11px;
    border: 1px solid #bbb;
    border-radius: 6px;
    font-size: 15px;
}

label {
    display: block;
    font-weight: bold;
    margin: 12px 0 6px;
}

.payment {
    background: #fff8d9;
    padding: 18px;
    border-radius: 8px;
    margin-top: 20px;
    border-left: 4px solid #f5c542;
}

.total {
    font-size: 24px;
    color: #1d642d;
    font-weight: bold;
}

button, .link {
    display: inline-block;
    background: #27823b;
    color: white;
    border: 0;
    border-radius: 6px;
    padding: 13px 18px;
    text-decoration: none;
    cursor: pointer;
    font-weight: bold;
}

button:hover, .link:hover {
    background: #1d642d;
}

.error {
    padding: 12px;
    background: #ffe9e3;
    color: #b71c1c;
    border-left: 4px solid #d32f2f;
    border-radius: 6px;
    overflow-wrap: anywhere;
}

.note {
    font-size: 13px;
    line-height: 1.6;
}

.status-available {
    color: #168447;
    font-weight: bold;
}

@media (max-width: 600px) {
    .header-content {
        align-items: flex-start;
        flex-wrap: wrap;
    }

    .brand h1 {
        font-size: 21px;
    }

    .header-actions {
        gap: 8px;
    }

    .dashboard-link {
        padding: 10px;
        font-size: 13px;
    }

    .notification-link {
        width: 40px;
        height: 40px;
    }

    .product {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>
<header>
    <div class="header-content">
        <div class="brand">
            <img class="brand-logo" src="mang-inasal-logo.png" alt="Mang Inasal Logo">
            <div>
            <h1>Mang Inasal</h1>
            <p>Check Before You Go</p>
            </div>
        </div>

        <div class="header-actions">
            <a
                class="notification-link"
                href="notifications.php"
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
    </div>
</header>

<main class="container">
    <section class="panel">
        <h2>Place Your Order</h2>

        <p>Hello, <?= escape($customerName) ?>!</p>
        <p>Choose your available products and quantities below.</p>

        <?php if ($message !== ''): ?>
            <p class="error"><?= $message ?></p>
        <?php endif; ?>

        <?php if ($queueMode === 'Full'): ?>
            <p class="error">
                The pickup queue is currently full. Please try again later.
            </p>
        <?php elseif ($queueMode === 'Closed'): ?>
            <p class="error">
                The pickup queue is currently closed. Please try again later.
            </p>
        <?php elseif ($queueMode === 'Unavailable'): ?>
            <p class="error">
                Pickup queue status is unavailable. Please try again later.
            </p>
        <?php endif; ?>

        <?php
        $availableProducts = array_filter(
            $products,
            function ($product) {
                return strtolower(trim((string)$product['availability'])) === 'available'
                    && (int)$product['stock_quantity'] > 0;
            }
        );
        ?>

        <?php if ($queueMode !== 'Open'): ?>
            <p>Online pickup orders are not being accepted right now.</p>
            <a class="link" href="availability.php">Check Availability</a>

        <?php elseif (empty($products) && $message === ''): ?>
            <p>No products were found in the database.</p>
            <p>Please add products through your admin product-management page.</p>

        <?php elseif (empty($availableProducts)): ?>
            <p>No products are currently marked as available.</p>
            <a class="link" href="availability.php">Check Availability</a>

        <?php else: ?>
            <form method="POST" action="order.php" id="orderForm">
                <?php foreach ($availableProducts as $product): ?>
                    <div class="product">
                        <div>
                            <h3><?= escape($product['product_name']) ?></h3>

                            <p>
                                ₱<?= number_format(
                                    (float)$product['price'],
                                    2
                                ) ?>
                            </p>

                            <p class="status-available">AVAILABLE — <?= (int)$product['stock_quantity'] ?> left</p>
                        </div>

                        <div>
                            <label for="qty<?= (int)$product['id'] ?>">
                                Quantity
                            </label>

                            <input
                                type="number"
                                id="qty<?= (int)$product['id'] ?>"
                                name="quantity[<?= (int)$product['id'] ?>]"
                                class="quantity"
                                min="0"
                                max="<?= (int)$product['stock_quantity'] ?>"
                                step="1"
                                value="0"
                                data-price="<?= escape($product['price']) ?>"
                            >
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="payment">
                    <h3>Payment Details</h3>

                    <label for="payment_method">Choose payment method</label>

                    <select id="payment_method" name="payment_method" required>
                        <option value="">-- Select a method --</option>
                        <option value="GCash">GCash</option>
                        <option value="Maya">Maya</option>
                        <option value="BPI Online Banking">BPI Online Banking</option>
                        <option value="BDO Online Banking">BDO Online Banking</option>
                        <option value="UnionBank Online Banking">UnionBank Online Banking</option>
                    </select>

                    <label for="payment_account">
                        Demo Number / Payment Reference
                    </label>

                    <input
                        type="text"
                        id="payment_account"
                        name="payment_account"
                        maxlength="30"
                        placeholder="Enter a fictional test number or reference"
                        autocomplete="off"
                        required
                    >

                    <p class="note">
                        This is a school-project payment demonstration.
                        Never enter your bank password, PIN, or OTP.
                        This form does not transfer money or verify a payment.
                        Payment remains pending until verified separately.
                    </p>
                </div>

                <div style="margin-top: 22px;">
                    <p>Order Total</p>
                    <div class="total" id="orderTotal">₱0.00</div>
                    <br>
                    <button type="submit">Place Order</button>
                </div>
            </form>
        <?php endif; ?>
    </section>

    <a class="link" href="customer_dashboard.php">
        Back to Dashboard
    </a>
</main>

<script>
const inputs = document.querySelectorAll(".quantity");
const totalDisplay = document.getElementById("orderTotal");
const form = document.getElementById("orderForm");

function calculateTotal() {
    let total = 0;

    inputs.forEach(function(input) {
        const price = Number(input.dataset.price) || 0;
        const quantity = Number(input.value) || 0;

        total += price * quantity;
    });

    if (totalDisplay) {
        totalDisplay.textContent = total.toLocaleString("en-PH", {
            style: "currency",
            currency: "PHP"
        });
    }
}

inputs.forEach(function(input) {
    input.addEventListener("input", calculateTotal);
});

if (form) {
    form.addEventListener("submit", function(event) {
        let valid = true;
        let hasProduct = false;

        inputs.forEach(function(input) {
            const quantity = Number(input.value);

            if (
                input.value === "" ||
                !Number.isInteger(quantity) ||
                quantity < 0 ||
                quantity > 100
            ) {
                valid = false;
            }

            if (quantity > 0) {
                hasProduct = true;
            }
        });

        if (!valid || !hasProduct) {
            event.preventDefault();

            alert(
                !valid
                    ? "Enter whole-number quantities from 0 to 100."
                    : "Please select at least one product."
            );
        }
    });
}
</script>

</body>
</html>