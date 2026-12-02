<?php
session_start();
require_once "db.php";

// Check if the user is an admin
if (!isset($_SESSION['user_id']) || 
    !isset($_SESSION['role']) || 
    strtolower($_SESSION['role']) !== 'admin') {
    header("Location: login.php");
    exit;
}

// Get all customer feedback
$sql = "SELECT feedback.id, feedback.food_rating,
               feedback.service_rating, feedback.comments,
               feedback.created_at, users.full_name
        FROM feedback
        LEFT JOIN users ON feedback.user_id = users.id
        ORDER BY feedback.created_at DESC";

$result = $conn->query($sql);

if (!$result) {
    die("Error loading feedback: " . $conn->error);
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
            <?php if ($result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <tr>
                        <td><?= (int)$row['id'] ?></td>
                        <td>
                            <?= htmlspecialchars(
                                $row['full_name'] ?? 'Unknown customer'
                            ) ?>
                        </td>
                        <td><?= (int)$row['food_rating'] ?>/5</td>
                        <td><?= (int)$row['service_rating'] ?>/5</td>
                        <td>
                            <?= htmlspecialchars(
                                $row['comments'] ?? 'No comment'
                            ) ?>
                        </td>
                        <td>
                            <?= htmlspecialchars($row['created_at']) ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" class="empty">
                        No customer feedback submitted yet.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>
</body>
</html>
