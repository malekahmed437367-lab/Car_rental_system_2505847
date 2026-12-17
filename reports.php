<?php
require 'db.php';
require_admin();
$page_title = 'Reports - DriveSmart';

$report = $_GET['report'] ?? 'reservations';
if (!in_array($report, ['reservations', 'car_status', 'customer', 'payments'], true)) {
    $report = 'reservations';
}

$today     = date('Y-m-d');
$from_date = trim($_GET['from_date'] ?? date('Y-m-d', strtotime('-15 days')));
$to_date   = trim($_GET['to_date'] ?? ($report === 'payments' ? $today : date('Y-m-d', strtotime('+15 days'))));
$day       = trim($_GET['day'] ?? $today);

if (!is_valid_date($from_date)) $from_date = date('Y-m-d', strtotime('-15 days'));
if (!is_valid_date($to_date))   $to_date   = ($report === 'payments' ? $today : date('Y-m-d', strtotime('+15 days')));
if (!is_valid_date($day))       $day       = $today;

$customers = $conn->query(
    "SELECT id, full_name, email, phone, address, driver_license
     FROM users WHERE role = 'customer' ORDER BY full_name ASC"
)->fetch_all(MYSQLI_ASSOC);

$customer_id = (int)($_GET['customer_id'] ?? ($customers[0]['id'] ?? 0));

$rows = [];
$daily_rows = [];
$selected_customer = null;

if ($report === 'reservations') {
    // Report 1: All reservations within a specified period including all car & customer info
    $stmt = $conn->prepare(
        "SELECT r.*,
                u.full_name, u.email, u.phone, u.address, u.driver_license,
                c.brand, c.model, c.year, cat.category_name, c.transmission, c.fuel_type, c.seats, c.color, c.plate_number, c.daily_rate,
                po.office_name AS pickup_office, po.city AS pickup_city, po.country AS pickup_country,
                ro.office_name AS return_office, ro.city AS return_city
         FROM reservations r
         JOIN users u ON u.id = r.user_id
         JOIN cars c ON c.id = r.car_id
         JOIN car_categories cat ON cat.id = c.category_id
         JOIN offices po ON po.id = r.pickup_office_id
         JOIN offices ro ON ro.id = r.return_office_id
         WHERE r.start_date <= ? AND r.end_date >= ?
         ORDER BY r.start_date ASC"
    );
    $stmt->bind_param('ss', $to_date, $from_date);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
} elseif ($report === 'car_status') {
    // Report 2: Status of all cars on a specific day
    $stmt = $conn->prepare(
        "SELECT c.*, cat.category_name, o.office_name, o.city, o.country,
                r.id AS res_id, r.start_date, r.end_date, u.full_name AS customer_name,
                CASE
                    WHEN c.status = 'Out of service' THEN 'Out of service'
                    WHEN r.id IS NOT NULL THEN 'Rented'
                    ELSE 'Active'
                END AS status_on_day
         FROM cars c
         JOIN car_categories cat ON cat.id = c.category_id
         JOIN offices o ON o.id = c.office_id
         LEFT JOIN reservations r
                ON r.car_id = c.id
               AND r.status IN ('Confirmed', 'Picked Up', 'Returned')
               AND r.start_date <= ?
               AND r.end_date >= ?
         LEFT JOIN users u ON u.id = r.user_id
         ORDER BY c.id ASC"
    );
    $stmt->bind_param('ss', $day, $day);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
} elseif ($report === 'customer') {
    // Report 3: All reservations of a specific customer (customer info, car model, plate ID)
    foreach ($customers as $c) {
        if ((int)$c['id'] === $customer_id) {
            $selected_customer = $c;
            break;
        }
    }

    if ($selected_customer) {
        $stmt = $conn->prepare(
            "SELECT r.*, c.brand, c.model, c.year, c.plate_number,
                    po.office_name AS pickup_office, po.city AS pickup_city,
                    ro.office_name AS return_office, ro.city AS return_city,
                    p.payment_method, p.status AS payment_status
             FROM reservations r
             JOIN cars c ON c.id = r.car_id
             JOIN offices po ON po.id = r.pickup_office_id
             JOIN offices ro ON ro.id = r.return_office_id
             LEFT JOIN payments p ON p.reservation_id = r.id
             WHERE r.user_id = ?
             ORDER BY r.start_date DESC"
        );
        $stmt->bind_param('i', $customer_id);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
} else {
    // Report 4: Daily payments within a specific period
    $stmt1 = $conn->prepare(
        "SELECT payment_date,
                COUNT(*) AS payment_count,
                SUM(amount) AS daily_total
         FROM payments
         WHERE status = 'Paid' AND payment_date BETWEEN ? AND ?
         GROUP BY payment_date
         ORDER BY payment_date ASC"
    );
    $stmt1->bind_param('ss', $from_date, $to_date);
    $stmt1->execute();
    $daily_rows = $stmt1->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt2 = $conn->prepare(
        "SELECT p.*, u.full_name, c.brand, c.model, c.plate_number
         FROM payments p
         JOIN reservations r ON r.id = p.reservation_id
         JOIN users u ON u.id = r.user_id
         JOIN cars c ON c.id = r.car_id
         WHERE p.payment_date BETWEEN ? AND ?
         ORDER BY p.payment_date DESC, p.id DESC"
    );
    $stmt2->bind_param('ss', $from_date, $to_date);
    $stmt2->execute();
    $rows = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);
}

require 'header.php';
?>

<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
    <div>
        <h1>System Reports</h1>
        <p class="muted">All four administrative reports required for fleet, customer, and payment tracking.</p>
    </div>
    <button type="button" class="btn btn-secondary no-print" onclick="window.print()">Print Report</button>
</div>

<div class="tabs no-print">
    <a href="reports.php?report=reservations" class="tab-link <?= $report === 'reservations' ? 'active' : '' ?>">1. Reservations by Period</a>
    <a href="reports.php?report=car_status" class="tab-link <?= $report === 'car_status' ? 'active' : '' ?>">2. Car Status on Day</a>
    <a href="reports.php?report=customer" class="tab-link <?= $report === 'customer' ? 'active' : '' ?>">3. Customer Reservations</a>
    <a href="reports.php?report=payments" class="tab-link <?= $report === 'payments' ? 'active' : '' ?>">4. Daily Payments</a>
</div>

<?php if ($report === 'reservations'): ?>
    <form method="GET" action="reports.php" class="card filter-grid no-print">
        <input type="hidden" name="report" value="reservations">
        <div class="form-group"><label>From Date</label><input type="date" name="from_date" required value="<?= e($from_date) ?>"></div>
        <div class="form-group"><label>To Date</label><input type="date" name="to_date" required value="<?= e($to_date) ?>"></div>
        <div class="form-group"><button type="submit" class="btn">Generate Report</button></div>
    </form>

    <div class="card table-wrap">
        <h2 style="margin-bottom: 12px; font-size: 1.15rem;">
            Report 1: Reservations from <?= e($from_date) ?> to <?= e($to_date) ?> (<?= count($rows) ?>)
        </h2>
        <?php if (empty($rows)): ?>
            <p class="muted">No reservations found in this period.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr><th>#</th><th>Customer Information</th><th>Car Information</th><th>Pickup &rarr; Return Office</th><th>Period &amp; Cost</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <?php $badge = strtolower(str_replace(' ', '-', $r['status'])); ?>
                        <tr>
                            <td><?= $r['id'] ?></td>
                            <td>
                                <strong><?= e($r['full_name']) ?></strong><br>
                                <span class="muted"><?= e($r['email']) ?> &middot; <?= e($r['phone']) ?></span><br>
                                <span class="muted"><?= e($r['address']) ?> &middot; License: <?= e($r['driver_license']) ?></span>
                            </td>
                            <td>
                                <strong><?= e($r['brand'] . ' ' . $r['model'] . ' (' . $r['year'] . ')') ?></strong><br>
                                <span class="muted">Plate: <?= e($r['plate_number']) ?> &middot; <?= e($r['category_name']) ?> &middot; <?= e($r['color']) ?></span><br>
                                <span class="muted"><?= e($r['transmission']) ?>, <?= e($r['fuel_type']) ?>, <?= e($r['seats']) ?> seats &middot; <?= number_format((float)$r['daily_rate'], 0) ?> EGP/day</span>
                            </td>
                            <td>
                                <?= e($r['pickup_office']) ?> <span class="muted">(<?= e($r['pickup_city']) ?>)</span>
                                <?php if ($r['pickup_office_id'] !== $r['return_office_id']): ?>
                                    <br><span class="muted">&rarr; <?= e($r['return_office'] . ' (' . $r['return_city'] . ')') ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($r['start_date']) ?> to <?= e($r['end_date']) ?><br><strong><?= number_format((float)$r['total_cost'], 2) ?> EGP</strong></td>
                            <td><span class="badge badge-<?= e($badge) ?>"><?= e($r['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

<?php elseif ($report === 'car_status'): ?>
    <form method="GET" action="reports.php" class="card filter-grid no-print">
        <input type="hidden" name="report" value="car_status">
        <div class="form-group"><label>Select Day</label><input type="date" name="day" required value="<?= e($day) ?>"></div>
        <div class="form-group"><button type="submit" class="btn">Check Status</button></div>
    </form>

    <?php
    $counts = ['Active' => 0, 'Rented' => 0, 'Out of service' => 0];
    foreach ($rows as $row) {
        if (isset($counts[$row['status_on_day']])) $counts[$row['status_on_day']]++;
    }
    ?>

    <div class="stats-grid">
        <div class="stat-card"><div class="stat-label">Active on <?= e($day) ?></div><div class="stat-value"><?= $counts['Active'] ?></div></div>
        <div class="stat-card"><div class="stat-label">Rented on <?= e($day) ?></div><div class="stat-value"><?= $counts['Rented'] ?></div></div>
        <div class="stat-card"><div class="stat-label">Out of Service</div><div class="stat-value"><?= $counts['Out of service'] ?></div></div>
    </div>

    <div class="card table-wrap">
        <h2 style="margin-bottom: 12px; font-size: 1.15rem;">Report 2: Status of All Cars on <?= e($day) ?></h2>
        <table>
            <thead><tr><th>Car</th><th>Plate ID</th><th>Office</th><th>Status on <?= e($day) ?></th><th>Booking Details</th></tr></thead>
            <tbody>
                <?php foreach ($rows as $car): ?>
                    <?php $badge = strtolower(str_replace(' ', '-', $car['status_on_day'])); ?>
                    <tr>
                        <td><strong><?= e($car['brand'] . ' ' . $car['model']) ?></strong><br><span class="muted"><?= e($car['year']) ?> &middot; <?= e($car['category_name']) ?> &middot; <?= e($car['color']) ?></span></td>
                        <td><?= e($car['plate_number']) ?></td>
                        <td><?= e($car['office_name'] . ' (' . $car['city'] . ')') ?></td>
                        <td><span class="badge badge-<?= e($badge) ?>"><?= e($car['status_on_day']) ?></span></td>
                        <td>
                            <?php if ($car['status_on_day'] === 'Rented'): ?>
                                Res #<?= $car['res_id'] ?> &mdash; <strong><?= e($car['customer_name']) ?></strong><br>
                                <span class="muted"><?= e($car['start_date']) ?> to <?= e($car['end_date']) ?></span>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($report === 'customer'): ?>
    <form method="GET" action="reports.php" class="card filter-grid no-print">
        <input type="hidden" name="report" value="customer">
        <div class="form-group">
            <label>Select Customer</label>
            <select name="customer_id">
                <?php foreach ($customers as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= (int)$c['id'] === $customer_id ? 'selected' : '' ?>><?= e($c['full_name'] . ' (' . $c['email'] . ')') ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group"><button type="submit" class="btn">View Customer Report</button></div>
    </form>

    <?php if ($selected_customer): ?>
        <div class="card">
            <h2 style="margin-bottom: 10px; font-size: 1.15rem;">Report 3: Customer Information</h2>
            <p>
                <strong>Name:</strong> <?= e($selected_customer['full_name']) ?> &nbsp;|&nbsp;
                <strong>Email:</strong> <?= e($selected_customer['email']) ?> &nbsp;|&nbsp;
                <strong>Phone:</strong> <?= e($selected_customer['phone']) ?>
            </p>
            <p style="margin-top: 6px;">
                <strong>Address:</strong> <?= e($selected_customer['address']) ?> &nbsp;|&nbsp;
                <strong>Driver License:</strong> <?= e($selected_customer['driver_license']) ?>
            </p>
        </div>

        <div class="card table-wrap">
            <h2 style="margin-bottom: 12px; font-size: 1.15rem;">Reservations for <?= e($selected_customer['full_name']) ?> (<?= count($rows) ?>)</h2>
            <?php if (empty($rows)): ?>
                <p class="muted">This customer has no reservations.</p>
            <?php else: ?>
                <table>
                    <thead><tr><th>#</th><th>Car Model</th><th>Plate ID</th><th>Pickup &rarr; Return</th><th>Dates</th><th>Total Cost</th><th>Status</th><th>Payment</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php $res_badge = strtolower(str_replace(' ', '-', $r['status'])); $pay_status = $r['payment_status'] ?? 'Pending'; ?>
                            <tr>
                                <td><?= $r['id'] ?></td>
                                <td><strong><?= e($r['brand'] . ' ' . $r['model']) ?></strong> (<?= e($r['year']) ?>)</td>
                                <td><?= e($r['plate_number']) ?></td>
                                <td>
                                    <?= e($r['pickup_city']) ?>
                                    <?php if ($r['pickup_office_id'] !== $r['return_office_id']): ?> &rarr; <?= e($r['return_city']) ?><?php endif; ?>
                                </td>
                                <td><?= e($r['start_date']) ?> to <?= e($r['end_date']) ?></td>
                                <td><strong><?= number_format((float)$r['total_cost'], 2) ?> EGP</strong></td>
                                <td><span class="badge badge-<?= e($res_badge) ?>"><?= e($r['status']) ?></span></td>
                                <td><span class="badge badge-<?= strtolower($pay_status) ?>"><?= e($pay_status) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    <?php endif; ?>

<?php else: ?>
    <form method="GET" action="reports.php" class="card filter-grid no-print">
        <input type="hidden" name="report" value="payments">
        <div class="form-group"><label>From Date</label><input type="date" name="from_date" required value="<?= e($from_date) ?>"></div>
        <div class="form-group"><label>To Date</label><input type="date" name="to_date" required value="<?= e($to_date) ?>"></div>
        <div class="form-group"><button type="submit" class="btn">Generate Report</button></div>
    </form>

    <?php $grand_total = 0; foreach ($daily_rows as $d) $grand_total += (float)$d['daily_total']; ?>

    <div class="card table-wrap">
        <h2 style="margin-bottom: 12px; font-size: 1.15rem;">Report 4: Daily Paid Payments (<?= e($from_date) ?> to <?= e($to_date) ?>)</h2>
        <?php if (empty($daily_rows)): ?>
            <p class="muted">No paid payments recorded in this period.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>Payment Date</th><th>Number of Payments</th><th>Daily Total (EGP)</th></tr></thead>
                <tbody>
                    <?php foreach ($daily_rows as $d): ?>
                        <tr>
                            <td><strong><?= e($d['payment_date']) ?></strong></td>
                            <td><?= $d['payment_count'] ?></td>
                            <td><strong><?= number_format((float)$d['daily_total'], 2) ?> EGP</strong></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="total-row">
                        <td colspan="2"><strong>Grand Total (Paid)</strong></td>
                        <td><strong><?= number_format($grand_total, 2) ?> EGP</strong></td>
                    </tr>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="card table-wrap">
        <h2 style="margin-bottom: 12px; font-size: 1.15rem;">All Payment Records in Period (<?= count($rows) ?>)</h2>
        <?php if (empty($rows)): ?>
            <p class="muted">No payments found in this period.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>#</th><th>Date</th><th>Reservation</th><th>Customer</th><th>Car</th><th>Method</th><th>Amount</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $p): ?>
                        <tr>
                            <td><?= $p['id'] ?></td>
                            <td><?= e($p['payment_date']) ?></td>
                            <td>#<?= $p['reservation_id'] ?></td>
                            <td><?= e($p['full_name']) ?></td>
                            <td><?= e($p['brand'] . ' ' . $p['model']) ?> (<?= e($p['plate_number']) ?>)</td>
                            <td><?= e($p['payment_method']) ?></td>
                            <td><strong><?= number_format((float)$p['amount'], 2) ?> EGP</strong></td>
                            <td><span class="badge badge-<?= strtolower($p['status']) ?>"><?= e($p['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require 'footer.php'; ?>
