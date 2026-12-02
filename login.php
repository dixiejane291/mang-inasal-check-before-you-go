
<?php
session_start();
require_once "db.php";

ini_set('display_errors', '1');
error_reporting(E_ALL);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = "Please enter your email and password.";
    } else {
        $stmt = $conn->prepare(
            "SELECT id, full_name, email, password, role
             FROM users
             WHERE email = ?
             LIMIT 1"
        );

        if (!$stmt) {
            $error = "Database error: " . $conn->error;
        } else {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            $stmt->close();

            if ($user && password_verify($password, $user['password'])) {
                session_regenerate_id(true);

                $_SESSION['user_id'] = $user['id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];

                if (strtolower(trim($user['role'])) === 'admin') {
                    header("Location: admin.php");
                    exit;
                }

                header("Location: customer_dashboard.php");
                exit;
            } else {
                $error = "Invalid email or password.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Mang Inasal Check Before You Go</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            background: #fffbea;
            color: #242424;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        header {
            background: white;
            border-bottom: 4px solid #ffdf32;
            padding: 15px 24px;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            max-width: 1100px;
            margin: auto;
            text-decoration: none;
            color: #176b36;
        }

        .brand img {
            width: 65px;
            height: 60px;
            object-fit: contain;
        }

        .brand strong {
            display: block;
            font-size: 21px;
        }

        .brand small {
            display: block;
            color: #8a6400;
            font-weight: bold;
            letter-spacing: 1px;
        }

        main {
            width: 100%;
            max-width: 440px;
            margin: auto;
            padding: 35px 20px;
        }

        .login-card {
            background: white;
            padding: 32px;
            border-radius: 14px;
            box-shadow: 0 8px 28px rgba(0, 0, 0, 0.09);
        }

        h1 {
            color: #104b27;
            text-align: center;
            margin-bottom: 8px;
        }

        .subtitle {
            color: #666;
            text-align: center;
            margin-bottom: 25px;
        }

        label {
            display: block;
            font-weight: bold;
            margin: 15px 0 7px;
        }

        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
            font-size: 15px;
        }

        input:focus {
            outline: 2px solid #176b36;
            border-color: #176b36;
        }

        .password-wrap {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
            border: 1px solid #ccc;
            border-radius: 6px;
            overflow: hidden;
        }

        .password-wrap input {
            width: 100%;
            min-width: 0;
            padding: 12px 48px 12px 12px;
            border: none;
            outline: none;
            box-shadow: none;
            border-radius: 6px;
        }

        .password-wrap input:focus {
            outline: none;
            box-shadow: none;
        }

        .show-password {
            position: absolute;
            right: 4px;
            top: 50%;
            transform: translateY(-50%);
            width: 38px;
            height: 36px;
            padding: 0;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: transparent;
            border: none;
            color: #176b36;
            cursor: pointer;
        }

        .show-password:hover {
            background: #f0f7f1;
            border-radius: 5px;
        }

        .show-password:focus-visible {
            outline: 2px solid #176b36;
            outline-offset: 1px;
            border-radius: 5px;
        }

        .show-password svg {
            width: 21px;
            height: 21px;
            fill: none;
            stroke: currentColor;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .submit-btn {
            width: 100%;
            padding: 13px;
            margin-top: 23px;
            border: none;
            border-radius: 6px;
            background: #176b36;
            color: white;
            font-weight: bold;
            font-size: 16px;
            cursor: pointer;
        }

        .submit-btn:hover {
            background: #104b27;
        }

        .error {
            background: #fde7e7;
            color: #a00000;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 15px;
            overflow-wrap: anywhere;
        }

        .links {
            text-align: center;
            margin-top: 20px;
            line-height: 2;
        }

        a {
            color: #176b36;
        }

        footer {
            text-align: center;
            padding: 18px;
            color: #666;
            font-size: 13px;
        }

        @media (max-width: 480px) {
            .login-card {
                padding: 25px 20px;
            }

            header {
                padding: 12px 16px;
            }
        }
    </style>
</head>

<body>

<header>
    <a class="brand" href="index.php">
        <img
            src="/mang_inasal_system/mang-inasal-logo.png"
            alt="Mang Inasal Logo"
            onerror="this.style.display='none';"
        >

        <span>
            <strong>MANG INASAL</strong>
            <small>CHECK BEFORE YOU GO</small>
        </span>
    </a>
</header>

<main>
    <div class="login-card">

        <h1>Welcome Back!</h1>
        <p class="subtitle">Log in to your account</p>

        <?php if ($error !== ''): ?>
            <div class="error">
                <?php echo htmlspecialchars(
                    $error,
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php">

            <label for="email">Email Address</label>

            <input
                type="email"
                id="email"
                name="email"
                value="<?php echo htmlspecialchars(
                    $_POST['email'] ?? '',
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>"
                required
                autocomplete="email"
            >

            <label for="password">Password</label>

            <div class="password-wrap">

                <input
                    type="password"
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                >

                <button
                    type="button"
                    class="show-password"
                    id="togglePassword"
                    aria-label="Show password"
                    aria-pressed="false"
                    title="Show password"
                >
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                </button>

            </div>

            <button type="submit" class="submit-btn">
                Log In
            </button>

        </form>

        <div class="links">
            <p>
                Don't have an account?
                <a href="register.php">Register here</a>
            </p>

            <p>
                <a href="index.php">Back to Homepage</a>
            </p>
        </div>

    </div>
</main>

<footer>
    &copy; <?php echo date('Y'); ?>
    Mang Inasal Check Before You Go
</footer>

<script>
const passwordInput = document.getElementById('password');
const toggleButton = document.getElementById('togglePassword');

toggleButton.addEventListener('click', function () {
    const isHidden = passwordInput.type === 'password';

    passwordInput.type = isHidden ? 'text' : 'password';

    this.setAttribute(
        'aria-label',
        isHidden ? 'Hide password' : 'Show password'
    );

    this.setAttribute('aria-pressed', String(isHidden));

    this.setAttribute(
        'title',
        isHidden ? 'Hide password' : 'Show password'
    );
});
</script>

</body>
</html>
