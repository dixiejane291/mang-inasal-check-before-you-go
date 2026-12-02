```php
<?php
require_once "db.php";

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $product_id = (int)($_POST["product_id"] ?? 0);
    $availability = $_POST["availability"] ?? "";

    if (
        $product_id > 0 &&
        in_array($availability, ["available", "unavailable"], true)
    ) {
        $stmt = $conn->prepare(
            "UPDATE products SET availability = ? WHERE id = ?"
        );
        $stmt->bind_param("si", $availability, $product_id);

        if ($stmt->execute()) {
            $message = "Product availability updated successfully!";
        } else {
            $message = "Unable to update product availability.";
        }

        $stmt->close();
    }
}

$result = $conn->query(
    "SELECT id, product_name, price, availability
     FROM products
     ORDER BY product_name ASC"
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Availability | Mang Inasal</title>

    <style>
        :root {
            --green: #176b36;
            --dark-green: #104b27;
            --yellow: #ffdf32;
            --cream: #fffbea;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            font-family: Arial, sans-serif;
            background: var(--cream);
            color: #222;
        }

        .container {
            max-width: 900px;
            margin: 20px auto;
            padding: 25px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.08);
        }

        h1 {
            color: var(--green);
            margin-top: 0;
        }

        .notice {
            padding: 12px;
            margin-bottom: 18px;
            background: #fff4b3;
            border-radius: 6px;
        }

        .success {
            padding: 12px;
            margin-bottom: 18px;
            background: #e5f5e9;
            color: var(--dark-green);
            border-radius: 6px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }

        th {
            background: var(--green);
            color: white;
        }

        select {
            padding: 9px;
            border: 1px solid #ccc;
            border-radius: 5px;
        }

        button {
            padding: 10px 14px;
            background: var(--green);
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        button:hover {
            background: var(--dark-green);
        }

        .available {
            color: var(--green);
            font-weight: bold;
        }

        .unavailable {
            color: #b42318;
            font-weight: bold;
        }

        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: var(--green);
            font-weight: bold;
            text-decoration: none;
        }

        @media (max-width: 600px) {
            body {
                padding: 10px;
            }

            .container {
                margin: 10px auto;
                padding: 15px;
            }

            th, td {
                padding: 10px;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <h1>Product Availability</h1>
        <p>Check and update the sample availability of menu items.</p>

        <div class="notice">
            Note: This is a prototype. Availability is based on the
            information saved in your database, not live Mang Inasal branch stock.
        </div>

        <?php if ($message !== ""): ?>
            <p class="success">
                <?= htmlspecialchars($message) ?>
            </p>
        <?php endif; ?>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Price</th>
                        <th>Current Status</th>
                        <th>Update Status</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while ($product = $result->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <?= htmlspecialchars($product["product_name"]) ?>
                                </td>

                                <td>
                                    ₱<?= number_format(
                                        (float)$product["price"],
                                        2
                                    ) ?>
                                </td>

                                <td class="<?= $product["availability"] === "available"
                                    ? "available"
                                    : "unavailable" ?>">
                                    <?= htmlspecialchars(
                                        ucfirst($product["availability"])
                                    ) ?>
                                </td>

                                <td>
                                    <form method="POST">
                                        <input
                                            type="hidden"
                                            name="product_id"
                                            value="<?= (int)$product["id"] ?>"
                                        >

                                        <select name="availability" required>
                                            <option value="available"
                                                <?= $product["availability"] === "available"
                                                    ? "selected"
                                                    : "" ?>>
                                                Available
                                            </option>

                                            <option value="unavailable"
                                                <?= $product["availability"] === "unavailable"
                                                    ? "selected"
                                                    : "" ?>>
                                                Unavailable
                                            </option>
                                        </select>

                                        <button type="submit">Save</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4">
                                No products found. Add products to the database first.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <a class="back-link" href="index.php">
            ← Back to Homepage
        </a>
    </div>
</body>
</html>
```