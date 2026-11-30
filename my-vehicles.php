<?php
session_start();

require_once "config/database.php";
require_once "partials/user.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: index.html");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$message = "";

/* Add vehicle */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST["action"] ?? "";

    if ($action === "add") {

        $vehicleNumber = strtoupper(
            trim($_POST["vehicle_number"] ?? "")
        );

        $vehicleType = trim(
            $_POST["vehicle_type"] ?? ""
        );

        if ($vehicleNumber === "" || $vehicleType === "") {

            $message = "Please fill all vehicle details.";

        } else {

            $addVehicle = $conn->prepare("
                INSERT INTO vehicles
                (user_id, vehicle_number, vehicle_type)
                VALUES (?, ?, ?)
            ");

            $addVehicle->bind_param(
                "iss",
                $userId,
                $vehicleNumber,
                $vehicleType
            );

            if ($addVehicle->execute()) {
                $message = "Vehicle added successfully.";
            } else {
                $message = "Vehicle could not be added.";
            }
        }
    }

    /* Delete vehicle */
    if ($action === "delete") {

        $vehicleId = (int) ($_POST["vehicle_id"] ?? 0);

        if ($vehicleId > 0) {

            $deleteVehicle = $conn->prepare("
                DELETE FROM vehicles
                WHERE id = ?
                AND user_id = ?
            ");

            $deleteVehicle->bind_param(
                "ii",
                $vehicleId,
                $userId
            );

            if ($deleteVehicle->execute()) {
                $message = "Vehicle deleted successfully.";
            } else {
                $message = "Vehicle could not be deleted.";
            }
        }
    }
}

/* Get user's vehicles */
$vehiclesQuery = $conn->prepare("
    SELECT id, vehicle_number, vehicle_type, created_at
    FROM vehicles
    WHERE user_id = ?
    ORDER BY id DESC
");

$vehiclesQuery->bind_param("i", $userId);
$vehiclesQuery->execute();

$vehicles = $vehiclesQuery->get_result();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Vehicles | Smart Parking</title>

    <link rel="stylesheet" href="css/app.css">

</head>

<body>

<aside class="sidebar page-sidebar">
  <a href="dashboard.php" class="brand"><span class="brand-mark">P</span><span class="brand-name">smart<span>park.</span></span></a>
  <nav class="nav-menu"><div class="nav-section">MAIN</div><a href="dashboard.php" class="nav-item ">⌂ <span>Dashboard</span></a><a href="find-parking.php" class="nav-item ">⌖ <span>Find Parking</span></a><a href="book-slot.php" class="nav-item ">▣ <span>Book a Slot</span></a><div class="nav-section">MY PARKING</div><a href="my-bookings.php" class="nav-item ">◷ <span>My Bookings</span></a><a href="parking-history.php" class="nav-item ">↻ <span>Parking History</span></a><a href="payments.php" class="nav-item">₹ <span>Payments</span></a><a href="my-vehicles.php" class="nav-item active">▱ <span>My Vehicles</span></a><div class="nav-section">ACCOUNT</div><a href="profile.php" class="nav-item ">○ <span>My Profile</span></a><a href="help-support.php" class="nav-item ">? <span>Help &amp; Support</span></a><?php if ($userRole === "admin"): ?><div class="nav-section">ADMINISTRATION</div><a href="admin-dashboard.php" class="nav-item ">▦ <span>Admin Panel</span></a><?php endif; ?><a href="logout.php" class="nav-item logout">↪ <span>Logout</span></a></nav>
</aside>
<header class="page-topbar"><div><div class="eyebrow">SMARTPARK</div><h1>My Vehicles</h1><p>Manage your registered vehicles for faster parking bookings.</p></div><div class="profile profile-clear"><div class="avatar avatar-clear"><?php echo strtoupper(substr($userName,0,1)); ?></div><div><div class="profile-name"><?php echo htmlspecialchars($userName); ?></div><div class="profile-role"><?php echo ucfirst($userRole); ?> account</div></div></div></header>

<main class="container page-shell"><div class="page-visual vehicles-visual"></div>

    <h1>My vehicles</h1>

    <p class="subtitle">
        Add and manage your vehicles.
    </p>

    <?php if ($message !== ""): ?>

        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>

    <section class="panel">

        <h2>Add vehicle</h2>

        <form method="POST" class="vehicle-form">

            <input
                type="text"
                name="vehicle_number"
                placeholder="Vehicle number e.g. DL01AB1234"
                maxlength="30"
                required
            >

            <select name="vehicle_type" required>
                <option value="">Select vehicle type</option>
                <option value="cycle">Cycle</option>
                <option value="bike">Bike</option>
                <option value="scooter">Scooter</option>
                <option value="car">Car</option>
                <option value="ev">EV</option>
                <option value="other">Other</option>
            </select>

            <input
                type="hidden"
                name="action"
                value="add"
            >

            <button
                type="submit"
                class="add-button"
            >
                Add vehicle
            </button>

        </form>

    </section>

    <section class="panel">

        <h2>Saved vehicles</h2>

        <?php if ($vehicles->num_rows === 0): ?>

            <p class="empty">
                No vehicles added yet.
            </p>

        <?php else: ?>

            <div class="vehicle-list">

                <?php while ($vehicle = $vehicles->fetch_assoc()): ?>

                    <div class="vehicle-card">

                        <div>
                            <div class="vehicle-number">
                                <?php echo htmlspecialchars($vehicle["vehicle_number"]); ?>
                            </div>

                            <div class="vehicle-type">
                                <?php echo htmlspecialchars($vehicle["vehicle_type"]); ?>
                            </div>
                        </div>

                        <form
                            method="POST"
                            onsubmit="return confirm('Are you sure you want to delete this vehicle?');"
                        >

                            <input
                                type="hidden"
                                name="action"
                                value="delete"
                            >

                            <input
                                type="hidden"
                                name="vehicle_id"
                                value="<?php echo (int) $vehicle["id"]; ?>"
                            >

                            <button
                                type="submit"
                                class="delete-button"
                            >
                                Delete
                            </button>

                        </form>

                    </div>

                <?php endwhile; ?>

            </div>

        <?php endif; ?>

    </section>

</main>

<?php include __DIR__."/partials/assistant.php"; ?>
</body>
</html>