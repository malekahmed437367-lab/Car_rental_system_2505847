<?php
require 'db.php';
$page_title = 'Car Details & Reserve - DriveSmart';

$car_id = (int)($_GET['car_id'] ?? $_POST['car_id'] ?? 0);

// Fetch selected car with normalized category and pickup office details
$stmt = $conn->prepare(
    "SELECT c.*, cat.category_name, cat.description AS category_desc,
            o.office_name, o.city, o.country, o.address AS office_address, o.phone AS office_phone
     FROM cars c
     JOIN car_categories cat ON cat.id = c.category_id
     JOIN offices o ON o.id = c.office_id
     WHERE c.id = ? AND c.status != 'Out of service'"
);
$stmt->bind_param('i', $car_id);
$stmt->execute();
$car = $stmt->get_result()->fetch_assoc();

if (!$car) {
    set_flash('Car not found or currently out of service.', 'error');
    header('Location: index.php');
    exit;
}

$all_offices = $conn->query("SELECT id, office_name, city, country FROM offices ORDER BY country, city")->fetch_all(MYSQLI_ASSOC);

$today            = date('Y-m-d');
$tomorrow         = date('Y-m-d', strtotime('+1 day'));
$start_date       = trim($_POST['start_date'] ?? $_GET['start_date'] ?? $today);
$end_date         = trim($_POST['end_date'] ?? $_GET['end_date'] ?? $tomorrow);
$return_office_id = (int)($_POST['return_office_id'] ?? $car['office_id']);
$payment_method   = $_POST['payment_method'] ?? 'Credit Card';
$min_end          = is_valid_date($start_date) ? date('Y-m-d', strtotime($start_date . ' +1 day')) : $tomorrow;
$error            = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_login();
    verify_csrf();

    if (!in_array($payment_method, ['Credit Card', 'Online', 'Cash'], true)) {
        $payment_method = 'Credit Card';
    }

    // Verify selected return office exists
    $ro_check = $conn->prepare("SELECT id FROM offices WHERE id = ?");
    $ro_check->bind_param('i', $return_office_id);
    $ro_check->execute();
    $return_office_valid = $ro_check->get_result()->num_rows > 0;

    if (!$return_office_valid) {
        $error = 'Please choose a valid return office.';
    } elseif (!is_valid_date($start_date) || !is_valid_date($end_date)) {
        $error = 'Please choose valid calendar dates.';
    } elseif ($start_date < $today) {
        $error = 'Pickup date cannot be in the past.';
    } elseif ($end_date <= $start_date) {
        $error = 'Return date must be after the pickup date.';
    } else {
        // Atomic transaction + row-level lock (FOR UPDATE) prevents double-booking race conditions
        $conn->begin_transaction();
        try {
            $lock = $conn->prepare("SELECT id, office_id, daily_rate, status FROM cars WHERE id = ? FOR UPDATE");
            $lock->bind_param('i', $car_id);
            $lock->execute();
            $locked_car = $lock->get_result()->fetch_assoc();

            if (!$locked_car || $locked_car['status'] === 'Out of service') {
                $conn->rollback();
                $error = 'This car is no longer available for booking.';
            } else {
                $check = $conn->prepare(
                    "SELECT COUNT(*) AS cnt FROM reservations
                     WHERE car_id = ?
                       AND status IN ('Confirmed', 'Picked Up')
                       AND start_date <= ?
                       AND end_date >= ?"
                );
                $check->bind_param('iss', $car_id, $end_date, $start_date);
                $check->execute();
                $overlap = (int)$check->get_result()->fetch_assoc()['cnt'];

                if ($overlap > 0) {
                    $conn->rollback();
                    $error = 'Sorry, this car is already booked during those dates. Please pick other dates.';
                } else {
                    $days = (new DateTime($start_date))->diff(new DateTime($end_date))->days;
                    $total_cost = $days * (float)$locked_car['daily_rate'];

                    // 1. Insert reservation with separate pickup & return offices
                    $insert = $conn->prepare(
                        "INSERT INTO reservations (user_id, car_id, pickup_office_id, return_office_id, start_date, end_date, total_cost, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, 'Confirmed')"
                    );
                    $insert->bind_param('iiiissd', $_SESSION['user_id'], $car_id, $locked_car['office_id'], $return_office_id, $start_date, $end_date, $total_cost);
                    $insert->execute();
                    $reservation_id = $conn->insert_id;

                    // 2. Insert payment record atomically
                    $payment_status = ($payment_method === 'Cash') ? 'Pending' : 'Paid';
                    $pay = $conn->prepare(
                        "INSERT INTO payments (reservation_id, amount, payment_date, payment_method, status)
                         VALUES (?, ?, ?, ?, ?)"
                    );
                    $pay->bind_param('idsss', $reservation_id, $total_cost, $today, $payment_method, $payment_status);
                    $pay->execute();

                    $conn->commit();
                    set_flash('Booking #' . $reservation_id . ' confirmed for ' . $car['brand'] . ' ' . $car['model'] . '!');
                    header('Location: my_reservations.php');
                    exit;
                }
            }
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('Reservation transaction failed: ' . $ex->getMessage());
            $error = 'Could not complete your booking. Please try again.';
        }
    }
}

require 'header.php';
?>

<div class="card auth-card" style="max-width: 580px;">
    <h1 style="margin-bottom: 6px;"><?= e($car['brand'] . ' ' . $car['model']) ?> (<?= e($car['year']) ?>)</h1>
    <p class="muted" style="margin-bottom: 10px;">
        <strong><?= e($car['category_name']) ?></strong>
        <?php if ($car['category_desc'] !== ''): ?>&mdash; <?= e($car['category_desc']) ?><?php endif; ?>
    </p>

    <div class="car-specs" style="margin-top: 0; margin-bottom: 14px;">
        <span class="tag"><?= e($car['transmission']) ?></span>
        <span class="tag"><?= e($car['fuel_type']) ?></span>
        <span class="tag"><?= e($car['seats']) ?> Seats</span>
        <span class="tag"><?= e($car['color']) ?></span>
        <span class="tag">Plate: <?= e($car['plate_number']) ?></span>
    </div>

    <p class="muted" style="margin-bottom: 16px;">
        <strong>Pickup Office:</strong> <?= e($car['office_name'] . ' — ' . $car['city'] . ', ' . $car['country']) ?><br>
        <?= e($car['office_address']) ?> &middot; Tel: <?= e($car['office_phone']) ?>
    </p>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (!is_logged_in()): ?>
        <div class="demo-hint" style="margin-top: 0; margin-bottom: 16px;">
            Please <a href="login.php"><strong>log in</strong></a> or <a href="register.php"><strong>create a customer account</strong></a> to reserve this vehicle.
        </div>
        <div class="filter-actions">
            <a href="login.php" class="btn">Login to Book</a>
            <a href="index.php" class="btn btn-secondary">Back to Cars</a>
        </div>
    <?php else: ?>
        <form method="POST" action="reserve.php">
            <?= csrf_field() ?>
            <input type="hidden" name="car_id" value="<?= $car['id'] ?>">

            <div class="form-group">
                <label>Pickup Office (Vehicle Location)</label>
                <input type="text" value="<?= e($car['office_name'] . ' (' . $car['city'] . ', ' . $car['country'] . ')') ?>" disabled>
            </div>

            <div class="form-group">
                <label>Return Office (Same Branch or One-Way Drop-Off)</label>
                <select name="return_office_id" required>
                    <?php foreach ($all_offices as $off): ?>
                        <option value="<?= $off['id'] ?>" <?= (int)$off['id'] === $return_office_id ? 'selected' : '' ?>>
                            <?= e($off['office_name'] . ' (' . $off['city'] . ', ' . $off['country'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label>Pickup Date</label>
                <input type="date" id="start_date" name="start_date" required min="<?= $today ?>" value="<?= e($start_date) ?>">
            </div>

            <div class="form-group">
                <label>Return Date</label>
                <input type="date" id="end_date" name="end_date" required min="<?= e($min_end) ?>" value="<?= e($end_date) ?>">
            </div>

            <div class="form-group">
                <label>Payment Method</label>
                <select name="payment_method">
                    <option value="Credit Card" <?= $payment_method === 'Credit Card' ? 'selected' : '' ?>>Credit Card (Pay Now)</option>
                    <option value="Online" <?= $payment_method === 'Online' ? 'selected' : '' ?>>Online Payment (Pay Now)</option>
                    <option value="Cash" <?= $payment_method === 'Cash' ? 'selected' : '' ?>>Cash (Pay at Office Pickup)</option>
                </select>
            </div>

            <div class="price-box">
                <div>Daily Rate: <strong><?= number_format((float)$car['daily_rate'], 2) ?> EGP</strong></div>
                <div>Rental Duration: <strong id="days_text">1 day(s)</strong></div>
                <div style="font-size: 1.15rem; margin-top: 4px;">
                    Estimated Total: <strong id="total_text"><?= number_format((float)$car['daily_rate'], 2) ?> EGP</strong>
                </div>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn">Confirm Booking</button>
                <a href="index.php" class="btn btn-secondary">Back to Cars</a>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php if (is_logged_in()): ?>
<script>
const rate = <?= json_encode((float)$car['daily_rate']) ?>;
const startInput = document.getElementById('start_date');
const endInput = document.getElementById('end_date');
const daysText = document.getElementById('days_text');
const totalText = document.getElementById('total_text');

function addDays(dateStr, count) {
    const parts = dateStr.split('-').map(Number);
    const d = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2] + count));
    return d.toISOString().slice(0, 10);
}

function syncMinEndDate() {
    if (!startInput.value) return;
    const minEnd = addDays(startInput.value, 1);
    endInput.min = minEnd;
    if (!endInput.value || endInput.value <= startInput.value) {
        endInput.value = minEnd;
    }
}

function updatePrice() {
    const start = new Date(startInput.value);
    const end = new Date(endInput.value);
    if (!isNaN(start) && !isNaN(end) && end > start) {
        const days = Math.round((end - start) / 86400000);
        daysText.textContent = days + ' day(s)';
        totalText.textContent = (days * rate).toLocaleString(undefined, { minimumFractionDigits: 2 }) + ' EGP';
    } else {
        daysText.textContent = 'Return date must be after pickup date';
        totalText.textContent = '-';
    }
}

startInput.addEventListener('change', () => {
    syncMinEndDate();
    updatePrice();
});
endInput.addEventListener('change', updatePrice);
syncMinEndDate();
updatePrice();
</script>
<?php endif; ?>

<?php require 'footer.php'; ?>
