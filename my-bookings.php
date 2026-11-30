<?php
session_start();

require_once "config/database.php";
require_once "partials/user.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: index.html");
    exit;
}

$userId = (int) $_SESSION["user_id"];

/* Cancel booking */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $bookingId = (int) ($_POST["booking_id"] ?? 0);

    if ($bookingId > 0) {

        $conn->begin_transaction();

        try {

            $findBooking = $conn->prepare("
                SELECT slot_id
                FROM bookings
                WHERE id = ?
                AND user_id = ?
                AND status IN ('confirmed', 'booked', 'pending')
                LIMIT 1
            ");

            if (!$findBooking) {
                throw new Exception($conn->error);
            }

            $findBooking->bind_param("ii", $bookingId, $userId);
            $findBooking->execute();

            $bookingResult = $findBooking->get_result();

            if ($bookingResult->num_rows !== 1) {
                throw new Exception("Booking not found or already cancelled.");
            }

            $booking = $bookingResult->fetch_assoc();
            $slotId = (int) $booking["slot_id"];

            $cancelBooking = $conn->prepare("
                UPDATE bookings
                SET status = 'cancelled'
                WHERE id = ?
                AND user_id = ?
            ");

            if (!$cancelBooking) {
                throw new Exception($conn->error);
            }

            $cancelBooking->bind_param("ii", $bookingId, $userId);
            $cancelBooking->execute();

            // Availability is time-based. Cancelling a booking must not overwrite an
            // admin's manual slot state (occupied/maintenance/reserved).
            $conn->commit();

            header("Location: my-bookings.php");
            exit;

        } catch (Exception $error) {

            $conn->rollback();

            die("Cancellation failed: " . $error->getMessage());
        }
    }
}

/* Fetch user bookings */
$query = "
    SELECT
        b.id,
        b.booking_date,
        b.start_time,
        b.end_time,
        b.amount,
        b.status,
        p.slot_number,
        p.slot_type,
        l.name AS location_name,
        v.vehicle_number,
        v.vehicle_type
    FROM bookings b
    INNER JOIN parking_slots p
        ON b.slot_id = p.id
    LEFT JOIN locations l ON p.location_id = l.id
    LEFT JOIN vehicles v ON b.vehicle_id = v.id
    WHERE b.user_id = ?
    ORDER BY b.id DESC
";

$statement = $conn->prepare($query);
$statement->bind_param("i", $userId);
$statement->execute();

$result = $statement->get_result();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Bookings | Smart Parking</title>

    <link rel="stylesheet" href="css/app.css">

</head>

<body>

<aside class="sidebar page-sidebar">
  <a href="dashboard.php" class="brand"><span class="brand-mark">P</span><span class="brand-name">smart<span>park.</span></span></a>
  <nav class="nav-menu"><div class="nav-section">MAIN</div><a href="dashboard.php" class="nav-item ">⌂ <span>Dashboard</span></a><a href="find-parking.php" class="nav-item ">⌖ <span>Find Parking</span></a><a href="book-slot.php" class="nav-item ">▣ <span>Book a Slot</span></a><div class="nav-section">MY PARKING</div><a href="my-bookings.php" class="nav-item active">◷ <span>My Bookings</span></a><a href="parking-history.php" class="nav-item ">↻ <span>Parking History</span></a><a href="payments.php" class="nav-item">₹ <span>Payments</span></a><a href="my-vehicles.php" class="nav-item ">▱ <span>My Vehicles</span></a><div class="nav-section">ACCOUNT</div><a href="profile.php" class="nav-item ">○ <span>My Profile</span></a><a href="help-support.php" class="nav-item ">? <span>Help &amp; Support</span></a><?php if ($userRole === "admin"): ?><div class="nav-section">ADMINISTRATION</div><a href="admin-dashboard.php" class="nav-item ">▦ <span>Admin Panel</span></a><?php endif; ?><a href="logout.php" class="nav-item logout">↪ <span>Logout</span></a></nav>
</aside>
<header class="page-topbar"><div><div class="eyebrow">SMARTPARK</div><h1>My Bookings</h1><p>View and manage your parking bookings.</p></div><div class="profile profile-clear"><div class="avatar avatar-clear"><?php echo strtoupper(substr($userName,0,1)); ?></div><div><div class="profile-name"><?php echo htmlspecialchars($userName); ?></div><div class="profile-role"><?php echo ucfirst($userRole); ?> account</div></div></div></header>

<main class="container page-shell"><div class="page-visual booking-visual"></div>

    <h1>My bookings</h1>

    <p class="subtitle">
        View and manage your parking bookings.
    </p>

    <?php if ($result->num_rows === 0): ?>

        <div class="empty">
            You have no bookings yet.
        </div>

    <?php else: ?>

        <div class="booking-list">

            <?php while ($booking = $result->fetch_assoc()): ?>

                <div class="booking-card">

                    <div>
                        <span class="label">Parking slot</span>

                        <span class="value">
                            <?php echo htmlspecialchars($booking["slot_number"]); ?>
                        </span>
                    </div>

                    <div>
                        <span class="label">Parking</span>
                        <span class="value"><?php echo htmlspecialchars($booking["location_name"] ?? "Parking"); ?></span>
                        <small><?php echo htmlspecialchars($booking["slot_number"]); ?></small>
                    </div>

                    <div>
                        <span class="label">Vehicle</span>
                        <span class="value"><?php echo htmlspecialchars($booking["vehicle_number"] ?? "—"); ?></span>
                        <small><?php echo htmlspecialchars($booking["vehicle_type"] ?? ""); ?></small>
                    </div>

                    <div>
                        <span class="label">Date</span>

                        <span class="value">
                            <?php echo htmlspecialchars($booking["booking_date"]); ?>
                        </span>
                    </div>

                    <div>
                        <span class="label">Time</span>

                        <span class="value">
                            <?php echo htmlspecialchars($booking["start_time"]); ?>
                            -
                            <?php echo htmlspecialchars($booking["end_time"]); ?>
                        </span>
                    </div>

                    <div>
                        <span class="label">Amount</span>

                        <span class="value">
                            ₹<?php echo htmlspecialchars($booking["amount"]); ?>
                        </span>
                    </div>

                    <div>

                        <span class="status">
                            <?php echo htmlspecialchars($booking["status"]); ?>
                        </span>

                        <?php if (
                            $booking["status"] === "confirmed" ||
                            $booking["status"] === "booked" ||
                            $booking["status"] === "pending"
                        ): ?>

                            <form
                                method="POST"
                                action="my-bookings.php"
                                class="cancel-form"
                                onsubmit="return confirm('Are you sure you want to cancel this booking?');"
                            >

                                <input
                                    type="hidden"
                                    name="booking_id"
                                    value="<?php echo (int) $booking["id"]; ?>"
                                >

                                <button
                                    type="submit"
                                    class="cancel-button"
                                >
                                    Cancel
                                </button>

                            </form>

                        <?php endif; ?>

                    </div>

                </div>

            <?php endwhile; ?>

        </div>

    <?php endif; ?>

</main>

<?php include __DIR__."/partials/assistant.php"; ?>
</body>
</html>