<?php
require_once __DIR__ . "/db.php";

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if ($full_name === "" || $email === "" || $password === "" || $confirm_password === "") {
        $message = "Please complete all required fields.";
        $messageType = "error";
    } elseif (strlen($full_name) > 150) {
        $message = "Full name must not exceed 150 characters.";
        $messageType = "error";
    } elseif (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $messageType = "error";
    } elseif (strlen($password) < 8) {
        $message = "Password must be at least 8 characters.";
        $messageType = "error";
    } elseif ($password !== $confirm_password) {
        $message = "Passwords do not match.";
        $messageType = "error";
    } else {
        $check = $conn->prepare(
            "SELECT id FROM users WHERE email = ? LIMIT 1"
        );

        if (!$check) {
            $message = "A database error occurred. Please try again.";
            $messageType = "error";
        } else {
            $check->bind_param("s", $email);

            if (!$check->execute()) {
                $message = "Unable to check your email. Please try again.";
                $messageType = "error";
                $check->close();
            } else {
                $check->store_result();

                if ($check->num_rows > 0) {
                    $message = "This email is already registered.";
                    $messageType = "error";
                    $check->close();
                } else {
                    $check->close();

                    $hashed_password = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $stmt = $conn->prepare(
                        "INSERT INTO users (full_name, email, password, role)
                         VALUES (?, ?, ?, 'customer')"
                    );

                    if (!$stmt) {
                        $message = "Unable to create your account. Please try again.";
                        $messageType = "error";
                    } else {
                        $stmt->bind_param(
                            "sss",
                            $full_name,
                            $email,
                            $hashed_password
                        );

                        if ($stmt->execute()) {
                            $message = "Account created successfully! You can now log in.";
                            $messageType = "success";
                            $_POST = [];
                        } else {
                            if ($stmt->errno === 1062) {
                                $message = "This email is already registered.";
                            } else {
                                $message = "Unable to create your account. Please try again.";
                            }

                            $messageType = "error";
                        }

                        $stmt->close();
                    }
                }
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
    <title>Create Account | Mang Inasal Check Before You Go</title>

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
            padding: 25px 15px;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            background: var(--cream);
            font-family: Arial, sans-serif;
            color: #222;
        }

        .register-box {
            width: 100%;
            max-width: 450px;
            padding: 30px;
            background: #fff;
            border-top: 7px solid var(--yellow);
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.10);
        }

        .brand {
            text-align: center;
            margin-bottom: 10px;
        }

        .brand img {
            width: 190px;
            max-width: 100%;
            height: auto;
            object-fit: contain;
        }

        .brand-text {
            color: var(--green);
            font-size: 28px;
            font-weight: 900;
            letter-spacing: 1px;
        }

        .brand-line {
            width: 65px;
            height: 4px;
            background: var(--yellow);
            margin: 0 auto 20px;
            border-radius: 5px;
        }

        h1 {
            margin: 0;
            color: var(--green);
            text-align: center;
            font-size: 25px;
        }

        .subtitle {
            text-align: center;
            color: #666;
            margin: 10px 0 24px;
            line-height: 1.5;
        }

        label {
            display: block;
            margin: 15px 0 7px;
            font-weight: bold;
            font-size: 14px;
        }

        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
            font-size: 15px;
            outline: none;
        }

        input:focus {
            border-color: var(--green);
            box-shadow: 0 0 0 2px rgba(23, 107, 54, 0.12);
        }

        .password-wrapper {
            position: relative;
            width: 100%;
        }

        .password-wrapper input {
            padding-right: 48px;
        }

        .toggle-password {
            position: absolute;
            right: 5px;
            top: 50%;
            transform: translateY(-50%);
            width: 38px;
            height: 36px;
            margin: 0;
            padding: 0;
            background: transparent;
            border: none;
            color: var(--green);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .toggle-password:hover {
            background: #f0f7f1;
            border-radius: 5px;
        }

        .toggle-password svg {
            width: 21px;
            height: 21px;
            fill: none;
            stroke: currentColor;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .password-note {
            color: #666;
            font-size: 12px;
            margin: 6px 0 0;
        }

        .submit-btn {
            width: 100%;
            margin-top: 24px;
            padding: 14px;
            border: none;
            border-radius: 6px;
            background: var(--green);
            color: #fff;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }

        .submit-btn:hover {
            background: var(--dark-green);
        }

        .message {
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 15px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .success {
            background: #e3f6e8;
            color: #14532d;
        }

        .error {
            background: #fde8e7;
            color: #9b1c1c;
        }

        .links {
            margin-top: 20px;
            text-align: center;
            line-height: 1.8;
            font-size: 14px;
        }

        a {
            color: var(--green);
            font-weight: bold;
            text-decoration: none;
        }

        a:hover {
            text-decoration: underline;
        }

        @media (max-width: 480px) {
            .register-box {
                padding: 24px 20px;
            }

            .brand img {
                width: 165px;
            }
        }
    </style>
</head>

<body>
    <div class="register-box">
        <div class="brand">
            <img
                src="mang-inasal-logo.png"
                alt="Mang Inasal Logo"
                onerror="this.style.display='none'; document.getElementById('brand-text').style.display='block';"
            >
            <div id="brand-text" class="brand-text" style="display:none;">
                MANG INASAL
            </div>
        </div>

        <div class="brand-line"></div>

        <h1>Create Account</h1>
        <p class="subtitle">
            Welcome to Check Before You Go!<br>
            Register to get started.
        </p>

        <?php if ($message !== ""): ?>
            <div class="message <?= htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>

                <?php if ($messageType === "success"): ?>
                    <br><a href="login.php">Go to Login</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php">
            <label for="full_name">Full Name</label>
            <input
                type="text"
                id="full_name"
                name="full_name"
                maxlength="150"
                value="<?= htmlspecialchars($_POST["full_name"] ?? "", ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="name"
                required
            >

            <label for="email">Email Address</label>
            <input
                type="email"
                id="email"
                name="email"
                maxlength="255"
                value="<?= htmlspecialchars($_POST["email"] ?? "", ENT_QUOTES, 'UTF-8') ?>"
                autocomplete="email"
                required
            >

            <label for="password">Password</label>
            <div class="password-wrapper">
                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <button
                    type="button"
                    class="toggle-password"
                    data-target="password"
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
            <p class="password-note">Use at least 8 characters.</p>

            <label for="confirm_password">Confirm Password</label>
            <div class="password-wrapper">
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <button
                    type="button"
                    class="toggle-password"
                    data-target="confirm_password"
                    aria-label="Show confirm password"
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
                Create Account
            </button>
        </form>

        <div class="links">
            Already have an account?
            <a href="login.php">Log in</a>
            <br>
            <a href="index.php">← Back to Homepage</a>
        </div>
    </div>

    <script>
        document.querySelectorAll(".toggle-password").forEach(function(button) {
            button.addEventListener("click", function() {
                const input = document.getElementById(this.dataset.target);
                const isHidden = input.type === "password";

                input.type = isHidden ? "text" : "password";

                this.setAttribute("aria-pressed", String(isHidden));
                this.setAttribute(
                    "aria-label",
                    isHidden ? "Hide password" : "Show password"
                );
                this.setAttribute(
                    "title",
                    isHidden ? "Hide password" : "Show password"
                );
            });
        });
    </script>
</body>
</html>