<?php
session_start();

require_once "config/database.php";

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($email === "" || $password === "") {

        $message = "Please enter email and password.";
        $messageType = "error";

    } else {

        $query = "
            SELECT id, name, email, password, role
            FROM users
            WHERE email = ?
            LIMIT 1
        ";

        $statement = $conn->prepare($query);

        if (!$statement) {
            die("Database error: " . $conn->error);
        }

        $statement->bind_param("s", $email);
        $statement->execute();

        $result = $statement->get_result();

        if ($result->num_rows === 1) {

            $user = $result->fetch_assoc();

            if (password_verify($password, $user["password"])) {

                session_regenerate_id(true);

                $_SESSION["user_id"] = (int) $user["id"];
                $_SESSION["user_name"] = $user["name"];
                $_SESSION["user_email"] = $user["email"];
                $_SESSION["role"] = strtolower(
                    trim($user["role"] ?? "user")
                );

                if ($_SESSION["role"] === "admin") {

                    header("Location: admin-dashboard.php");
                    exit;

                } else {

                    header("Location: dashboard.php");
                    exit;
                }

            } else {

                $message = "Incorrect password.";
                $messageType = "error";
            }

        } else {

            $message = "No account found with this email.";
            $messageType = "error";
        }

        $statement->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Parkly</title>

    <style>
        :root {
            --primary: #b8f34a;
            --dark: #101916;
            --dark-card: #17231e;
            --muted: #91a098;
            --white: #ffffff;
            --danger: #ff8c8c;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 30px 15px;
            background:
                radial-gradient(
                    circle at top right,
                    rgba(184, 243, 74, 0.16),
                    transparent 30%
                ),
                var(--dark);
            color: white;
            font-family: Arial, Helvetica, sans-serif;
        }

        .login-wrapper {
            width: min(950px, 100%);
            display: grid;
            grid-template-columns: 1fr 1fr;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 24px;
            background: rgba(255, 255, 255, 0.06);
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.35);
        }

        .login-intro {
            padding: 50px 42px;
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

        .login-intro h1 {
            margin-top: 105px;
            font-size: 42px;
            line-height: 1.1;
        }

        .login-intro h1 span {
            color: var(--primary);
        }

        .login-intro p {
            margin-top: 20px;
            color: #b4c0b8;
            line-height: 1.7;
            font-size: 14px;
        }

        .login-points {
            display: grid;
            gap: 16px;
            margin-top: 40px;
        }

        .login-point {
            display: flex;
            align-items: center;
            gap: 12px;
            color: #dce6df;
            font-size: 13px;
        }

        .point-icon {
            width: 28px;
            height: 28px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: rgba(184, 243, 74, 0.17);
            color: var(--primary);
        }

        .login-form-area {
            padding: 55px 48px;
            background: var(--dark-card);
        }

        .login-form-area h2 {
            font-size: 30px;
            margin-bottom: 9px;
        }

        .subtitle {
            color: var(--muted);
            font-size: 13px;
            margin-bottom: 30px;
        }

        .message {
            padding: 13px 15px;
            margin-bottom: 20px;
            border-radius: 8px;
            color: var(--danger);
            background: rgba(255, 140, 140, 0.1);
            border: 1px solid rgba(255, 140, 140, 0.3);
            font-size: 13px;
        }

        .form-group {
            margin-bottom: 20px;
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
            padding: 15px;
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

        .login-button {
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

        .login-button:hover {
            background: #d0ff78;
            transform: translateY(-2px);
        }

        .register-text {
            margin-top: 24px;
            color: var(--muted);
            text-align: center;
            font-size: 13px;
        }

        .register-text a {
            color: var(--primary);
            font-weight: bold;
        }

        @media (max-width: 750px) {
            .login-wrapper {
                grid-template-columns: 1fr;
            }

            .login-intro {
                padding: 32px 25px;
            }

            .login-intro h1 {
                margin-top: 45px;
                font-size: 35px;
            }

            .login-form-area {
                padding: 35px 25px;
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

    <div class="login-wrapper">

        <section class="login-intro">
            <a href="index.php" class="brand">
                <span class="brand-mark">P</span>
                <span>Park<span>ly</span></span>
            </a>

            <h1>
                Welcome
                <span>back.</span>
            </h1>

            <p>
                Login to manage your parking bookings, vehicles and
                parking sessions from one simple dashboard.
            </p>

            <div class="login-points">
                <div class="login-point">
                    <span class="point-icon">✓</span>
                    View live parking availability
                </div>

                <div class="login-point">
                    <span class="point-icon">✓</span>
                    Manage your reservations
                </div>

                <div class="login-point">
                    <span class="point-icon">✓</span>
                    Access your booking history
                </div>
            </div>
        </section>

        <section class="login-form-area">
            <h2>Login to Parkly</h2>

            <p class="subtitle">
                Enter your details to continue.
            </p>

            <?php if (!empty($message)): ?>
                <div class="message">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php">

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

                <div class="form-group">
                    <label for="password">Password</label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        required
                    >
                </div>

                <button type="submit" class="login-button">
                    Login to account →
                </button>
            </form>

            <p class="register-text">
                Don't have an account?
                <a href="register.php">Create account</a>
            </p>
        </section>

    </div>

<?php include __DIR__."/partials/assistant.php"; ?>
</body>
</html>