<?php
session_start();

require_once "config/database.php";
require_once "partials/user.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: index.html");
    exit;
}

$userId = (int) $_SESSION["user_id"];

/* Admin check */
$adminQuery = $conn->prepare("
    SELECT role
    FROM users
    WHERE id = ?
    LIMIT 1
");

$adminQuery->bind_param("i", $userId);
$adminQuery->execute();

$adminResult = $adminQuery->get_result();
$admin = $adminResult->fetch_assoc();

if (!$admin || strtolower(trim($admin["role"])) !== "admin") {
    die("Access denied. Admins only.");
}

$message = "";

/* Update booking */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $bookingId = (int) ($_POST["booking_id"] ?? 0);
    $newStatus = $_POST["status"] ?? "";

    $allowedStatuses = [
        "confirmed",
        "completed",
        "cancelled"
    ];

    if (
        $bookingId > 0 &&
        in_array($newStatus, $allowedStatuses, true)
    ) {

        $conn->begin_transaction();

        try {

            $bookingQuery = $conn->prepare("
                SELECT slot_id
                FROM bookings
                WHERE id = ?
                LIMIT 1
            ");

            if (!$bookingQuery) {
                throw new Exception($conn->error);
            }

            $bookingQuery->bind_param("i", $bookingId);
            $bookingQuery->execute();

            $bookingResult = $bookingQuery->get_result();

            if ($bookingResult->num_rows !== 1) {
                throw new Exception("Booking not found.");
            }

            $booking = $bookingResult->fetch_assoc();
            $slotId = (int) $booking["slot_id"];

            $updateBooking = $conn->prepare("
                UPDATE bookings
                SET status = ?
                WHERE id = ?
            ");

            if (!$updateBooking) {
                throw new Exception($conn->error);
            }

            $updateBooking->bind_param(
                "si",
                $newStatus,
                $bookingId
            );

            if (!$updateBooking->execute()) {
                throw new Exception($updateBooking->error);
            }

            if (
                $newStatus === "cancelled" ||
                $newStatus === "completed"
            ) {
                $slotStatus = "available";
            } else {
                $slotStatus = "reserved";
            }

            $updateSlot = $conn->prepare("
                UPDATE parking_slots
                SET status = ?
                WHERE id = ?
            ");

            if (!$updateSlot) {
                throw new Exception($conn->error);
            }

            $updateSlot->bind_param(
                "si",
                $slotStatus,
                $slotId
            );

            if (!$updateSlot->execute()) {
                throw new Exception($updateSlot->error);
            }

            $conn->commit();

            header("Location: admin-bookings.php");
            exit;

        } catch (Exception $error) {

            $conn->rollback();

            $message = "Update failed: " . $error->getMessage();
        }
    }
}

/* Get all bookings */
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
    INNER JOIN users u
        ON b.user_id = u.id
    INNER JOIN parking_slots p
        ON b.slot_id = p.id
    ORDER BY b.id DESC
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Bookings | Smart Parking</title>

    <link rel="stylesheet" href="css/app.css">

</head>

<body>

<aside class="sidebar page-sidebar">
  <a href="dashboard.php" class="brand"><span class="brand-mark">P</span><span class="brand-name">smart<span>park.</span></span></a>
  <nav class="nav-menu"><div class="nav-section">MAIN</div><a href="dashboard.php" class="nav-item ">⌂ <span>Dashboard</span></a><a href="find-parking.php" class="nav-item ">⌖ <span>Find Parking</span></a><a href="book-slot.php" class="nav-item ">▣ <span>Book a Slot</span></a><div class="nav-section">MY PARKING</div><a href="my-bookings.php" class="nav-item ">◷ <span>My Bookings</span></a><a href="parking-history.php" class="nav-item ">↻ <span>Parking History</span></a><a href="payments.php" class="nav-item">₹ <span>Payments</span></a><a href="my-vehicles.php" class="nav-item ">▱ <span>My Vehicles</span></a><div class="nav-section">ACCOUNT</div><a href="profile.php" class="nav-item ">○ <span>My Profile</span></a><a href="help-support.php" class="nav-item ">? <span>Help &amp; Support</span></a><?php if ($userRole === "admin"): ?><div class="nav-section">ADMINISTRATION</div><a href="admin-dashboard.php" class="nav-item active">▦ <span>Admin Panel</span></a><?php endif; ?><a href="logout.php" class="nav-item logout">↪ <span>Logout</span></a></nav>
</aside>
<header class="page-topbar"><div><div class="eyebrow">SMARTPARK</div><h1>Booking Management</h1><p>Review and update parking reservations.</p></div><div class="profile profile-clear"><div class="avatar avatar-clear"><?php echo strtoupper(substr($userName,0,1)); ?></div><div><div class="profile-name"><?php echo htmlspecialchars($userName); ?></div><div class="profile-role"><?php echo ucfirst($userRole); ?> account</div></div></div></header>

<main class="container page-shell"><div class="page-visual booking-visual"></div>

    <h1>Manage bookings</h1>

    <p class="subtitle">
        View and update all parking bookings.
    </p>

    <?php if ($message !== ""): ?>

        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>

    <section class="table-box">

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
                    <th>Update</th>
                </tr>
            </thead>

            <tbody>

                <?php if (!$bookings || $bookings->num_rows === 0): ?>

                    <tr>
                        <td colspan="8">
                            No bookings found.
                        </td>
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

                            <td class="amount">
                                ₹<?php echo htmlspecialchars($booking["amount"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($booking["status"]); ?>
                            </td>

                            <td>

                                <form
                                    method="POST"
                                    action="admin-bookings.php"
                                    class="status-form"
                                >

                                    <input
                                        type="hidden"
                                        name="booking_id"
                                        value="<?php echo (int) $booking["id"]; ?>"
                                    >

                                    <select name="status">

                                        <option
                                            value="confirmed"
                                            <?php echo $booking["status"] === "confirmed" ? "selected" : ""; ?>
                                        >
                                            Confirmed
                                        </option>

                                        <option
                                            value="completed"
                                            <?php echo $booking["status"] === "completed" ? "selected" : ""; ?>
                                        >
                                            Completed
                                        </option>

                                        <option
                                            value="cancelled"
                                            <?php echo $booking["status"] === "cancelled" ? "selected" : ""; ?>
                                        >
                                            Cancelled
                                        </option>

                                    </select>

                                    <button
                                        type="submit"
                                        class="update-button"
                                        onclick="return confirm('Are you sure you want to update this booking?');"
                                    >
                                        Update
                                    </button>

                                </form>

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