<?php

require_once "config/database.php";

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST["name"]);
    $email = trim($_POST["email"]);
    $phone = trim($_POST["phone"]);
    $password = $_POST["password"];
    $confirmPassword = $_POST["confirm_password"];

    if (
        empty($name) ||
        empty($email) ||
        empty($phone) ||
        empty($password) ||
        empty($confirmPassword)
    ) {
        $message = "Please fill all fields.";
        $messageType = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $messageType = "error";
    } elseif ($password !== $confirmPassword) {
        $message = "Passwords do not match.";
        $messageType = "error";
    } elseif (strlen($password) < 6) {
        $message = "Password must be at least 6 characters.";
        $messageType = "error";
    } else {

       $checkQuery = "SELECT id FROM users WHERE email = ?";
        $checkStatement = $conn->prepare($checkQuery);
        $checkStatement->bind_param("s", $email);
        $checkStatement->execute();
        $checkResult = $checkStatement->get_result();

        if ($checkResult->num_rows > 0) {
            $message = "This email is already registered.";
            $messageType = "error";
        } else {

            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $insertQuery = "
                INSERT INTO users
                (name, email, phone, password, role)
                VALUES (?, ?, ?, ?, 'user')
            ";

            $insertStatement = $conn->prepare($insertQuery);
            $insertStatement->bind_param(
                "ssss",
                $name,
                $email,
                $phone,
                $hashedPassword
            );

            if ($insertStatement->execute()) {
                $message = "Account created successfully!";
                $messageType = "success";

                $_POST = [];
            } else {
                $message = "Something went wrong. Please try again.";
                $messageType = "error";
            }

            $insertStatement->close();
        }

        $checkStatement->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Account | Parkly</title>

    <style>
        :root {
            --primary: #b8f34a;
            --dark: #101916;
            --dark-card: #17231e;
            --muted: #91a098;
            --white: #ffffff;
            --danger: #ff8c8c;
            --success: #b8f34a;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 35px 15px;
            background:
                radial-gradient(
                    circle at top right,
                    rgba(184, 243, 74, 0.16),
                    transparent 30%
                ),
                var(--dark);
            color: var(--white);
            font-family: Arial, Helvetica, sans-serif;
        }

        .register-wrapper {
            width: min(1000px, 100%);
            display: grid;
            grid-template-columns: 0.9fr 1.1fr;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 24px;
            background: rgba(255, 255, 255, 0.06);
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.35);
        }

        .intro-panel {
            padding: 48px 40px;
            background:
                linear-gradient(
                    145deg,
                    rgba(184, 243, 74, 0.17),
                    rgba(23, 35, 30, 0.8)
                );
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            color: white;
            text-decoration: none;
            font-size: 23px;
            font-weight: bold;
        }

        .brand-mark {
            width: 37px;
            height: 37px;
            display: grid;
            place-items: center;
            border-radius: 11px;
            background: var(--primary);
            color: var(--dark);
            font-weight: bold;
        }

        .brand span span {
            color: var(--primary);
        }

        .intro-panel h1 {
            margin-top: 90px;
            font-size: 42px;
            line-height: 1.1;
        }

        .intro-panel h1 span {
            color: var(--primary);
        }

        .intro-panel p {
            margin-top: 20px;
            color: #b4c0b8;
            line-height: 1.7;
            font-size: 14px;
        }

        .benefits {
            display: grid;
            gap: 16px;
            margin-top: 40px;
        }

        .benefit {
            display: flex;
            align-items: center;
            gap: 12px;
            color: #dce6df;
            font-size: 13px;
        }

        .benefit-icon {
            width: 28px;
            height: 28px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: rgba(184, 243, 74, 0.17);
            color: var(--primary);
        }

        .form-panel {
            padding: 48px;
            background: var(--dark-card);
        }

        .form-panel h2 {
            font-size: 28px;
            margin-bottom: 8px;
        }

        .form-subtitle {
            color: var(--muted);
            font-size: 13px;
            margin-bottom: 28px;
        }

        .message {
            padding: 13px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .message.error {
            color: var(--danger);
            background: rgba(255, 140, 140, 0.1);
            border: 1px solid rgba(255, 140, 140, 0.3);
        }

        .message.success {
            color: var(--success);
            background: rgba(184, 243, 74, 0.1);
            border: 1px solid rgba(184, 243, 74, 0.3);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #d5dfd8;
            font-size: 12px;
            font-weight: bold;
        }

        input {
            width: 100%;
            padding: 14px;
            outline: none;
            border: 1px solid rgba(255, 255, 255, 0.13);
            border-radius: 8px;
            background: #101916;
            color: white;
            font-size: 14px;
        }

        input:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(184, 243, 74, 0.08);
        }

        input::placeholder {
            color: #64736a;
        }

        .submit-button {
            width: 100%;
            padding: 15px;
            border: none;
            border-radius: 8px;
            background: var(--primary);
            color: var(--dark);
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
            transition: 0.25s;
        }

        .submit-button:hover {
            background: #d0ff78;
            transform: translateY(-2px);
        }

        .login-text {
            margin-top: 22px;
            color: var(--muted);
            text-align: center;
            font-size: 13px;
        }

        .login-text a {
            color: var(--primary);
            font-weight: bold;
            text-decoration: none;
        }

        @media (max-width: 750px) {
            .register-wrapper {
                grid-template-columns: 1fr;
            }

            .intro-panel {
                padding: 32px 25px;
            }

            .intro-panel h1 {
                margin-top: 45px;
                font-size: 34px;
            }

            .benefits {
                margin-top: 25px;
            }

            .form-panel {
                padding: 32px 25px;
            }
        }

        @media (max-width: 480px) {
            .form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }
        }
    </style>
</head>

<body>

<div class="animated-background">
    <span class="glow glow-one"></span>
    <span class="glow glow-two"></span>
    <span class="glow glow-three"></span>

    <div class="moving-grid"></div>
</div>

    <div class="register-wrapper">

        <section class="intro-panel">
            <a href="index.php" class="brand">
                <span class="brand-mark">P</span>
                <span>Park<span>ly</span></span>
            </a>

            <h1>
                Start parking
                <span>smarter.</span>
            </h1>

            <p>
                Create your Parkly account and manage your parking
                experience from one simple platform.
            </p>

            <div class="benefits">
                <div class="benefit">
                    <span class="benefit-icon">✓</span>
                    Find available parking slots
                </div>

                <div class="benefit">
                    <span class="benefit-icon">✓</span>
                    Reserve your preferred slot
                </div>

                <div class="benefit">
                    <span class="benefit-icon">✓</span>
                    Manage your vehicles easily
                </div>
            </div>
        </section>

        <section class="form-panel">
            <h2>Create your account</h2>

            <p class="form-subtitle">
                Fill in your details to get started with Parkly.
            </p>

            <?php if (!empty($message)): ?>
                <div class="message <?php echo $messageType; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="register.php">

                <div class="form-row">
                    <div class="form-group">
                        <label for="name">Full name</label>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            placeholder="Enter your name"
                            value="<?php echo htmlspecialchars($_POST["name"] ?? ""); ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone number</label>
                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            placeholder="Enter phone number"
                            value="<?php echo htmlspecialchars($_POST["phone"] ?? ""); ?>"
                            required
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="email">Email address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="you@example.com"
                        value="<?php echo htmlspecialchars($_POST["email"] ?? ""); ?>"
                        required
                    >
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="password">Password</label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Minimum 6 characters"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm password</label>
                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            placeholder="Repeat password"
                            required
                        >
                    </div>
                </div>

                <button type="submit" class="submit-button">
                    Create account →
                </button>
            </form>

            <p class="login-text">
                Already have an account?
                <a href="login.php">Login here</a>
            </p>
        </section>

    </div>

<?php include __DIR__."/partials/assistant.php"; ?>
</body>
</html>