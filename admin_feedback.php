
<?php
session_start();

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    strtolower($_SESSION['role']) !== 'admin'
) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    error_log("Admin feedback: Database connection unavailable.");
    http_response_code(500);
    exit("Unable to connect to the database.");
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn->set_charset("utf8mb4");

function escape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

$result = null;
$errorMessage = "";

try {

    // Get all customer feedback.
    $sql = "SELECT feedback.id,
                   feedback.food_rating,
                   feedback.service_rating,
                   feedback.comments,
                   feedback.created_at,
                   users.full_name
            FROM feedback
            LEFT JOIN users ON feedback.user_id = users.id
            ORDER BY feedback.created_at DESC";

    $result = $conn->query($sql);

} catch (Throwable $e) {

    error_log("Admin feedback loading error: " . $e->getMessage());

    $errorMessage = "Unable to load customer feedback. Please try again later.";
}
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
            padding: 20px;
            font-family: Arial, sans-serif;
            background: #f5f7f2;
            color: #222;
        }

        .container {
            max-width: 1100px;
            margin: 20px auto;
        }

        .header {
            background: #087b35;
            color: white;
            padding: 22px;
            border-radius: 10px;
            border-bottom: 5px solid #ffc928;
        }

        .header h1 {
            margin: 0 0 8px;
        }

        .header p {
            margin: 0;
        }

        .navigation {
            margin: 18px 0;
        }

        .navigation a {
            display: inline-block;
            margin: 0 8px 8px 0;
            padding: 10px 14px;
            background: #087b35;
            color: white;
            text-decoration: none;
            border-radius: 5px;
        }

        .navigation a:hover {
            background: #065c28;
        }

        .table-container {
            background: white;
            padding: 18px;
            border-radius: 10px;
            overflow-x: auto;
            box-shadow: 0 2px 8px #00000012;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th, td {
            padding: 12px;
            border-bottom: 1px solid #ddd;
            text-align: left;
            vertical-align: top;
        }

        th {
            background: #ffc928;
            color: #222;
        }

        .empty {
            text-align: center;
            padding: 25px;
        }

        .error-message {
            background: #fff0d2;
            color: #795400;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 15px;
        }

        @media (max-width: 600px) {
            body {
                padding: 12px;
            }

            .header {
                padding: 18px;
            }

            .header h1 {
                font-size: 22px;
            }

            .table-container {
                padding: 12px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="header">
        <h1>Customer Feedback</h1>
        <p>Review customer ratings and comments.</p>
    </div>

    <div class="navigation">
        <a href="admin.php">Admin Dashboard</a>
        <a href="manage_products.php">Manage Products</a>
        <a href="manage_orders.php">Manage Orders</a>
        <a href="logout.php">Logout</a>
    </div>

    <div class="table-container">

        <h2>Feedback Records</h2>

        <?php if ($errorMessage !== ''): ?>

            <div class="error-message">
                <?= escape($errorMessage) ?>
            </div>

        <?php elseif ($result && $result->num_rows > 0): ?>

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Customer</th>
                        <th>Food Rating</th>
                        <th>Service Rating</th>
                        <th>Comments</th>
                        <th>Date Submitted</th>
                    </tr>
                </thead>

                <tbody>

                <?php while ($row = $result->fetch_assoc()): ?>

                    <?php
                    $foodRating = (int)$row['food_rating'];
                    $serviceRating = (int)$row['service_rating'];

                    $foodRating = (
                        $foodRating >= 1 && $foodRating <= 5
                    ) ? $foodRating : 0;

                    $serviceRating = (
                        $serviceRating >= 1 && $serviceRating <= 5
                    ) ? $serviceRating : 0;
                    ?>

                    <tr>

                        <td>
                            <?= (int)$row['id'] ?>
                        </td>

                        <td>
                            <?= escape(
                                $row['full_name'] ?? 'Unknown customer'
                            ) ?>
                        </td>

                        <td>
                            <?= $foodRating > 0
                                ? $foodRating . '/5'
                                : 'N/A' ?>
                        </td>

                        <td>
                            <?= $serviceRating > 0
                                ? $serviceRating . '/5'
                                : 'N/A' ?>
                        </td>

                        <td>
                            <?= escape(
                                $row['comments'] ?? 'No comment'
                            ) ?>
                        </td>

                        <td>
                            <?= escape(
                                $row['created_at'] ?? ''
                            ) ?>
                        </td>

                    </tr>

                <?php endwhile; ?>

                </tbody>

            </table>

        <?php else: ?>

            <p class="empty">
                No customer feedback submitted yet.
            </p>

        <?php endif; ?>

    </div>

</div>

</body>
</html>

<?php
if ($result instanceof mysqli_result) {
    $result->free();
}

$conn->close();
?>
