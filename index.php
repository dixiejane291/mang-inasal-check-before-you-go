<?php
// Show PHP errors so a blank page is easier to diagnose.
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once "db.php";

function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$products = [];
$pageError = '';

$sql = "SELECT p.id, p.product_name, p.description, p.price,
               p.availability,
               COALESCE(i.stock_quantity, 0) AS stock_quantity
        FROM products p
        LEFT JOIN inventory i ON p.id = i.product_id
        ORDER BY p.id ASC";

try {
    $result = $conn->query($sql);

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $products[] = $row;
        }
        $result->free();
    } else {
        $pageError = $conn->error;
    }
} catch (Throwable $error) {
    $pageError = $error->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mang Inasal | Check Before You Go</title>

    <style>
        :root {
            --green: #176b36;
            --dark-green: #104b27;
            --yellow: #ffdf32;
            --cream: #fffbea;
            --white: #ffffff;
            --text: #242424;
            --muted: #666666;
            --red: #c62828;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            color: var(--text);
            background: var(--white);
            line-height: 1.6;
        }

        a {
            text-decoration: none;
        }

        .site-header {
            background: var(--white);
            border-bottom: 3px solid var(--yellow);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .navbar {
            max-width: 1200px;
            min-height: 88px;
            margin: auto;
            padding: 12px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .brand-name {
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--green);
            flex-shrink: 0;
        }

        .brand-logo {
            display: block;
            width: 70px;
            height: 65px;
            object-fit: contain;
        }

        .brand-text {
            display: flex;
            flex-direction: column;
            line-height: 1.2;
        }

        .main-text {
            font-weight: 900;
            font-size: 22px;
            letter-spacing: 0.5px;
        }

        .tagline {
            font-size: 12px;
            font-weight: bold;
            color: #8a6400;
            letter-spacing: 1px;
            margin-top: 5px;
        }

        .nav-links {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 22px;
            flex-wrap: wrap;
        }

        .nav-links a {
            color: var(--text);
            font-size: 14px;
            font-weight: bold;
            padding: 8px 0;
            border-bottom: 2px solid transparent;
        }

        .nav-links a:hover {
            color: var(--green);
            border-bottom-color: var(--yellow);
        }

        .nav-links .nav-button {
            background: var(--green);
            color: var(--white);
            padding: 10px 16px;
            border-radius: 6px;
        }

        .nav-links .nav-button:hover {
            background: var(--dark-green);
            color: var(--white);
        }

        .hero {
            background: linear-gradient(120deg, var(--cream), #fff2a8);
            padding: 80px 24px;
        }

        .hero-content {
            max-width: 1150px;
            margin: auto;
            display: grid;
            grid-template-columns: 1.3fr 0.7fr;
            align-items: center;
            gap: 40px;
        }

        .eyebrow {
            display: inline-block;
            background: var(--yellow);
            color: var(--dark-green);
            font-size: 13px;
            font-weight: bold;
            padding: 7px 14px;
            border-radius: 20px;
            margin-bottom: 20px;
        }

        .hero h1 {
            color: var(--dark-green);
            font-size: clamp(36px, 5vw, 58px);
            line-height: 1.12;
            margin-bottom: 22px;
        }

        .hero h1 span {
            color: var(--green);
        }

        .hero p {
            max-width: 620px;
            font-size: 17px;
            color: #454545;
            margin-bottom: 28px;
        }

        .hero-buttons {
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
        }

        .button {
            display: inline-block;
            padding: 13px 22px;
            border-radius: 7px;
            font-weight: bold;
            text-align: center;
            transition: 0.2s;
        }

        .button-primary {
            background: var(--green);
            color: var(--white);
        }

        .button-primary:hover {
            background: var(--dark-green);
            transform: translateY(-2px);
        }

        .button-secondary {
            background: var(--white);
            color: var(--green);
            border: 2px solid var(--green);
        }

        .button-secondary:hover {
            background: var(--green);
            color: var(--white);
        }

        .hero-card {
            background: var(--white);
            padding: 32px;
            border-radius: 18px;
            box-shadow: 0 12px 35px rgba(0, 0, 0, 0.10);
            border-top: 6px solid var(--yellow);
        }

        .hero-card .big-icon {
            font-size: 55px;
            margin-bottom: 12px;
        }

        .hero-card h2 {
            color: var(--dark-green);
            margin-bottom: 10px;
            font-size: 25px;
        }

        .hero-card p {
            font-size: 15px;
            margin-bottom: 0;
        }

        .section {
            padding: 70px 24px;
        }

        .section-inner {
            max-width: 1150px;
            margin: auto;
        }

        .section-heading {
            text-align: center;
            margin-bottom: 38px;
        }

        .section-heading h2 {
            color: var(--dark-green);
            font-size: clamp(27px, 4vw, 38px);
            margin-bottom: 10px;
        }

        .section-heading p {
            color: var(--muted);
            max-width: 680px;
            margin: auto;
        }

        .benefit-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
        }

        .benefit-card {
            padding: 28px;
            border: 1px solid #e7e7e7;
            border-radius: 12px;
            background: var(--white);
            text-align: center;
        }

        .benefit-card .icon {
            font-size: 40px;
            margin-bottom: 12px;
        }

        .benefit-card h3 {
            color: var(--green);
            margin-bottom: 10px;
        }

        .benefit-card p {
            color: var(--muted);
            font-size: 14px;
        }

        .menu-section {
            background: #f7f9f5;
        }

        .product-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 24px;
        }

        .product-card {
            background: var(--white);
            border: 1px solid #e5e5e5;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 5px 16px rgba(0, 0, 0, 0.04);
        }

        .product-top {
            background: var(--cream);
            padding: 22px;
            text-align: center;
            font-size: 42px;
        }

        .product-info {
            padding: 22px;
        }

        .product-info h3 {
            color: var(--dark-green);
            font-size: 19px;
            margin-bottom: 8px;
        }

        .product-description {
            color: var(--muted);
            font-size: 14px;
            min-height: 44px;
            margin-bottom: 12px;
        }

        .product-price {
            color: var(--green);
            font-weight: 900;
            font-size: 21px;
            margin-bottom: 12px;
        }

        .availability {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .available {
            background: #e2f5e8;
            color: #176b36;
        }

        .unavailable {
            background: #fde7e7;
            color: var(--red);
        }

        .stock-note {
            color: var(--muted);
            font-size: 12px;
            margin-top: 8px;
        }

        .empty-products {
            background: var(--white);
            padding: 30px;
            text-align: center;
            border-radius: 10px;
            color: var(--muted);
        }

        .how-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 25px;
        }

        .step-card {
            text-align: center;
            padding: 25px;
        }

        .step-number {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 58px;
            height: 58px;
            margin: 0 auto 18px;
            background: var(--yellow);
            color: var(--dark-green);
            border-radius: 50%;
            font-size: 24px;
            font-weight: 900;
        }

        .step-card h3 {
            color: var(--green);
            margin-bottom: 8px;
        }

        .step-card p {
            color: var(--muted);
            font-size: 14px;
        }

        .feedback-section {
            background: var(--cream);
            text-align: center;
        }

        .feedback-content {
            max-width: 760px;
            margin: auto;
        }

        .feedback-content h2 {
            color: var(--dark-green);
            font-size: 34px;
            margin-bottom: 12px;
        }

        .feedback-content p {
            color: #555;
            margin-bottom: 24px;
        }

        .site-footer {
            background: var(--dark-green);
            color: var(--white);
            padding: 30px 24px;
        }

        .footer-inner {
            max-width: 1150px;
            margin: auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .footer-inner p {
            font-size: 13px;
        }

        .footer-links {
            display: flex;
            gap: 18px;
            flex-wrap: wrap;
        }

        .footer-links a {
            color: var(--white);
            font-size: 13px;
        }

        .footer-links a:hover {
            color: var(--yellow);
        }

        .database-error {
            max-width: 1000px;
            margin: 25px auto;
            padding: 18px;
            background: #fff0f0;
            color: #8b0000;
            border: 1px solid #e4a0a0;
            border-radius: 8px;
            overflow-wrap: anywhere;
        }

        @media (max-width: 850px) {
            .hero-content {
                grid-template-columns: 1fr;
            }

            .hero-card {
                max-width: 550px;
            }

            .benefit-grid,
            .product-grid,
            .how-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .navbar {
                justify-content: center;
            }

            .nav-links {
                gap: 14px;
            }
        }

        @media (max-width: 560px) {
            .navbar {
                padding: 12px 15px;
            }

            .brand-logo {
                width: 55px;
                height: 55px;
            }

            .main-text {
                font-size: 18px;
            }

            .tagline {
                font-size: 10px;
            }

            .nav-links {
                gap: 10px 16px;
            }

            .nav-links a {
                font-size: 13px;
            }

            .hero {
                padding: 55px 20px;
            }

            .section {
                padding: 50px 18px;
            }

            .benefit-grid,
            .product-grid,
            .how-grid {
                grid-template-columns: 1fr;
            }

            .hero-card {
                padding: 24px;
            }

            .footer-inner {
                justify-content: center;
                text-align: center;
            }
        }
    </style>
</head>

<body>

<header class="site-header">
    <nav class="navbar">
        <a href="index.php" class="brand-name" aria-label="Mang Inasal Home">
            <img
                src="/mang_inasal_system/mang-inasal-logo.png"
                alt="Mang Inasal Logo"
                class="brand-logo"
                onerror="this.style.display='none';"
            >

            <span class="brand-text">
                <span class="main-text">MANG INASAL</span>
                <span class="tagline">CHECK BEFORE YOU GO</span>
            </span>
        </a>

        <div class="nav-links">
            <a href="index.php">Home</a>
            <a href="#menu">Menu</a>
            <a href="#how-it-works">How It Works</a>
            <a href="login.php">Login</a>
            <a href="register.php">Register</a>
            <a href="feedback.php">Feedback</a>
        </div>
    </nav>
</header>

<main>

    <?php if ($pageError !== ''): ?>
        <div class="database-error">
            <strong>Product information could not be loaded.</strong>
            <p><?php echo e($pageError); ?></p>
            <p>Please check your database tables and column names in phpMyAdmin.</p>
        </div>
    <?php endif; ?>

    <section class="hero">
        <div class="hero-content">
            <div>
                <span class="eyebrow">YOUR MEAL, YOUR PLAN</span>

                <h1>
                    Know Before You
                    <span>Travel.</span>
                </h1>

                <p>
                    Planning to visit Mang Inasal? Check product availability
                    before you leave, place your order, and help reduce
                    unnecessary waiting. Make your next meal trip easier.
                </p>

                <div class="hero-buttons">
                    <a href="#menu" class="button button-primary">
                        Check Menu Availability
                    </a>

                    <a href="login.php" class="button button-secondary">
                        Order Now
                    </a>
                </div>
            </div>

            <div class="hero-card">
                <div class="big-icon">🍗</div>
                <h2>Check Before You Go!</h2>
                <p>
                    See the availability information shown by the system
                    before deciding to visit your preferred branch.
                </p>
            </div>
        </div>
    </section>

    <section class="section">
        <div class="section-inner">
            <div class="section-heading">
                <h2>Why Use Our System?</h2>
                <p>
                    Make better meal plans with convenient access to menu
                    information and ordering features.
                </p>
            </div>

            <div class="benefit-grid">
                <article class="benefit-card">
                    <div class="icon">📦</div>
                    <h3>Check Availability</h3>
                    <p>
                        View the availability status and stock information
                        recorded in the system.
                    </p>
                </article>

                <article class="benefit-card">
                    <div class="icon">⏱️</div>
                    <h3>Plan Ahead</h3>
                    <p>
                        Check the menu before travelling to help avoid
                        unnecessary trips for unavailable products.
                    </p>
                </article>

                <article class="benefit-card">
                    <div class="icon">💬</div>
                    <h3>Share Feedback</h3>
                    <p>
                        Submit feedback about food quality, rice texture,
                        and customer service.
                    </p>
                </article>
            </div>
        </div>
    </section>

    <section class="section menu-section" id="menu">
        <div class="section-inner">
            <div class="section-heading">
                <h2>Menu Availability</h2>
                <p>
                    Product details and availability are displayed using
                    information stored in the system database.
                </p>
            </div>

            <?php if (count($products) > 0): ?>
                <div class="product-grid">
                    <?php foreach ($products as $product): ?>
                        <?php
                            $inStock = (
                                strtolower((string)$product['availability']) === 'available'
                                && (int)$product['stock_quantity'] > 0
                            );
                        ?>

                        <article class="product-card">
                            <div class="product-top">🍽️</div>

                            <div class="product-info">
                                <h3>
                                    <?php echo e($product['product_name']); ?>
                                </h3>

                                <p class="product-description">
                                    <?php
                                        echo e(
                                            $product['description']
                                            ?: 'Enjoy your favorite meal.'
                                        );
                                    ?>
                                </p>

                                <div class="product-price">
                                    ₱<?php echo number_format((float)$product['price'], 2); ?>
                                </div>

                                <?php if ($inStock): ?>
                                    <span class="availability available">
                                        ● Available
                                    </span>
                                <?php else: ?>
                                    <span class="availability unavailable">
                                        ● Unavailable
                                    </span>
                                <?php endif; ?>

                                <p class="stock-note">
                                    Stock recorded:
                                    <?php echo (int)$product['stock_quantity']; ?>
                                </p>

                                <?php if ($inStock): ?>
                                    <p style="margin-top: 15px;">
                                        <a
                                            href="login.php"
                                            class="button button-primary"
                                            style="width: 100%;"
                                        >
                                            Order This Item
                                        </a>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-products">
                    <h3>No menu products to display yet.</h3>
                    <p>
                        Add products in the admin product management page
                        and make sure each product has an inventory record.
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="section" id="how-it-works">
        <div class="section-inner">
            <div class="section-heading">
                <h2>How It Works</h2>
                <p>
                    Follow these simple steps to use Check Before You Go.
                </p>
            </div>

            <div class="how-grid">
                <article class="step-card">
                    <div class="step-number">1</div>
                    <h3>Check the Menu</h3>
                    <p>
                        Visit the homepage and review the listed products
                        and their displayed availability.
                    </p>
                </article>

                <article class="step-card">
                    <div class="step-number">2</div>
                    <h3>Log In and Order</h3>
                    <p>
                        Sign in to access the ordering features available
                        to registered customers.
                    </p>
                </article>

                <article class="step-card">
                    <div class="step-number">3</div>
                    <h3>Share Your Experience</h3>
                    <p>
                        Submit feedback to help the business understand
                        customer experiences.
                    </p>
                </article>
            </div>
        </div>
    </section>

    <section class="section feedback-section">
        <div class="feedback-content">
            <h2>Your Feedback Matters!</h2>
            <p>
                Tell us about your experience with food quality, rice
                texture, waiting time, and customer service.
                Your feedback can help identify areas for improvement.
            </p>

            <a href="feedback.php" class="button button-primary">
                Give Feedback
            </a>
        </div>
    </section>

</main>

<footer class="site-footer">
    <div class="footer-inner">
        <p>
            &copy; <?php echo date('Y'); ?>
            Mang Inasal Check Before You Go.
            Student System Project.
        </p>

        <div class="footer-links">
            <a href="index.php">Home</a>
            <a href="#menu">Menu</a>
            <a href="login.php">Login</a>
            <a href="feedback.php">Feedback</a>
        </div>
    </div>
</footer>

</body>
</html>