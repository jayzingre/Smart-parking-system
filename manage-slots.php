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
    SELECT role
    FROM users
    WHERE id = ?
    LIMIT 1
");

$userQuery->bind_param("i", $userId);
$userQuery->execute();

$userResult = $userQuery->get_result();
$admin = $userResult->fetch_assoc();

if (!$admin || strtolower(trim($admin["role"])) !== "admin") {
    die("Access denied. Admins only.");
}

$message = "";

/* Add new slot */
if (isset($_POST["add_slot"])) {

    $slotNumber = trim($_POST["slot_number"]);
    $slotType = trim($_POST["slot_type"]);
    $price = (float) $_POST["price_per_hour"];
    $locationId = (int) ($_POST["location_id"] ?? 0);

    if ($slotNumber === "" || $slotType === "" || $price <= 0 || $locationId <= 0) {

        $message = "Please fill all details correctly.";

    } else {

        $addSlot = $conn->prepare("
            INSERT INTO parking_slots
            (location_id, slot_number, slot_type, status, price_per_hour)
            VALUES (?, ?, ?, 'available', ?)
        ");

        $addSlot->bind_param(
            "issd",
            $locationId,
            $slotNumber,
            $slotType,
            $price
        );

        if ($addSlot->execute()) {
            $message = "Parking slot added successfully.";
        } else {
            $message = "Slot could not be added: " . $conn->error;
        }
    }
}

/* Update slot status */
if (isset($_POST["update_slot"])) {

    $slotId = (int) $_POST["slot_id"];
    $status = $_POST["status"];

    $allowedStatuses = [
        "available",
        "reserved",
        "occupied"
    ];

    if (in_array($status, $allowedStatuses, true)) {

        $updateSlot = $conn->prepare("
            UPDATE parking_slots
            SET status = ?
            WHERE id = ?
        ");

        $updateSlot->bind_param(
            "si",
            $status,
            $slotId
        );

        $updateSlot->execute();

        $message = "Slot status updated successfully.";
    }
}

/* Delete slot */
if (isset($_POST["delete_slot"])) {

    $slotId = (int) $_POST["slot_id"];

    $deleteSlot = $conn->prepare("
        DELETE FROM parking_slots
        WHERE id = ?
        AND status = 'available'
    ");

    $deleteSlot->bind_param("i", $slotId);
    $deleteSlot->execute();

    if ($deleteSlot->affected_rows > 0) {
        $message = "Parking slot deleted successfully.";
    } else {
        $message = "Only available slots can be deleted.";
    }
}

$slots = $conn->query("
    SELECT p.id, p.slot_number, p.slot_type, p.status, p.price_per_hour, l.name AS location_name
    FROM parking_slots p LEFT JOIN locations l ON p.location_id=l.id
    ORDER BY slot_number ASC
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Slots | Smart Parking</title>

    <link rel="stylesheet" href="css/app.css">

</head>

<body>

<aside class="sidebar page-sidebar">
  <a href="dashboard.php" class="brand"><span class="brand-mark">P</span><span class="brand-name">smart<span>park.</span></span></a>
  <nav class="nav-menu"><div class="nav-section">MAIN</div><a href="dashboard.php" class="nav-item ">⌂ <span>Dashboard</span></a><a href="find-parking.php" class="nav-item ">⌖ <span>Find Parking</span></a><a href="book-slot.php" class="nav-item ">▣ <span>Book a Slot</span></a><div class="nav-section">MY PARKING</div><a href="my-bookings.php" class="nav-item ">◷ <span>My Bookings</span></a><a href="parking-history.php" class="nav-item ">↻ <span>Parking History</span></a><a href="payments.php" class="nav-item">₹ <span>Payments</span></a><a href="my-vehicles.php" class="nav-item ">▱ <span>My Vehicles</span></a><div class="nav-section">ACCOUNT</div><a href="profile.php" class="nav-item ">○ <span>My Profile</span></a><a href="help-support.php" class="nav-item ">? <span>Help &amp; Support</span></a><?php if ($userRole === "admin"): ?><div class="nav-section">ADMINISTRATION</div><a href="admin-dashboard.php" class="nav-item active">▦ <span>Admin Panel</span></a><?php endif; ?><a href="logout.php" class="nav-item logout">↪ <span>Logout</span></a></nav>
</aside>
<header class="page-topbar"><div><div class="eyebrow">SMARTPARK</div><h1>Manage Parking Slots</h1><p>Create, update and control live parking slot availability.</p></div><div class="profile profile-clear"><div class="avatar avatar-clear"><?php echo strtoupper(substr($userName,0,1)); ?></div><div><div class="profile-name"><?php echo htmlspecialchars($userName); ?></div><div class="profile-role"><?php echo ucfirst($userRole); ?> account</div></div></div></header>

<main class="container page-shell"><div class="page-visual slot-visual"></div>

    <h1>Manage parking slots</h1>

    <p class="subtitle">
        Add new slots and update their current status.
    </p>

    <?php if ($message !== ""): ?>
        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <section class="panel">

        <h2>Add new slot</h2>

        <form method="POST" class="add-form">

            <select name="location_id" required>
                <option value="">Select parking location</option>
                <?php $locs=$conn->query("SELECT id,name FROM locations ORDER BY name"); if($locs) while($loc=$locs->fetch_assoc()): ?>
                    <option value="<?php echo (int)$loc["id"]; ?>"><?php echo htmlspecialchars($loc["name"]); ?></option>
                <?php endwhile; ?>
            </select>

            <input
                type="text"
                name="slot_number"
                placeholder="Slot number e.g. A-01"
                required
            >

            <select name="slot_type" required>
                <option value="">Select type</option>
                <option value="cycle">Cycle</option>
                <option value="bike">Bike</option>
                <option value="scooter">Scooter</option>
                <option value="car">Car</option>
                <option value="ev">EV</option>
                <option value="other">Other</option>
            </select>

            <input
                type="number"
                name="price_per_hour"
                placeholder="Price per hour"
                min="1"
                step="0.01"
                required
            >

            <button
                type="submit"
                name="add_slot"
                class="add-button"
            >
                Add slot
            </button>

        </form>

    </section>

    <section class="panel">

        <h2>All parking slots</h2>

        <div class="slot-list">

            <?php if ($slots->num_rows === 0): ?>

                <p>No parking slots found.</p>

            <?php else: ?>

                <?php while ($slot = $slots->fetch_assoc()): ?>

                    <div class="slot-row">

                        <div class="slot-name">
                            <?php echo htmlspecialchars($slot["slot_number"]); ?>
                        </div>

                        <div class="slot-info">
                            <?php echo htmlspecialchars($slot["location_name"] ?? "Unassigned"); ?>
                        </div>

                        <div class="slot-info">
                            Type:
                            <?php echo htmlspecialchars($slot["slot_type"]); ?>
                        </div>

                        <div class="slot-info">
                            ₹<?php echo htmlspecialchars($slot["price_per_hour"]); ?>/hour
                        </div>

                        <form method="POST" class="update-form">

                            <input
                                type="hidden"
                                name="slot_id"
                                value="<?php echo (int) $slot["id"]; ?>"
                            >

                            <select name="status">
                                <option
                                    value="available"
                                    <?php echo $slot["status"] === "available" ? "selected" : ""; ?>
                                >
                                    Available
                                </option>

                                <option
                                    value="reserved"
                                    <?php echo $slot["status"] === "reserved" ? "selected" : ""; ?>
                                >
                                    Reserved
                                </option>

                                <option
                                    value="occupied"
                                    <?php echo $slot["status"] === "occupied" ? "selected" : ""; ?>
                                >
                                    Occupied
                                </option>
                            </select>

                            <button
                                type="submit"
                                name="update_slot"
                                class="update-button"
                            >
                                Update
                            </button>

                        </form>

                        <form
                            method="POST"
                            onsubmit="return confirm('Are you sure you want to delete this slot?');"
                        >

                            <input
                                type="hidden"
                                name="slot_id"
                                value="<?php echo (int) $slot["id"]; ?>"
                            >

                            <button
                                type="submit"
                                name="delete_slot"
                                class="delete-button"
                            >
                                Delete
                            </button>

                        </form>

                    </div>

                <?php endwhile; ?>

            <?php endif; ?>

        </div>

    </section>

</main>

<?php include __DIR__."/partials/assistant.php"; ?>
</body>
</html>