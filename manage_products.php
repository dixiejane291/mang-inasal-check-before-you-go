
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

// Original database connection preserved.
$conn = new mysqli("localhost", "root", "", "mang_inasal_db");

if ($conn->connect_error) {
    error_log("Manage products database connection failed: " . $conn->connect_error);
    die("Unable to connect to the database. Please try again later.");
}

$conn->set_charset("utf8mb4");
date_default_timezone_set('Asia/Manila');

// Secure output helper.
function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// CSRF protection.
if (empty($_SESSION['products_csrf_token'])) {
    $_SESSION['products_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['products_csrf_token'];

$message = '';
$messageType = '';

// Handle product actions.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        $message = "Invalid request. Please refresh the page and try again.";
        $messageType = "error";

    } else {

        $action = $_POST['action'] ?? '';

        // ADD PRODUCT
        if ($action === 'add') {

            $productName = trim($_POST['product_name'] ?? '');
            $price = filter_var($_POST['price'] ?? '', FILTER_VALIDATE_FLOAT);
            $stockQuantity = filter_var(
                $_POST['stock_quantity'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (
                $productName === '' ||
                strlen($productName) > 100 ||
                $price === false ||
                !is_finite((float) $price) ||
                $price < 0 ||
                $stockQuantity === false ||
                $stockQuantity < 0
            ) {
                $message = "Please enter a valid product name, price, and stock quantity.";
                $messageType = "error";

            } else {

                try {
                    $conn->begin_transaction();

                    $availability = $stockQuantity > 0
                        ? 'Available'
                        : 'Unavailable';

                    $stmt = $conn->prepare(
                        "INSERT INTO products
                         (product_name, price, availability)
                         VALUES (?, ?, ?)"
                    );

                    $stmt->bind_param(
                        "sds",
                        $productName,
                        $price,
                        $availability
                    );

                    $stmt->execute();

                    $productId = (int) $conn->insert_id;

                    $stmt->close();

                    $stockStmt = $conn->prepare(
                        "INSERT INTO inventory
                         (product_id, stock_quantity)
                         VALUES (?, ?)"
                    );

                    $stockStmt->bind_param(
                        "ii",
                        $productId,
                        $stockQuantity
                    );

                    $stockStmt->execute();
                    $stockStmt->close();

                    $conn->commit();

                    $_SESSION['products_flash'] = [
                        'message' => 'Product added successfully!',
                        'type' => 'success'
                    ];

                    header("Location: manage_products.php");
                    exit();

                } catch (Throwable $e) {

                    $conn->rollback();

                    error_log("Add product error: " . $e->getMessage());

                    $message = "Unable to add the product and its stock.";
                    $messageType = "error";
                }
            }

        // UPDATE PRODUCT
        } elseif ($action === 'update') {

            $productId = filter_var(
                $_POST['product_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            $productName = trim($_POST['product_name'] ?? '');
            $price = filter_var($_POST['price'] ?? '', FILTER_VALIDATE_FLOAT);
            $stockQuantity = filter_var(
                $_POST['stock_quantity'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (
                $productId === false ||
                $productId < 1 ||
                $productName === '' ||
                strlen($productName) > 100 ||
                $price === false ||
                !is_finite((float) $price) ||
                $price < 0 ||
                $stockQuantity === false ||
                $stockQuantity < 0
            ) {
                $message = "Please enter valid product details and stock quantity.";
                $messageType = "error";

            } else {

                try {
                    $conn->begin_transaction();

                    // Confirm that the product exists.
                    $checkStmt = $conn->prepare(
                        "SELECT id FROM products WHERE id = ? FOR UPDATE"
                    );

                    $checkStmt->bind_param("i", $productId);
                    $checkStmt->execute();

                    $checkResult = $checkStmt->get_result();
                    $productExists = $checkResult->num_rows > 0;

                    $checkStmt->close();

                    if (!$productExists) {
                        throw new RuntimeException("Product does not exist.");
                    }

                    // Automatically synchronize availability with stock.
                    $availability = $stockQuantity > 0
                        ? 'Available'
                        : 'Unavailable';

                    $stmt = $conn->prepare(
                        "UPDATE products
                         SET product_name = ?,
                             price = ?,
                             availability = ?
                         WHERE id = ?"
                    );

                    $stmt->bind_param(
                        "sdsi",
                        $productName,
                        $price,
                        $availability,
                        $productId
                    );

                    $stmt->execute();
                    $stmt->close();

                    // Update existing inventory or create its record.
                    $stockStmt = $conn->prepare(
                        "INSERT INTO inventory
                         (product_id, stock_quantity)
                         VALUES (?, ?)
                         ON DUPLICATE KEY UPDATE
                         stock_quantity = VALUES(stock_quantity)"
                    );

                    $stockStmt->bind_param(
                        "ii",
                        $productId,
                        $stockQuantity
                    );

                    $stockStmt->execute();
                    $stockStmt->close();

                    $conn->commit();

                    $_SESSION['products_flash'] = [
                        'message' => 'Product updated successfully!',
                        'type' => 'success'
                    ];

                    header("Location: manage_products.php");
                    exit();

                } catch (Throwable $e) {

                    $conn->rollback();

                    error_log("Update product error: " . $e->getMessage());

                    $message = "Unable to update the product and its stock.";
                    $messageType = "error";
                }
            }

        } else {
            $message = "Invalid product action.";
            $messageType = "error";
        }
    }
}

// Display one-time messages.
if (isset($_SESSION['products_flash'])) {
    $message = $_SESSION['products_flash']['message'];
    $messageType = $_SESSION['products_flash']['type'];

    unset($_SESSION['products_flash']);
}

// Load products and stock quantities.
$products = $conn->query(
    "SELECT
        p.id,
        p.product_name,
        p.price,
        p.availability,
        COALESCE(i.stock_quantity, 0) AS stock_quantity
     FROM products p
     LEFT JOIN inventory i ON i.product_id = p.id
     ORDER BY p.id DESC"
);

if (!$products) {
    error_log("Unable to load products: " . $conn->error);
    die("Unable to load products. Please try again later.");
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Products | Mang Inasal</title>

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
        }

        .container {
            width: 94%;
            max-width: 1150px;
            margin: 30px auto;
        }

        .panel {
            background: white;
            padding: 24px;
            margin-bottom: 25px;
            border-radius: 10px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.06);
        }

        h2 {
            margin-top: 0;
            color: #1d642d;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 15px;
        }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 7px;
        }

        input, select {
            width: 100%;
            padding: 11px;
            border: 1px solid #cbd5c5;
            border-radius: 6px;
            font-size: 14px;
            background: white;
        }

        button, .back-link {
            border: none;
            border-radius: 6px;
            padding: 11px 15px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-size: 14px;
        }

        .primary {
            background: #f5c542;
            color: #24351f;
            margin-top: 18px;
        }

        .primary:hover {
            background: #e7b72d;
        }

        .back-link {
            background: #27823b;
            color: white;
            margin-bottom: 20px;
        }

        .back-link:hover {
            background: #1d642d;
        }

        .message {
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 20px;
            line-height: 1.5;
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
            min-width: 750px;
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

        td input {
            min-width: 110px;
        }

        .status-available {
            color: #1d642d;
            font-weight: bold;
        }

        .status-unavailable {
            color: #c62828;
            font-weight: bold;
        }

        .stock-zero {
            color: #c62828;
            font-weight: bold;
        }

        @media (max-width: 700px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .panel {
                padding: 16px;
            }

            header h1 {
                font-size: 19px;
            }
        }
    </style>
</head>

<body>

<header>
    <img src="mang-inasal-logo.png" alt="Mang Inasal Logo">

    <div>
        <h1>Manage Products</h1>
        <p>Check Before You Go</p>
    </div>
</header>

<main class="container">

    <a class="back-link" href="admin.php">
        &larr; Back to Admin Dashboard
    </a>

    <?php if ($message !== ''): ?>
        <div class="message <?= e($messageType) ?>">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <!-- ADD NEW PRODUCT -->
    <section class="panel">

        <h2>Add New Product</h2>

        <form method="POST" action="manage_products.php">

            <input type="hidden" name="action" value="add">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($csrfToken) ?>"
            >

            <div class="form-grid">

                <div>
                    <label for="product_name">Product Name</label>

                    <input
                        type="text"
                        id="product_name"
                        name="product_name"
                        maxlength="100"
                        required
                    >
                </div>

                <div>
                    <label for="price">Price (₱)</label>

                    <input
                        type="number"
                        id="price"
                        name="price"
                        min="0"
                        step="0.01"
                        required
                    >
                </div>

                <div>
                    <label for="stock_quantity">Stock Quantity</label>

                    <input
                        type="number"
                        id="stock_quantity"
                        name="stock_quantity"
                        min="0"
                        step="1"
                        value="0"
                        required
                    >
                </div>

            </div>

            <button class="primary" type="submit">
                Add Product
            </button>

        </form>

    </section>

    <!-- PRODUCT LIST -->
    <section class="panel">

        <h2>Product List</h2>

        <p>
            Update product details and stock quantity.
            Availability updates automatically based on stock.
        </p>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Product Name</th>
                        <th>Price (₱)</th>
                        <th>Stock Quantity</th>
                        <th>Availability</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($products->num_rows > 0): ?>

                    <?php while ($product = $products->fetch_assoc()): ?>

                        <?php
                            $productId = (int) $product['id'];
                            $stockQuantity = (int) $product['stock_quantity'];
                            $isAvailable = $stockQuantity > 0;
                            $formId = 'update-product-' . $productId;
                        ?>

                        <tr>

                            <td>
                                <form
                                    id="<?= e($formId) ?>"
                                    method="POST"
                                    action="manage_products.php"
                                ></form>

                                <input
                                    type="hidden"
                                    form="<?= e($formId) ?>"
                                    name="action"
                                    value="update"
                                >

                                <input
                                    type="hidden"
                                    form="<?= e($formId) ?>"
                                    name="csrf_token"
                                    value="<?= e($csrfToken) ?>"
                                >

                                <input
                                    type="hidden"
                                    form="<?= e($formId) ?>"
                                    name="product_id"
                                    value="<?= $productId ?>"
                                >

                                <?= $productId ?>
                            </td>

                            <td>
                                <input
                                    type="text"
                                    form="<?= e($formId) ?>"
                                    name="product_name"
                                    maxlength="100"
                                    value="<?= e($product['product_name']) ?>"
                                    required
                                >
                            </td>

                            <td>
                                <input
                                    type="number"
                                    form="<?= e($formId) ?>"
                                    name="price"
                                    min="0"
                                    step="0.01"
                                    value="<?= e($product['price']) ?>"
                                    required
                                >
                            </td>

                            <td>
                                <input
                                    type="number"
                                    form="<?= e($formId) ?>"
                                    name="stock_quantity"
                                    min="0"
                                    step="1"
                                    value="<?= $stockQuantity ?>"
                                    required
                                >
                            </td>

                            <td>
                                <?php if ($isAvailable): ?>

                                    <span class="status-available">
                                        AVAILABLE
                                    </span>

                                <?php else: ?>

                                    <span class="status-unavailable">
                                        SOLD OUT
                                    </span>

                                <?php endif; ?>
                            </td>

                            <td>
                                <button
                                    class="primary"
                                    type="submit"
                                    form="<?= e($formId) ?>"
                                >
                                    Save Changes
                                </button>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6">
                            No products have been added yet.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

</body>
</html>
