<?php
session_start();

require_once "config/database.php";
require_once "partials/user.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: index.html");
    exit;
}

$userId = (int) $_SESSION["user_id"];

$userQuery = $conn->prepare("
    SELECT name, email, role
    FROM users
    WHERE id = ?
    LIMIT 1
");

$userQuery->bind_param("i", $userId);
$userQuery->execute();

$userResult = $userQuery->get_result();

if ($userResult->num_rows !== 1) {
    header("Location: logout.php");
    exit;
}

$admin = $userResult->fetch_assoc();

if ($admin["role"] !== "admin") {
    die("Access denied. Admins only.");
}

$totalSlots = $conn->query("
    SELECT COUNT(*) AS total
    FROM parking_slots
")->fetch_assoc()["total"];

$availableSlots = $conn->query("
    SELECT COUNT(*) AS total
    FROM parking_slots
    WHERE status = 'available'
")->fetch_assoc()["total"];

$reservedSlots = $conn->query("
    SELECT COUNT(*) AS total
    FROM parking_slots
    WHERE status = 'reserved'
")->fetch_assoc()["total"];

$totalBookings = $conn->query("
    SELECT COUNT(*) AS total
    FROM bookings
")->fetch_assoc()["total"];

$bookings = $conn->query("
    SELECT
        b.id,
        b.booking_date,
        b.start_time,
        b.end_time,
        b.amount,
        b.status,
        u.name,
        u.email,
        p.slot_number
    FROM bookings b
    INNER JOIN users u ON b.user_id = u.id
    INNER JOIN parking_slots p ON b.slot_id = p.id
    ORDER BY b.id DESC
    LIMIT 10
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | Smart Parking</title>

    <link rel="stylesheet" href="css/app.css">

</head>

<body>

<aside class="sidebar page-sidebar">
  <a href="dashboard.php" class="brand"><span class="brand-mark">P</span><span class="brand-name">smart<span>park.</span></span></a>
  <nav class="nav-menu"><div class="nav-section">MAIN</div><a href="dashboard.php" class="nav-item ">⌂ <span>Dashboard</span></a><a href="find-parking.php" class="nav-item ">⌖ <span>Find Parking</span></a><a href="book-slot.php" class="nav-item ">▣ <span>Book a Slot</span></a><div class="nav-section">MY PARKING</div><a href="my-bookings.php" class="nav-item ">◷ <span>My Bookings</span></a><a href="parking-history.php" class="nav-item ">↻ <span>Parking History</span></a><a href="payments.php" class="nav-item">₹ <span>Payments</span></a><a href="my-vehicles.php" class="nav-item ">▱ <span>My Vehicles</span></a><div class="nav-section">ACCOUNT</div><a href="profile.php" class="nav-item ">○ <span>My Profile</span></a><a href="help-support.php" class="nav-item ">? <span>Help &amp; Support</span></a><?php if ($userRole === "admin"): ?><div class="nav-section">ADMINISTRATION</div><a href="admin-dashboard.php" class="nav-item active">▦ <span>Admin Panel</span></a><?php endif; ?><a href="logout.php" class="nav-item logout">↪ <span>Logout</span></a></nav>
</aside>
<header class="page-topbar"><div><div class="eyebrow">SMARTPARK</div><h1>Admin Panel</h1><p>Monitor parking activity and manage the SmartPark system.</p></div><div class="profile profile-clear"><div class="avatar avatar-clear"><?php echo strtoupper(substr($userName,0,1)); ?></div><div><div class="profile-name"><?php echo htmlspecialchars($userName); ?></div><div class="profile-role"><?php echo ucfirst($userRole); ?> account</div></div></div></header>

<main class="container page-shell"><div class="page-visual parking-visual"></div>

    <div class="heading">
        <h1>Admin Dashboard</h1>
        <p>
            Welcome, <?php echo htmlspecialchars($admin["name"]); ?>.
            Manage your parking system here.
        </p>
    </div>

    <section class="stats">

        <div class="stat-card">
            <h3>Total slots</h3>
            <strong><?php echo $totalSlots; ?></strong>
        </div>

        <div class="stat-card">
            <h3>Available slots</h3>
            <strong><?php echo $availableSlots; ?></strong>
        </div>

        <div class="stat-card">
            <h3>Reserved slots</h3>
            <strong><?php echo $reservedSlots; ?></strong>
        </div>

        <div class="stat-card">
            <h3>Total bookings</h3>
            <strong><?php echo $totalBookings; ?></strong>
        </div>

    </section>

    <section class="panel">

        <h2>Recent bookings</h2>
        <a href="manage-locations.php" class="manage-button">Manage Parking Locations</a>
        <a href="manage-slots.php" class="manage-button">Manage Parking Slots</a>

        <table>
            <thead>
                <tr>
                    <th>User</th>
                    <th>Email</th>
                    <th>Slot</th>
                    <th>Date</th>
                    <th>Time</th>
                    <th>Amount</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody>

                <?php if ($bookings->num_rows === 0): ?>

                    <tr>
                        <td colspan="7">No bookings found.</td>
                    </tr>

                <?php else: ?>

                    <?php while ($booking = $bookings->fetch_assoc()): ?>

                        <tr>
                            <td>
                                <?php echo htmlspecialchars($booking["name"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($booking["email"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($booking["slot_number"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($booking["booking_date"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($booking["start_time"]); ?>
                                -
                                <?php echo htmlspecialchars($booking["end_time"]); ?>
                            </td>

                            <td>
                                ₹<?php echo htmlspecialchars($booking["amount"]); ?>
                            </td>

                            <td>
                                <span class="status">
                                    <?php echo htmlspecialchars($booking["status"]); ?>
                                </span>
                            </td>
                        </tr>

                    <?php endwhile; ?>

                <?php endif; ?>

            </tbody>
        </table>

    </section>

</main>

<?php include __DIR__."/partials/assistant.php"; ?>
</body>
</html>