<?php
require 'db.php';
require_admin();
$page_title = 'Admin Panel - DriveSmart';

$tab = $_GET['tab'] ?? 'cars';
$valid_tabs = ['cars', 'categories', 'offices', 'employees', 'reservations', 'payments', 'customers'];
if (!in_array($tab, $valid_tabs, true)) {
    $tab = 'cars';
}

// Handle all admin POST actions (CSRF-protected + transactional)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Register a new car
    if ($action === 'add_car') {
        $office_id    = (int)($_POST['office_id'] ?? 0);
        $category_id  = (int)($_POST['category_id'] ?? 0);
        $brand        = trim($_POST['brand'] ?? '');
        $model        = trim($_POST['model'] ?? '');
        $year         = (int)($_POST['year'] ?? date('Y'));
        $transmission = $_POST['transmission'] ?? 'Automatic';
        $fuel_type    = $_POST['fuel_type'] ?? 'Petrol';
        $seats        = (int)($_POST['seats'] ?? 5);
        $color        = trim($_POST['color'] ?? 'White');
        $daily_rate   = (float)($_POST['daily_rate'] ?? 0);
        $plate_number = strtoupper(trim($_POST['plate_number'] ?? ''));
        $status       = $_POST['status'] ?? 'Active';

        if (!in_array($transmission, ['Automatic', 'Manual'], true)) $transmission = 'Automatic';
        if (!in_array($fuel_type, ['Petrol', 'Diesel', 'Hybrid', 'Electric'], true)) $fuel_type = 'Petrol';
        if (!in_array($status, ['Active', 'Rented', 'Out of service'], true)) $status = 'Active';

        $off_ok = $conn->prepare("SELECT id FROM offices WHERE id = ?");
        $off_ok->bind_param('i', $office_id);
        $off_ok->execute();

        $cat_ok = $conn->prepare("SELECT id FROM car_categories WHERE id = ?");
        $cat_ok->bind_param('i', $category_id);
        $cat_ok->execute();

        if ($off_ok->get_result()->num_rows === 0 || $cat_ok->get_result()->num_rows === 0 || $brand === '' || $model === '' || $plate_number === '' || $daily_rate <= 0 || $year < 1990 || $year > 2030 || $seats < 2 || $seats > 15) {
            set_flash('Please fill in all car fields with valid values.', 'error');
        } else {
            $check = $conn->prepare("SELECT id FROM cars WHERE plate_number = ?");
            $check->bind_param('s', $plate_number);
            $check->execute();

            if ($check->get_result()->num_rows > 0) {
                set_flash('A car with plate ID ' . $plate_number . ' already exists.', 'error');
            } else {
                $stmt = $conn->prepare(
                    "INSERT INTO cars (office_id, category_id, brand, model, year, transmission, fuel_type, seats, color, daily_rate, plate_number, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->bind_param('iississisdss', $office_id, $category_id, $brand, $model, $year, $transmission, $fuel_type, $seats, $color, $daily_rate, $plate_number, $status);
                $stmt->execute();
                set_flash('Registered ' . $brand . ' ' . $model . ' (' . $plate_number . ').');
            }
        }
        header('Location: admin.php?tab=cars');
        exit;
    }

    // 2. Update car (office, daily_rate, status)
    if ($action === 'update_car') {
        $car_id     = (int)($_POST['car_id'] ?? 0);
        $office_id  = (int)($_POST['office_id'] ?? 0);
        $daily_rate = (float)($_POST['daily_rate'] ?? 0);
        $status     = $_POST['status'] ?? '';

        if ($daily_rate > 0 && $office_id > 0 && in_array($status, ['Active', 'Rented', 'Out of service'], true)) {
            if ($status === 'Active') {
                $open = $conn->prepare("SELECT COUNT(*) AS cnt FROM reservations WHERE car_id = ? AND status = 'Picked Up'");
                $open->bind_param('i', $car_id);
                $open->execute();
                if ((int)$open->get_result()->fetch_assoc()['cnt'] > 0) {
                    set_flash('This car has an active Picked Up reservation. Use "Mark Returned" in the Reservations tab instead.', 'error');
                    header('Location: admin.php?tab=cars');
                    exit;
                }
            }
            $stmt = $conn->prepare("UPDATE cars SET office_id = ?, daily_rate = ?, status = ? WHERE id = ?");
            $stmt->bind_param('idsi', $office_id, $daily_rate, $status, $car_id);
            $stmt->execute();
            set_flash('Car #' . $car_id . ' updated.');
        } else {
            set_flash('Invalid car update values.', 'error');
        }
        header('Location: admin.php?tab=cars');
        exit;
    }

    // 3. Delete a car (only if it has no reservation history)
    if ($action === 'delete_car') {
        $car_id = (int)($_POST['car_id'] ?? 0);
        $hist = $conn->prepare("SELECT COUNT(*) AS cnt FROM reservations WHERE car_id = ?");
        $hist->bind_param('i', $car_id);
        $hist->execute();

        if ((int)$hist->get_result()->fetch_assoc()['cnt'] > 0) {
            set_flash('Cannot delete a car with reservation history. Set its status to "Out of service" instead to keep reports intact.', 'error');
        } else {
            $stmt = $conn->prepare("DELETE FROM cars WHERE id = ?");
            $stmt->bind_param('i', $car_id);
            $stmt->execute();
            set_flash('Car deleted.');
        }
        header('Location: admin.php?tab=cars');
        exit;
    }

    // 4. Categories CRUD
    if ($action === 'add_category') {
        $name = trim($_POST['category_name'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        if ($name === '') {
            set_flash('Category name is required.', 'error');
        } else {
            $chk = $conn->prepare("SELECT id FROM car_categories WHERE category_name = ?");
            $chk->bind_param('s', $name);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                set_flash('Category "' . $name . '" already exists.', 'error');
            } else {
                $stmt = $conn->prepare("INSERT INTO car_categories (category_name, description) VALUES (?, ?)");
                $stmt->bind_param('ss', $name, $desc);
                $stmt->execute();
                set_flash('Category "' . $name . '" added.');
            }
        }
        header('Location: admin.php?tab=categories');
        exit;
    }

    if ($action === 'update_category') {
        $cat_id = (int)($_POST['category_id'] ?? 0);
        $name   = trim($_POST['category_name'] ?? '');
        $desc   = trim($_POST['description'] ?? '');
        if ($cat_id > 0 && $name !== '') {
            $chk = $conn->prepare("SELECT id FROM car_categories WHERE category_name = ? AND id != ?");
            $chk->bind_param('si', $name, $cat_id);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                set_flash('Another category already uses that name.', 'error');
            } else {
                $stmt = $conn->prepare("UPDATE car_categories SET category_name = ?, description = ? WHERE id = ?");
                $stmt->bind_param('ssi', $name, $desc, $cat_id);
                $stmt->execute();
                set_flash('Category updated.');
            }
        }
        header('Location: admin.php?tab=categories');
        exit;
    }

    if ($action === 'delete_category') {
        $cat_id = (int)($_POST['category_id'] ?? 0);
        $used = $conn->prepare("SELECT COUNT(*) AS cnt FROM cars WHERE category_id = ?");
        $used->bind_param('i', $cat_id);
        $used->execute();
        if ((int)$used->get_result()->fetch_assoc()['cnt'] > 0) {
            set_flash('Cannot delete a category that still has cars assigned to it.', 'error');
        } else {
            $stmt = $conn->prepare("DELETE FROM car_categories WHERE id = ?");
            $stmt->bind_param('i', $cat_id);
            $stmt->execute();
            set_flash('Category deleted.');
        }
        header('Location: admin.php?tab=categories');
        exit;
    }

    // 5. Offices CRUD
    if ($action === 'add_office') {
        $office_name = trim($_POST['office_name'] ?? '');
        $country     = trim($_POST['country'] ?? '');
        $city        = trim($_POST['city'] ?? '');
        $address     = trim($_POST['address'] ?? '');
        $phone       = trim($_POST['phone'] ?? '');
        if ($office_name === '' || $country === '' || $city === '' || $address === '' || $phone === '') {
            set_flash('All office fields are required.', 'error');
        } else {
            $stmt = $conn->prepare("INSERT INTO offices (office_name, country, city, address, phone) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param('sssss', $office_name, $country, $city, $address, $phone);
            $stmt->execute();
            set_flash('Office "' . $office_name . '" added.');
        }
        header('Location: admin.php?tab=offices');
        exit;
    }

    if ($action === 'update_office') {
        $oid     = (int)($_POST['office_id'] ?? 0);
        $address = trim($_POST['address'] ?? '');
        $phone   = trim($_POST['phone'] ?? '');
        if ($oid > 0 && $address !== '' && $phone !== '') {
            $stmt = $conn->prepare("UPDATE offices SET address = ?, phone = ? WHERE id = ?");
            $stmt->bind_param('ssi', $address, $phone, $oid);
            $stmt->execute();
            set_flash('Office updated.');
        }
        header('Location: admin.php?tab=offices');
        exit;
    }

    if ($action === 'delete_office') {
        $oid = (int)($_POST['office_id'] ?? 0);
        $s1 = $conn->prepare("SELECT COUNT(*) AS c FROM cars WHERE office_id = ?");
        $s1->bind_param('i', $oid); $s1->execute(); $c1 = (int)$s1->get_result()->fetch_assoc()['c'];
        $s2 = $conn->prepare("SELECT COUNT(*) AS c FROM reservations WHERE pickup_office_id = ? OR return_office_id = ?");
        $s2->bind_param('ii', $oid, $oid); $s2->execute(); $c2 = (int)$s2->get_result()->fetch_assoc()['c'];
        $s3 = $conn->prepare("SELECT COUNT(*) AS c FROM users WHERE office_id = ?");
        $s3->bind_param('i', $oid); $s3->execute(); $c3 = (int)$s3->get_result()->fetch_assoc()['c'];
        if ($c1 + $c2 + $c3 > 0) {
            set_flash('Cannot delete an office that has cars, employees, or reservations linked to it.', 'error');
        } else {
            $stmt = $conn->prepare("DELETE FROM offices WHERE id = ?");
            $stmt->bind_param('i', $oid);
            $stmt->execute();
            set_flash('Office deleted.');
        }
        header('Location: admin.php?tab=offices');
        exit;
    }

    // 6. Employees CRUD
    if ($action === 'add_employee') {
        $office_id = (int)($_POST['office_id'] ?? 0);
        $full_name = trim($_POST['full_name'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $phone     = trim($_POST['phone'] ?? '');
        $password  = $_POST['password'] ?? '';

        if ($office_id <= 0 || $full_name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '') {
            set_flash('Please enter valid employee details and choose a branch office.', 'error');
        } elseif (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            set_flash('Employee password must be at least 8 characters with letters and numbers.', 'error');
        } else {
            $chk = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $chk->bind_param('s', $email);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                set_flash('That email is already registered.', 'error');
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare(
                    "INSERT INTO users (office_id, full_name, email, phone, address, driver_license, password, role)
                     VALUES (?, ?, ?, ?, 'Branch Staff', '', ?, 'employee')"
                );
                $stmt->bind_param('issss', $office_id, $full_name, $email, $phone, $hash);
                $stmt->execute();
                set_flash('Employee account created for ' . $full_name . '.');
            }
        }
        header('Location: admin.php?tab=employees');
        exit;
    }

    if ($action === 'update_employee_office') {
        $emp_id    = (int)($_POST['employee_id'] ?? 0);
        $office_id = (int)($_POST['office_id'] ?? 0);
        if ($emp_id > 0 && $office_id > 0) {
            $stmt = $conn->prepare("UPDATE users SET office_id = ? WHERE id = ? AND role = 'employee'");
            $stmt->bind_param('ii', $office_id, $emp_id);
            $stmt->execute();
            set_flash('Employee branch assignment updated.');
        }
        header('Location: admin.php?tab=employees');
        exit;
    }

    if ($action === 'delete_employee') {
        $emp_id = (int)($_POST['employee_id'] ?? 0);
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'employee'");
        $stmt->bind_param('i', $emp_id);
        $stmt->execute();
        set_flash('Employee account removed.');
        header('Location: admin.php?tab=employees');
        exit;
    }

    // 7. Pick up a reservation
    if ($action === 'pickup_reservation') {
        $res_id = (int)($_POST['reservation_id'] ?? 0);
        $conn->begin_transaction();
        try {
            $res = $conn->prepare("SELECT car_id FROM reservations WHERE id = ? AND status = 'Confirmed' FOR UPDATE");
            $res->bind_param('i', $res_id);
            $res->execute();
            $row = $res->get_result()->fetch_assoc();

            if ($row) {
                $u1 = $conn->prepare("UPDATE reservations SET status = 'Picked Up', picked_up_at = NOW() WHERE id = ?");
                $u1->bind_param('i', $res_id);
                $u1->execute();

                $u2 = $conn->prepare("UPDATE cars SET status = 'Rented' WHERE id = ?");
                $u2->bind_param('i', $row['car_id']);
                $u2->execute();

                $conn->commit();
                set_flash('Reservation #' . $res_id . ' marked as Picked Up (car status set to Rented).');
            } else {
                $conn->rollback();
            }
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('Pickup failed: ' . $ex->getMessage());
            set_flash('Could not mark reservation as Picked Up.', 'error');
        }
        header('Location: admin.php?tab=reservations');
        exit;
    }

    // 8. Return a reservation (also relocates car to return_office_id for one-way rentals)
    if ($action === 'return_reservation') {
        $res_id = (int)($_POST['reservation_id'] ?? 0);
        $conn->begin_transaction();
        try {
            $res = $conn->prepare("SELECT car_id, return_office_id FROM reservations WHERE id = ? AND status = 'Picked Up' FOR UPDATE");
            $res->bind_param('i', $res_id);
            $res->execute();
            $row = $res->get_result()->fetch_assoc();

            if ($row) {
                $u1 = $conn->prepare("UPDATE reservations SET status = 'Returned', returned_at = NOW() WHERE id = ?");
                $u1->bind_param('i', $res_id);
                $u1->execute();

                $u2 = $conn->prepare("UPDATE cars SET status = 'Active', office_id = ? WHERE id = ?");
                $u2->bind_param('ii', $row['return_office_id'], $row['car_id']);
                $u2->execute();

                $conn->commit();
                set_flash('Reservation #' . $res_id . ' marked as Returned (car is Active at return office).');
            } else {
                $conn->rollback();
            }
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('Return failed: ' . $ex->getMessage());
            set_flash('Could not mark reservation as Returned.', 'error');
        }
        header('Location: admin.php?tab=reservations');
        exit;
    }

    // 9. Cancel a reservation
    if ($action === 'cancel_reservation') {
        $res_id = (int)($_POST['reservation_id'] ?? 0);
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("UPDATE reservations SET status = 'Cancelled' WHERE id = ? AND status = 'Confirmed'");
            $stmt->bind_param('i', $res_id);
            $stmt->execute();

            if ($stmt->affected_rows > 0) {
                $refund = $conn->prepare("UPDATE payments SET status = 'Refunded' WHERE reservation_id = ? AND status = 'Paid'");
                $refund->bind_param('i', $res_id);
                $refund->execute();
                $conn->commit();
                set_flash('Reservation #' . $res_id . ' cancelled.');
            } else {
                $conn->rollback();
            }
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('Admin cancel failed: ' . $ex->getMessage());
            set_flash('Could not cancel reservation.', 'error');
        }
        header('Location: admin.php?tab=reservations');
        exit;
    }

    // 10. Update payment status
    if ($action === 'update_payment') {
        $payment_id = (int)($_POST['payment_id'] ?? 0);
        $new_status = $_POST['status'] ?? '';
        if (in_array($new_status, ['Paid', 'Refunded'], true)) {
            $today = date('Y-m-d');
            if ($new_status === 'Paid') {
                $stmt = $conn->prepare("UPDATE payments SET status = 'Paid', payment_date = ? WHERE id = ?");
                $stmt->bind_param('si', $today, $payment_id);
            } else {
                $stmt = $conn->prepare("UPDATE payments SET status = 'Refunded' WHERE id = ?");
                $stmt->bind_param('i', $payment_id);
            }
            $stmt->execute();
            set_flash('Payment #' . $payment_id . ' updated to ' . $new_status . '.');
        }
        header('Location: admin.php?tab=payments');
        exit;
    }
}

// Summary KPIs
$total_cars      = (int)$conn->query("SELECT COUNT(*) AS c FROM cars")->fetch_assoc()['c'];
$active_cars     = (int)$conn->query("SELECT COUNT(*) AS c FROM cars WHERE status = 'Active'")->fetch_assoc()['c'];
$rented_cars     = (int)$conn->query("SELECT COUNT(*) AS c FROM cars WHERE status = 'Rented'")->fetch_assoc()['c'];
$active_bookings = (int)$conn->query("SELECT COUNT(*) AS c FROM reservations WHERE status IN ('Confirmed', 'Picked Up')")->fetch_assoc()['c'];
$total_customers = (int)$conn->query("SELECT COUNT(*) AS c FROM users WHERE role = 'customer'")->fetch_assoc()['c'];
$total_employees = (int)$conn->query("SELECT COUNT(*) AS c FROM users WHERE role = 'employee'")->fetch_assoc()['c'];
$paid_revenue    = (float)$conn->query("SELECT COALESCE(SUM(amount), 0) AS s FROM payments WHERE status = 'Paid'")->fetch_assoc()['s'];

$offices    = $conn->query("SELECT * FROM offices ORDER BY country, city")->fetch_all(MYSQLI_ASSOC);
$categories = $conn->query("SELECT cat.*, COUNT(c.id) AS car_count FROM car_categories cat LEFT JOIN cars c ON c.category_id = cat.id GROUP BY cat.id ORDER BY cat.category_name")->fetch_all(MYSQLI_ASSOC);

// Common admin filter GET inputs
$f_search   = trim($_GET['search'] ?? '');
$f_status   = trim($_GET['status'] ?? '');
$f_office   = trim($_GET['office_id'] ?? '');
$f_category = trim($_GET['category_id'] ?? '');
$f_method   = trim($_GET['method'] ?? '');

// Load filtered data for active tab using universal run_filter_query()
if ($tab === 'cars') {
    $cars = run_filter_query(
        $conn,
        "SELECT c.*, cat.category_name, o.office_name, o.city, o.country
         FROM cars c
         JOIN car_categories cat ON cat.id = c.category_id
         JOIN offices o ON o.id = c.office_id
         WHERE 1=1",
        $_GET,
        [
            'search' => ['sql' => '(c.brand LIKE ? OR c.model LIKE ? OR c.plate_number LIKE ?)', 'types' => 'sss', 'params' => fn($v) => ["%$v%", "%$v%", "%$v%"]],
            'office_id' => ['sql' => 'c.office_id = ?', 'types' => 'i', 'valid' => fn($v) => ctype_digit($v), 'params' => fn($v) => [(int)$v]],
            'category_id' => ['sql' => 'c.category_id = ?', 'types' => 'i', 'valid' => fn($v) => ctype_digit($v), 'params' => fn($v) => [(int)$v]],
            'status' => ['sql' => 'c.status = ?', 'types' => 's'],
        ],
        'c.id DESC',
        ['c.id DESC']
    );
} elseif ($tab === 'employees') {
    $employees = $conn->query(
        "SELECT u.id, u.office_id, u.full_name, u.email, u.phone, u.created_at, o.office_name, o.city
         FROM users u
         LEFT JOIN offices o ON o.id = u.office_id
         WHERE u.role = 'employee'
         ORDER BY u.id DESC"
    )->fetch_all(MYSQLI_ASSOC);
} elseif ($tab === 'reservations') {
    $reservations = run_filter_query(
        $conn,
        "SELECT r.*, u.full_name, u.phone, c.brand, c.model, c.plate_number,
                po.office_name AS pickup_office, ro.office_name AS return_office, p.status AS payment_status
         FROM reservations r
         JOIN users u ON u.id = r.user_id
         JOIN cars c ON c.id = r.car_id
         JOIN offices po ON po.id = r.pickup_office_id
         JOIN offices ro ON ro.id = r.return_office_id
         LEFT JOIN payments p ON p.reservation_id = r.id
         WHERE 1=1",
        $_GET,
        [
            'search' => ['sql' => '(u.full_name LIKE ? OR c.plate_number LIKE ? OR c.model LIKE ?)', 'types' => 'sss', 'params' => fn($v) => ["%$v%", "%$v%", "%$v%"]],
            'office_id' => ['sql' => '(r.pickup_office_id = ? OR r.return_office_id = ?)', 'types' => 'ii', 'valid' => fn($v) => ctype_digit($v), 'params' => fn($v) => [(int)$v, (int)$v]],
            'status' => ['sql' => 'r.status = ?', 'types' => 's'],
        ],
        'r.created_at DESC',
        ['r.created_at DESC']
    );
} elseif ($tab === 'payments') {
    $payments = run_filter_query(
        $conn,
        "SELECT p.*, r.start_date, r.end_date, u.full_name, c.brand, c.model, c.plate_number
         FROM payments p
         JOIN reservations r ON r.id = p.reservation_id
         JOIN users u ON u.id = r.user_id
         JOIN cars c ON c.id = r.car_id
         WHERE 1=1",
        $_GET,
        [
            'search' => ['sql' => '(u.full_name LIKE ? OR c.plate_number LIKE ?)', 'types' => 'ss', 'params' => fn($v) => ["%$v%", "%$v%"]],
            'status' => ['sql' => 'p.status = ?', 'types' => 's'],
            'method' => ['sql' => 'p.payment_method = ?', 'types' => 's'],
        ],
        'p.payment_date DESC, p.id DESC',
        ['p.payment_date DESC, p.id DESC']
    );
} elseif ($tab === 'customers') {
    $customers = run_filter_query(
        $conn,
        "SELECT u.id, u.full_name, u.email, u.phone, u.address, u.driver_license, u.created_at,
                (SELECT COUNT(*) FROM reservations r WHERE r.user_id = u.id) AS total_bookings
         FROM users u
         WHERE u.role = 'customer'",
        $_GET,
        [
            'search' => ['sql' => '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.driver_license LIKE ?)', 'types' => 'ssss', 'params' => fn($v) => ["%$v%", "%$v%", "%$v%", "%$v%"]],
        ],
        'u.created_at DESC',
        ['u.created_at DESC']
    );
}

require 'header.php';
?>

<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
    <div>
        <h1>Admin Panel</h1>
        <p class="muted">Full control over fleet, categories, offices, branch employees, reservations, payments, and customers.</p>
    </div>
    <div class="filter-actions">
        <a href="employee.php" class="btn btn-secondary">Employee Desk View</a>
        <a href="reports.php" class="btn">Open All 4 Reports</a>
    </div>
</div>

<!-- Quick Stats -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Fleet (Active / Rented / Total)</div>
        <div class="stat-value"><?= $active_cars ?> / <?= $rented_cars ?> / <?= $total_cars ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Active &amp; Upcoming Bookings</div>
        <div class="stat-value"><?= $active_bookings ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Customers / Staff</div>
        <div class="stat-value"><?= $total_customers ?> / <?= $total_employees ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Paid Revenue</div>
        <div class="stat-value"><?= number_format($paid_revenue, 0) ?> EGP</div>
    </div>
</div>

<!-- Navigation Tabs -->
<div class="tabs">
    <a href="admin.php?tab=cars" class="tab-link <?= $tab === 'cars' ? 'active' : '' ?>">Cars (<?= $total_cars ?>)</a>
    <a href="admin.php?tab=categories" class="tab-link <?= $tab === 'categories' ? 'active' : '' ?>">Categories (<?= count($categories) ?>)</a>
    <a href="admin.php?tab=offices" class="tab-link <?= $tab === 'offices' ? 'active' : '' ?>">Offices (<?= count($offices) ?>)</a>
    <a href="admin.php?tab=employees" class="tab-link <?= $tab === 'employees' ? 'active' : '' ?>">Employees (<?= $total_employees ?>)</a>
    <a href="admin.php?tab=reservations" class="tab-link <?= $tab === 'reservations' ? 'active' : '' ?>">Reservations</a>
    <a href="admin.php?tab=payments" class="tab-link <?= $tab === 'payments' ? 'active' : '' ?>">Payments</a>
    <a href="admin.php?tab=customers" class="tab-link <?= $tab === 'customers' ? 'active' : '' ?>">Customers (<?= $total_customers ?>)</a>
</div>

<?php if ($tab === 'cars'): ?>
    <!-- Register New Car -->
    <div class="card">
        <h2 style="margin-bottom: 14px; font-size: 1.15rem;">Register a New Car</h2>
        <form method="POST" action="admin.php?tab=cars" class="filter-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_car">

            <div class="form-group">
                <label>Office</label>
                <select name="office_id" required>
                    <?php foreach ($offices as $off): ?>
                        <option value="<?= $off['id'] ?>"><?= e($off['office_name'] . ' (' . $off['city'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Category</label>
                <select name="category_id" required>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat['id'] ?>"><?= e($cat['category_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label>Brand</label><input type="text" name="brand" required maxlength="50" placeholder="Toyota"></div>
            <div class="form-group"><label>Model</label><input type="text" name="model" required maxlength="60" placeholder="Camry"></div>
            <div class="form-group"><label>Year</label><input type="number" name="year" required value="<?= date('Y') ?>" min="1990" max="2030"></div>
            <div class="form-group">
                <label>Transmission</label>
                <select name="transmission"><option value="Automatic">Automatic</option><option value="Manual">Manual</option></select>
            </div>
            <div class="form-group">
                <label>Fuel Type</label>
                <select name="fuel_type"><option value="Petrol">Petrol</option><option value="Diesel">Diesel</option><option value="Hybrid">Hybrid</option><option value="Electric">Electric</option></select>
            </div>
            <div class="form-group"><label>Seats</label><input type="number" name="seats" required value="5" min="2" max="15"></div>
            <div class="form-group"><label>Color</label><input type="text" name="color" required maxlength="30" value="White"></div>
            <div class="form-group"><label>Daily Rate (EGP)</label><input type="number" name="daily_rate" required min="1" step="50" placeholder="900"></div>
            <div class="form-group"><label>Plate ID</label><input type="text" name="plate_number" required maxlength="30" placeholder="ALX-999"></div>
            <div class="form-group">
                <label>Status</label>
                <select name="status"><option value="Active">Active</option><option value="Rented">Rented</option><option value="Out of service">Out of service</option></select>
            </div>
            <div class="form-group"><button type="submit" class="btn" style="width: 100%;">Register Car</button></div>
        </form>
    </div>

    <!-- Admin Car Search & Filter -->
    <form method="GET" action="admin.php" class="card filter-grid">
        <input type="hidden" name="tab" value="cars">
        <div class="form-group"><label>Search Brand / Model / Plate</label><input type="text" name="search" value="<?= e($f_search) ?>" placeholder="e.g. Corolla, CAI-404"></div>
        <div class="form-group">
            <label>Office</label>
            <select name="office_id">
                <option value="">All Offices</option>
                <?php foreach ($offices as $off): ?>
                    <option value="<?= $off['id'] ?>" <?= (string)$off['id'] === $f_office ? 'selected' : '' ?>><?= e($off['office_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Category</label>
            <select name="category_id">
                <option value="">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat['id'] ?>" <?= (string)$cat['id'] === $f_category ? 'selected' : '' ?>><?= e($cat['category_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Status</label>
            <select name="status">
                <option value="">All Statuses</option>
                <?php foreach (['Active', 'Rented', 'Out of service'] as $st): ?>
                    <option value="<?= $st ?>" <?= $f_status === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group filter-actions">
            <button type="submit" class="btn">Filter</button>
            <a href="admin.php?tab=cars" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <!-- Cars Table -->
    <div class="card table-wrap">
        <table>
            <thead>
                <tr><th>Car</th><th>Plate ID</th><th>Specs</th><th>Status</th><th>Update Office / Rate / Status &amp; Delete</th></tr>
            </thead>
            <tbody>
                <?php foreach ($cars as $car): ?>
                    <?php $badge = strtolower(str_replace(' ', '-', $car['status'])); ?>
                    <tr>
                        <td>
                            <strong><?= e($car['brand'] . ' ' . $car['model']) ?></strong><br>
                            <span class="muted"><?= e($car['year']) ?> &middot; <?= e($car['category_name']) ?> &middot; <?= e($car['color']) ?></span>
                        </td>
                        <td><?= e($car['plate_number']) ?></td>
                        <td><?= e($car['transmission']) ?>, <?= e($car['fuel_type']) ?>, <?= e($car['seats']) ?> seats</td>
                        <td><span class="badge badge-<?= e($badge) ?>"><?= e($car['status']) ?></span></td>
                        <td>
                            <div class="filter-actions" style="align-items: center;">
                                <form method="POST" action="admin.php?tab=cars" style="display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_car">
                                    <input type="hidden" name="car_id" value="<?= $car['id'] ?>">
                                    <select name="office_id" style="width: auto; padding: 5px 8px; font-size: 0.83rem;">
                                        <?php foreach ($offices as $off): ?>
                                            <option value="<?= $off['id'] ?>" <?= (int)$car['office_id'] === (int)$off['id'] ? 'selected' : '' ?>><?= e($off['city']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="number" name="daily_rate" value="<?= e($car['daily_rate']) ?>" min="1" step="50" style="width: 88px; padding: 5px 8px; font-size: 0.83rem;">
                                    <select name="status" style="width: auto; padding: 5px 8px; font-size: 0.83rem;">
                                        <?php foreach (['Active', 'Rented', 'Out of service'] as $st): ?>
                                            <option value="<?= $st ?>" <?= $car['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-secondary btn-sm">Save</button>
                                </form>
                                <form method="POST" action="admin.php?tab=cars" onsubmit="return confirm('Delete this car?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_car">
                                    <input type="hidden" name="car_id" value="<?= $car['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'categories'): ?>
    <div class="card">
        <h2 style="margin-bottom: 14px; font-size: 1.15rem;">Add Car Category</h2>
        <form method="POST" action="admin.php?tab=categories" class="filter-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_category">
            <div class="form-group"><label>Category Name</label><input type="text" name="category_name" required maxlength="50" placeholder="e.g. Convertible"></div>
            <div class="form-group"><label>Description</label><input type="text" name="description" maxlength="200" placeholder="Short description"></div>
            <div class="form-group"><button type="submit" class="btn">Add Category</button></div>
        </form>
    </div>

    <div class="card table-wrap">
        <table>
            <thead><tr><th>#</th><th>Cars</th><th>Update Name / Description</th><th>Delete</th></tr></thead>
            <tbody>
                <?php foreach ($categories as $cat): ?>
                    <tr>
                        <td><?= $cat['id'] ?></td>
                        <td><?= $cat['car_count'] ?></td>
                        <td>
                            <form method="POST" action="admin.php?tab=categories" style="display: flex; gap: 8px; flex-wrap: wrap;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_category">
                                <input type="hidden" name="category_id" value="<?= $cat['id'] ?>">
                                <input type="text" name="category_name" required value="<?= e($cat['category_name']) ?>" style="width: 150px; padding: 6px 8px;">
                                <input type="text" name="description" value="<?= e($cat['description']) ?>" style="flex: 1; min-width: 220px; padding: 6px 8px;">
                                <button type="submit" class="btn btn-secondary btn-sm">Save</button>
                            </form>
                        </td>
                        <td>
                            <form method="POST" action="admin.php?tab=categories" onsubmit="return confirm('Delete this category?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_category">
                                <input type="hidden" name="category_id" value="<?= $cat['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'offices'): ?>
    <div class="card">
        <h2 style="margin-bottom: 14px; font-size: 1.15rem;">Add Office Location</h2>
        <form method="POST" action="admin.php?tab=offices" class="filter-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_office">
            <div class="form-group"><label>Office Name</label><input type="text" name="office_name" required maxlength="100" placeholder="Riyadh Airport Branch"></div>
            <div class="form-group"><label>Country</label><input type="text" name="country" required maxlength="60" placeholder="Saudi Arabia"></div>
            <div class="form-group"><label>City</label><input type="text" name="city" required maxlength="60" placeholder="Riyadh"></div>
            <div class="form-group"><label>Address</label><input type="text" name="address" required maxlength="200" placeholder="Terminal 1"></div>
            <div class="form-group"><label>Phone</label><input type="text" name="phone" required maxlength="30" placeholder="+966-11-555-0505"></div>
            <div class="form-group"><button type="submit" class="btn">Add Office</button></div>
        </form>
    </div>

    <div class="card table-wrap">
        <table>
            <thead><tr><th>#</th><th>Office &amp; Location</th><th>Update Address &amp; Phone</th><th>Delete</th></tr></thead>
            <tbody>
                <?php foreach ($offices as $off): ?>
                    <tr>
                        <td><?= $off['id'] ?></td>
                        <td>
                            <strong><?= e($off['office_name']) ?></strong><br>
                            <span class="muted"><?= e($off['city'] . ', ' . $off['country']) ?></span>
                        </td>
                        <td>
                            <form method="POST" action="admin.php?tab=offices" style="display: flex; gap: 8px; flex-wrap: wrap;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_office">
                                <input type="hidden" name="office_id" value="<?= $off['id'] ?>">
                                <input type="text" name="address" required value="<?= e($off['address']) ?>" style="flex: 1; min-width: 200px; padding: 6px 8px;">
                                <input type="text" name="phone" required value="<?= e($off['phone']) ?>" style="width: 150px; padding: 6px 8px;">
                                <button type="submit" class="btn btn-secondary btn-sm">Save</button>
                            </form>
                        </td>
                        <td>
                            <form method="POST" action="admin.php?tab=offices" onsubmit="return confirm('Delete this office?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_office">
                                <input type="hidden" name="office_id" value="<?= $off['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'employees'): ?>
    <div class="card">
        <h2 style="margin-bottom: 14px; font-size: 1.15rem;">Add Branch Employee</h2>
        <form method="POST" action="admin.php?tab=employees" class="filter-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_employee">
            <div class="form-group"><label>Full Name</label><input type="text" name="full_name" required maxlength="100" placeholder="Kareem Nabil"></div>
            <div class="form-group"><label>Email</label><input type="email" name="email" required maxlength="120" placeholder="staff@example.com"></div>
            <div class="form-group"><label>Phone</label><input type="text" name="phone" required maxlength="30" placeholder="01055530003"></div>
            <div class="form-group">
                <label>Assigned Office</label>
                <select name="office_id" required>
                    <?php foreach ($offices as $off): ?>
                        <option value="<?= $off['id'] ?>"><?= e($off['office_name'] . ' (' . $off['city'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label>Password (8+ alphanumeric)</label><input type="password" name="password" required minlength="8" placeholder="Staff1234"></div>
            <div class="form-group"><button type="submit" class="btn">Create Employee</button></div>
        </form>
    </div>

    <div class="card table-wrap">
        <?php if (empty($employees)): ?>
            <p class="muted">No employees registered yet.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>#</th><th>Employee</th><th>Email &amp; Phone</th><th>Assigned Office</th><th>Remove</th></tr></thead>
                <tbody>
                    <?php foreach ($employees as $emp): ?>
                        <tr>
                            <td><?= $emp['id'] ?></td>
                            <td><strong><?= e($emp['full_name']) ?></strong></td>
                            <td><?= e($emp['email']) ?><br><span class="muted"><?= e($emp['phone']) ?></span></td>
                            <td>
                                <form method="POST" action="admin.php?tab=employees" style="display: flex; gap: 6px;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_employee_office">
                                    <input type="hidden" name="employee_id" value="<?= $emp['id'] ?>">
                                    <select name="office_id" style="width: auto; padding: 5px 8px; font-size: 0.85rem;">
                                        <?php foreach ($offices as $off): ?>
                                            <option value="<?= $off['id'] ?>" <?= (int)$emp['office_id'] === (int)$off['id'] ? 'selected' : '' ?>>
                                                <?= e($off['office_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-secondary btn-sm">Reassign</button>
                                </form>
                            </td>
                            <td>
                                <form method="POST" action="admin.php?tab=employees" onsubmit="return confirm('Remove this employee?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_employee">
                                    <input type="hidden" name="employee_id" value="<?= $emp['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

<?php elseif ($tab === 'reservations'): ?>
    <form method="GET" action="admin.php" class="card filter-grid">
        <input type="hidden" name="tab" value="reservations">
        <div class="form-group"><label>Search Customer / Car / Plate</label><input type="text" name="search" value="<?= e($f_search) ?>" placeholder="e.g. Ahmed, ALX-202"></div>
        <div class="form-group">
            <label>Office</label>
            <select name="office_id">
                <option value="">All Offices</option>
                <?php foreach ($offices as $off): ?>
                    <option value="<?= $off['id'] ?>" <?= (string)$off['id'] === $f_office ? 'selected' : '' ?>><?= e($off['office_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Status</label>
            <select name="status">
                <option value="">All Statuses</option>
                <?php foreach (['Confirmed', 'Picked Up', 'Returned', 'Cancelled'] as $st): ?>
                    <option value="<?= $st ?>" <?= $f_status === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group filter-actions">
            <button type="submit" class="btn">Filter</button>
            <a href="admin.php?tab=reservations" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="card table-wrap">
        <?php if (empty($reservations)): ?>
            <p class="muted">No reservations matched.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr><th>#</th><th>Customer</th><th>Car</th><th>Pickup &rarr; Return Office</th><th>Dates &amp; Total</th><th>Status</th><th>Payment</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($reservations as $res): ?>
                        <?php $res_badge = strtolower(str_replace(' ', '-', $res['status'])); $pay_status = $res['payment_status'] ?? 'Pending'; ?>
                        <tr>
                            <td><?= $res['id'] ?></td>
                            <td><strong><?= e($res['full_name']) ?></strong><br><span class="muted"><?= e($res['phone']) ?></span></td>
                            <td><strong><?= e($res['brand'] . ' ' . $res['model']) ?></strong><br><span class="muted"><?= e($res['plate_number']) ?></span></td>
                            <td>
                                <?= e($res['pickup_office']) ?>
                                <?php if ($res['pickup_office_id'] !== $res['return_office_id']): ?>
                                    <br><span class="muted">&rarr; <?= e($res['return_office']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($res['start_date']) ?> to <?= e($res['end_date']) ?><br><strong><?= number_format((float)$res['total_cost'], 2) ?> EGP</strong></td>
                            <td><span class="badge badge-<?= e($res_badge) ?>"><?= e($res['status']) ?></span></td>
                            <td><span class="badge badge-<?= strtolower($pay_status) ?>"><?= e($pay_status) ?></span></td>
                            <td>
                                <div class="filter-actions">
                                    <?php if ($res['status'] === 'Confirmed'): ?>
                                        <form method="POST" action="admin.php?tab=reservations"><?= csrf_field() ?><input type="hidden" name="action" value="pickup_reservation"><input type="hidden" name="reservation_id" value="<?= $res['id'] ?>"><button type="submit" class="btn btn-success btn-sm">Pick Up</button></form>
                                        <form method="POST" action="admin.php?tab=reservations" onsubmit="return confirm('Cancel this reservation?');"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_reservation"><input type="hidden" name="reservation_id" value="<?= $res['id'] ?>"><button type="submit" class="btn btn-danger btn-sm">Cancel</button></form>
                                    <?php elseif ($res['status'] === 'Picked Up'): ?>
                                        <form method="POST" action="admin.php?tab=reservations"><?= csrf_field() ?><input type="hidden" name="action" value="return_reservation"><input type="hidden" name="reservation_id" value="<?= $res['id'] ?>"><button type="submit" class="btn btn-sm">Mark Returned</button></form>
                                    <?php else: ?>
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

<?php elseif ($tab === 'payments'): ?>
    <form method="GET" action="admin.php" class="card filter-grid">
        <input type="hidden" name="tab" value="payments">
        <div class="form-group"><label>Search Customer / Plate</label><input type="text" name="search" value="<?= e($f_search) ?>" placeholder="e.g. Sara, CAI-606"></div>
        <div class="form-group">
            <label>Payment Status</label>
            <select name="status">
                <option value="">All Statuses</option>
                <?php foreach (['Pending', 'Paid', 'Refunded'] as $st): ?>
                    <option value="<?= $st ?>" <?= $f_status === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Method</label>
            <select name="method">
                <option value="">All Methods</option>
                <?php foreach (['Cash', 'Credit Card', 'Online'] as $m): ?>
                    <option value="<?= $m ?>" <?= $f_method === $m ? 'selected' : '' ?>><?= $m ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group filter-actions">
            <button type="submit" class="btn">Filter</button>
            <a href="admin.php?tab=payments" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="card table-wrap">
        <?php if (empty($payments)): ?>
            <p class="muted">No payment records matched.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>#</th><th>Res.</th><th>Customer</th><th>Car</th><th>Date</th><th>Method</th><th>Amount</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($payments as $pay): ?>
                        <tr>
                            <td><?= $pay['id'] ?></td>
                            <td>#<?= $pay['reservation_id'] ?></td>
                            <td><?= e($pay['full_name']) ?></td>
                            <td><?= e($pay['brand'] . ' ' . $pay['model']) ?> (<?= e($pay['plate_number']) ?>)</td>
                            <td><?= e($pay['payment_date']) ?></td>
                            <td><?= e($pay['payment_method']) ?></td>
                            <td><strong><?= number_format((float)$pay['amount'], 2) ?> EGP</strong></td>
                            <td><span class="badge badge-<?= strtolower($pay['status']) ?>"><?= e($pay['status']) ?></span></td>
                            <td>
                                <?php if ($pay['status'] === 'Pending'): ?>
                                    <form method="POST" action="admin.php?tab=payments"><?= csrf_field() ?><input type="hidden" name="action" value="update_payment"><input type="hidden" name="payment_id" value="<?= $pay['id'] ?>"><input type="hidden" name="status" value="Paid"><button type="submit" class="btn btn-success btn-sm">Mark Paid</button></form>
                                <?php elseif ($pay['status'] === 'Paid'): ?>
                                    <form method="POST" action="admin.php?tab=payments" onsubmit="return confirm('Mark this payment as refunded?');"><?= csrf_field() ?><input type="hidden" name="action" value="update_payment"><input type="hidden" name="payment_id" value="<?= $pay['id'] ?>"><input type="hidden" name="status" value="Refunded"><button type="submit" class="btn btn-secondary btn-sm">Refund</button></form>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

<?php else: ?>
    <form method="GET" action="admin.php" class="card filter-grid">
        <input type="hidden" name="tab" value="customers">
        <div class="form-group"><label>Search Name / Email / Phone / License</label><input type="text" name="search" value="<?= e($f_search) ?>" placeholder="e.g. Ahmed, EG-DL"></div>
        <div class="form-group filter-actions">
            <button type="submit" class="btn">Filter</button>
            <a href="admin.php?tab=customers" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="card table-wrap">
        <?php if (empty($customers)): ?>
            <p class="muted">No customers matched.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>#</th><th>Full Name</th><th>Email &amp; Phone</th><th>Address</th><th>Driver License</th><th>Bookings</th><th>Report</th></tr></thead>
                <tbody>
                    <?php foreach ($customers as $cust): ?>
                        <tr>
                            <td><?= $cust['id'] ?></td>
                            <td><strong><?= e($cust['full_name']) ?></strong></td>
                            <td><?= e($cust['email']) ?><br><span class="muted"><?= e($cust['phone']) ?></span></td>
                            <td><?= e($cust['address']) ?></td>
                            <td><?= e($cust['driver_license']) ?></td>
                            <td><?= $cust['total_bookings'] ?></td>
                            <td><a href="reports.php?report=customer&amp;customer_id=<?= $cust['id'] ?>" class="btn btn-secondary btn-sm">View Report</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require 'footer.php'; ?>
