<?php
require 'db.php';
require_employee();
$page_title = 'Employee Desk - DriveSmart';

// Determine branch scope: employees are strictly scoped to their assigned office
$assigned_office_id = (int)($_SESSION['user_office_id'] ?? 0);
if (is_employee() && $assigned_office_id <= 0) {
    set_flash('No office branch is assigned to your employee account. Contact an administrator.', 'error');
    header('Location: index.php');
    exit;
}

$office_info = null;
if ($assigned_office_id > 0) {
    $os = $conn->prepare("SELECT * FROM offices WHERE id = ?");
    $os->bind_param('i', $assigned_office_id);
    $os->execute();
    $office_info = $os->get_result()->fetch_assoc();
}

$tab = $_GET['tab'] ?? 'reservations';
if (!in_array($tab, ['reservations', 'fleet'], true)) {
    $tab = 'reservations';
}

// Handle employee POST actions (CSRF-protected, branch-scoped, transactional)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Pick Up (allowed if reservation pickup_office_id matches employee's office)
    if ($action === 'pickup_reservation') {
        $res_id = (int)($_POST['reservation_id'] ?? 0);
        $conn->begin_transaction();
        try {
            $sql = "SELECT car_id, pickup_office_id FROM reservations WHERE id = ? AND status = 'Confirmed' FOR UPDATE";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('i', $res_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();

            if ($row && (!is_employee() || (int)$row['pickup_office_id'] === $assigned_office_id)) {
                $u1 = $conn->prepare("UPDATE reservations SET status = 'Picked Up', picked_up_at = NOW() WHERE id = ?");
                $u1->bind_param('i', $res_id);
                $u1->execute();

                $u2 = $conn->prepare("UPDATE cars SET status = 'Rented' WHERE id = ?");
                $u2->bind_param('i', $row['car_id']);
                $u2->execute();

                $conn->commit();
                set_flash('Reservation #' . $res_id . ' picked up (car marked Rented).');
            } else {
                $conn->rollback();
                set_flash('You are not authorized to pick up this reservation.', 'error');
            }
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('Employee pickup failed: ' . $ex->getMessage());
            set_flash('Could not complete pickup.', 'error');
        }
        header('Location: employee.php?tab=reservations');
        exit;
    }

    // 2. Mark Returned (allowed if reservation return_office_id matches employee's office;
    //    automatically relocates car to return_office_id for one-way rentals)
    if ($action === 'return_reservation') {
        $res_id = (int)($_POST['reservation_id'] ?? 0);
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("SELECT car_id, return_office_id FROM reservations WHERE id = ? AND status = 'Picked Up' FOR UPDATE");
            $stmt->bind_param('i', $res_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();

            if ($row && (!is_employee() || (int)$row['return_office_id'] === $assigned_office_id)) {
                $u1 = $conn->prepare("UPDATE reservations SET status = 'Returned', returned_at = NOW() WHERE id = ?");
                $u1->bind_param('i', $res_id);
                $u1->execute();

                $u2 = $conn->prepare("UPDATE cars SET status = 'Active', office_id = ? WHERE id = ?");
                $u2->bind_param('ii', $row['return_office_id'], $row['car_id']);
                $u2->execute();

                $conn->commit();
                set_flash('Reservation #' . $res_id . ' marked Returned (car is now Active at the return office).');
            } else {
                $conn->rollback();
                set_flash('You are not authorized to process return for this reservation.', 'error');
            }
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('Employee return failed: ' . $ex->getMessage());
            set_flash('Could not complete return.', 'error');
        }
        header('Location: employee.php?tab=reservations');
        exit;
    }

    // 3. Collect Cash / Pending Payment at branch desk
    if ($action === 'collect_payment') {
        $res_id = (int)($_POST['reservation_id'] ?? 0);
        $today = date('Y-m-d');
        $stmt = $conn->prepare(
            "UPDATE payments p
             JOIN reservations r ON r.id = p.reservation_id
             SET p.status = 'Paid', p.payment_date = ?
             WHERE r.id = ? AND p.status = 'Pending' AND r.status != 'Cancelled'
               AND (? = 0 OR r.pickup_office_id = ? OR r.return_office_id = ?)"
        );
        $scope = is_employee() ? $assigned_office_id : 0;
        $stmt->bind_param('siiii', $today, $res_id, $scope, $scope, $scope);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            set_flash('Payment collected for Reservation #' . $res_id . '.');
        }
        header('Location: employee.php?tab=reservations');
        exit;
    }

    // 4. Update local branch car status (Active / Out of service)
    if ($action === 'update_car_status') {
        $car_id = (int)($_POST['car_id'] ?? 0);
        $status = $_POST['status'] ?? '';

        if (in_array($status, ['Active', 'Out of service'], true)) {
            $open = $conn->prepare("SELECT COUNT(*) AS cnt FROM reservations WHERE car_id = ? AND status = 'Picked Up'");
            $open->bind_param('i', $car_id);
            $open->execute();
            if ((int)$open->get_result()->fetch_assoc()['cnt'] > 0) {
                set_flash('Car is currently rented out. Process its return first.', 'error');
            } else {
                $scope = is_employee() ? $assigned_office_id : 0;
                $upd = $conn->prepare("UPDATE cars SET status = ? WHERE id = ? AND (? = 0 OR office_id = ?)");
                $upd->bind_param('siii', $status, $car_id, $scope, $scope);
                $upd->execute();
                if ($upd->affected_rows > 0) {
                    set_flash('Vehicle status updated to ' . $status . '.');
                }
            }
        }
        header('Location: employee.php?tab=fleet');
        exit;
    }
}

// Filters for employee desk using universal run_filter_query()
$q_search = trim($_GET['search'] ?? '');
$q_status = trim($_GET['status'] ?? '');

$scope_id = is_employee() ? $assigned_office_id : 0;

if ($tab === 'reservations') {
    $base_sql = "SELECT r.*, u.full_name, u.phone, c.brand, c.model, c.plate_number,
                        po.office_name AS pickup_office, ro.office_name AS return_office,
                        p.payment_method, p.status AS payment_status
                 FROM reservations r
                 JOIN users u ON u.id = r.user_id
                 JOIN cars c ON c.id = r.car_id
                 JOIN offices po ON po.id = r.pickup_office_id
                 JOIN offices ro ON ro.id = r.return_office_id
                 LEFT JOIN payments p ON p.reservation_id = r.id
                 WHERE 1=1";
    $rules = [
        'search' => [
            'sql'    => '(u.full_name LIKE ? OR c.plate_number LIKE ? OR c.model LIKE ?)',
            'types'  => 'sss',
            'params' => fn($v) => ['%' . $v . '%', '%' . $v . '%', '%' . $v . '%'],
        ],
        'status' => [
            'sql'   => 'r.status = ?',
            'types' => 's',
        ],
    ];
    $input = $_GET;
    if ($scope_id > 0) {
        $rules['_scope'] = [
            'sql'    => '(r.pickup_office_id = ? OR r.return_office_id = ?)',
            'types'  => 'ii',
            'params' => fn($v) => [$scope_id, $scope_id],
        ];
        $input['_scope'] = (string)$scope_id;
    }
    $reservations = run_filter_query($conn, $base_sql, $input, $rules, 'r.start_date DESC', ['r.start_date DESC']);
} else {
    $base_sql = "SELECT c.*, cat.category_name, o.office_name
                 FROM cars c
                 JOIN car_categories cat ON cat.id = c.category_id
                 JOIN offices o ON o.id = c.office_id
                 WHERE 1=1";
    $rules = [
        'search' => [
            'sql'    => '(c.brand LIKE ? OR c.model LIKE ? OR c.plate_number LIKE ?)',
            'types'  => 'sss',
            'params' => fn($v) => ['%' . $v . '%', '%' . $v . '%', '%' . $v . '%'],
        ],
        'status' => [
            'sql'   => 'c.status = ?',
            'types' => 's',
        ],
    ];
    $input = $_GET;
    if ($scope_id > 0) {
        $rules['_scope'] = [
            'sql'    => 'c.office_id = ?',
            'types'  => 'i',
            'params' => fn($v) => [$scope_id],
        ];
        $input['_scope'] = (string)$scope_id;
    }
    $cars = run_filter_query($conn, $base_sql, $input, $rules, 'c.id DESC', ['c.id DESC']);
}

require 'header.php';
?>

<div class="page-header">
    <h1>Employee Operations Desk</h1>
    <p class="muted">
        <?php if ($office_info): ?>
            Assigned Branch: <strong><?= e($office_info['office_name'] . ' (' . $office_info['city'] . ', ' . $office_info['country'] . ')') ?></strong>
        <?php else: ?>
            Viewing all branches (Administrator Preview)
        <?php endif; ?>
    </p>
</div>

<div class="tabs">
    <a href="employee.php?tab=reservations" class="tab-link <?= $tab === 'reservations' ? 'active' : '' ?>">Branch Reservations</a>
    <a href="employee.php?tab=fleet" class="tab-link <?= $tab === 'fleet' ? 'active' : '' ?>">Branch Fleet Status</a>
</div>

<form method="GET" action="employee.php" class="card filter-grid">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="form-group">
        <label>Search</label>
        <input type="text" name="search" placeholder="<?= $tab === 'reservations' ? 'Customer, model, plate...' : 'Brand, model, plate...' ?>" value="<?= e($q_search) ?>">
    </div>
    <div class="form-group">
        <label>Status</label>
        <select name="status">
            <option value="">All Statuses</option>
            <?php $opts = ($tab === 'reservations') ? ['Confirmed', 'Picked Up', 'Returned', 'Cancelled'] : ['Active', 'Rented', 'Out of service']; ?>
            <?php foreach ($opts as $st): ?>
                <option value="<?= $st ?>" <?= $q_status === $st ? 'selected' : '' ?>><?= $st ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group filter-actions">
        <button type="submit" class="btn">Filter</button>
        <a href="employee.php?tab=<?= e($tab) ?>" class="btn btn-secondary">Reset</a>
    </div>
</form>

<?php if ($tab === 'reservations'): ?>
    <div class="card table-wrap">
        <?php if (empty($reservations)): ?>
            <p class="muted">No reservations matched for your branch.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Customer</th>
                        <th>Car</th>
                        <th>Pickup &rarr; Return Office</th>
                        <th>Dates</th>
                        <th>Status</th>
                        <th>Payment</th>
                        <th>Desk Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reservations as $res): ?>
                        <?php
                        $res_badge = strtolower(str_replace(' ', '-', $res['status']));
                        $pay_status = $res['payment_status'] ?? 'Pending';
                        $can_pickup = $res['status'] === 'Confirmed' && (!is_employee() || (int)$res['pickup_office_id'] === $assigned_office_id);
                        $can_return = $res['status'] === 'Picked Up' && (!is_employee() || (int)$res['return_office_id'] === $assigned_office_id);
                        ?>
                        <tr>
                            <td><?= $res['id'] ?></td>
                            <td>
                                <strong><?= e($res['full_name']) ?></strong><br>
                                <span class="muted"><?= e($res['phone']) ?></span>
                            </td>
                            <td>
                                <strong><?= e($res['brand'] . ' ' . $res['model']) ?></strong><br>
                                <span class="muted"><?= e($res['plate_number']) ?></span>
                            </td>
                            <td>
                                <?= e($res['pickup_office']) ?>
                                <?php if ($res['pickup_office_id'] !== $res['return_office_id']): ?>
                                    <br><span class="muted">&rarr; Return: <?= e($res['return_office']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($res['start_date']) ?> to <?= e($res['end_date']) ?></td>
                            <td><span class="badge badge-<?= e($res_badge) ?>"><?= e($res['status']) ?></span></td>
                            <td>
                                <span class="badge badge-<?= strtolower($pay_status) ?>"><?= e($pay_status) ?></span><br>
                                <span class="muted"><?= e($res['payment_method'] ?? 'Cash') ?></span>
                            </td>
                            <td>
                                <div class="filter-actions">
                                    <?php if ($can_pickup): ?>
                                        <form method="POST" action="employee.php?tab=reservations">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="pickup_reservation">
                                            <input type="hidden" name="reservation_id" value="<?= $res['id'] ?>">
                                            <button type="submit" class="btn btn-success btn-sm">Pick Up</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($can_return): ?>
                                        <form method="POST" action="employee.php?tab=reservations">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="return_reservation">
                                            <input type="hidden" name="reservation_id" value="<?= $res['id'] ?>">
                                            <button type="submit" class="btn btn-sm">Mark Returned</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($pay_status === 'Pending' && $res['status'] !== 'Cancelled'): ?>
                                        <form method="POST" action="employee.php?tab=reservations">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="collect_payment">
                                            <input type="hidden" name="reservation_id" value="<?= $res['id'] ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm">Mark Paid</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (!$can_pickup && !$can_return && !($pay_status === 'Pending' && $res['status'] !== 'Cancelled')): ?>
                                        <span class="muted">—</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="card table-wrap">
        <?php if (empty($cars)): ?>
            <p class="muted">No cars matched in your branch.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Car</th>
                        <th>Plate ID</th>
                        <th>Category</th>
                        <th>Rate</th>
                        <th>Status</th>
                        <th>Maintenance Update</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cars as $car): ?>
                        <?php $badge = strtolower(str_replace(' ', '-', $car['status'])); ?>
                        <tr>
                            <td>
                                <strong><?= e($car['brand'] . ' ' . $car['model']) ?></strong><br>
                                <span class="muted"><?= e($car['year']) ?> &middot; <?= e($car['color']) ?></span>
                            </td>
                            <td><?= e($car['plate_number']) ?></td>
                            <td><?= e($car['category_name']) ?></td>
                            <td><strong><?= number_format((float)$car['daily_rate'], 0) ?> EGP</strong></td>
                            <td><span class="badge badge-<?= e($badge) ?>"><?= e($car['status']) ?></span></td>
                            <td>
                                <?php if ($car['status'] !== 'Rented'): ?>
                                    <form method="POST" action="employee.php?tab=fleet" style="display: flex; gap: 6px;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_car_status">
                                        <input type="hidden" name="car_id" value="<?= $car['id'] ?>">
                                        <select name="status" style="width: auto; padding: 5px 8px; font-size: 0.85rem;">
                                            <option value="Active" <?= $car['status'] === 'Active' ? 'selected' : '' ?>>Active</option>
                                            <option value="Out of service" <?= $car['status'] === 'Out of service' ? 'selected' : '' ?>>Out of service</option>
                                        </select>
                                        <button type="submit" class="btn btn-secondary btn-sm">Save</button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted">Return via Reservations tab</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require 'footer.php'; ?>
