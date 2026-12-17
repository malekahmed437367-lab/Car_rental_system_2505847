<?php
require 'db.php';
$page_title = 'Browse Cars - DriveSmart';

// Read filter inputs from query string
$search       = trim($_GET['search'] ?? '');
$country      = trim($_GET['country'] ?? '');
$office_id    = trim($_GET['office_id'] ?? '');
$category_id  = trim($_GET['category_id'] ?? '');
$transmission = trim($_GET['transmission'] ?? '');
$fuel_type    = trim($_GET['fuel_type'] ?? '');
$year         = trim($_GET['year'] ?? '');
$seats        = trim($_GET['seats'] ?? '');
$color        = trim($_GET['color'] ?? '');
$min_price    = trim($_GET['min_price'] ?? '');
$max_price    = trim($_GET['max_price'] ?? '');
$start_date   = trim($_GET['start_date'] ?? '');
$end_date     = trim($_GET['end_date'] ?? '');

// Validate date range if both dates are entered
$date_error = '';
$has_valid_dates = false;
if ($start_date !== '' && $end_date !== '') {
    if (!is_valid_date($start_date) || !is_valid_date($end_date)) {
        $date_error = 'Please enter valid calendar dates.';
    } elseif ($end_date <= $start_date) {
        $date_error = 'Return date must be after the pickup date.';
    } else {
        $has_valid_dates = true;
    }
}

// Universal filter rules: every non-empty user input automatically gets added to the prepared query
$filter_rules = [
    'search' => [
        'sql'    => '(c.brand LIKE ? OR c.model LIKE ?)',
        'types'  => 'ss',
        'params' => fn($v) => ['%' . $v . '%', '%' . $v . '%'],
    ],
    'country' => [
        'sql'   => 'o.country = ?',
        'types' => 's',
    ],
    'office_id' => [
        'sql'    => 'c.office_id = ?',
        'types'  => 'i',
        'valid'  => fn($v) => ctype_digit($v),
        'params' => fn($v) => [(int)$v],
    ],
    'category_id' => [
        'sql'    => 'c.category_id = ?',
        'types'  => 'i',
        'valid'  => fn($v) => ctype_digit($v),
        'params' => fn($v) => [(int)$v],
    ],
    'transmission' => [
        'sql'   => 'c.transmission = ?',
        'types' => 's',
    ],
    'fuel_type' => [
        'sql'   => 'c.fuel_type = ?',
        'types' => 's',
    ],
    'year' => [
        'sql'    => 'c.year = ?',
        'types'  => 'i',
        'valid'  => fn($v) => ctype_digit($v),
        'params' => fn($v) => [(int)$v],
    ],
    'seats' => [
        'sql'    => 'c.seats >= ?',
        'types'  => 'i',
        'valid'  => fn($v) => ctype_digit($v),
        'params' => fn($v) => [(int)$v],
    ],
    'color' => [
        'sql'   => 'c.color = ?',
        'types' => 's',
    ],
    'min_price' => [
        'sql'    => 'c.daily_rate >= ?',
        'types'  => 'd',
        'valid'  => fn($v) => is_numeric($v),
        'params' => fn($v) => [(float)$v],
    ],
    'max_price' => [
        'sql'    => 'c.daily_rate <= ?',
        'types'  => 'd',
        'valid'  => fn($v) => is_numeric($v),
        'params' => fn($v) => [(float)$v],
    ],
    'start_date' => [
        'sql'    => "c.id NOT IN (
                        SELECT car_id FROM reservations
                        WHERE status IN ('Confirmed', 'Picked Up')
                          AND start_date <= ? AND end_date >= ?
                     )",
        'types'  => 'ss',
        'valid'  => fn($v, $in) => is_valid_date($v) && is_valid_date(trim($in['end_date'] ?? '')) && trim($in['end_date']) > $v,
        'params' => fn($v, $in) => [trim($in['end_date']), $v],
    ],
];

$base_status = $has_valid_dates ? "c.status != 'Out of service'" : "c.status = 'Active'";
$base_sql = "SELECT c.*, cat.category_name, o.office_name, o.city, o.country
             FROM cars c
             JOIN car_categories cat ON cat.id = c.category_id
             JOIN offices o ON o.id = c.office_id
             WHERE $base_status";

$cars = run_filter_query($conn, $base_sql, $_GET, $filter_rules, 'c.daily_rate ASC', ['c.daily_rate ASC', 'c.daily_rate DESC', 'c.year DESC']);

// Dropdown options from normalized tables
$countries  = $conn->query("SELECT DISTINCT country FROM offices ORDER BY country")->fetch_all(MYSQLI_ASSOC);
$offices    = $conn->query("SELECT id, office_name, city, country FROM offices ORDER BY country, city")->fetch_all(MYSQLI_ASSOC);
$categories = $conn->query("SELECT id, category_name FROM car_categories ORDER BY category_name")->fetch_all(MYSQLI_ASSOC);
$years      = $conn->query("SELECT DISTINCT year FROM cars ORDER BY year DESC")->fetch_all(MYSQLI_ASSOC);
$colors     = $conn->query("SELECT DISTINCT color FROM cars ORDER BY color")->fetch_all(MYSQLI_ASSOC);

require 'header.php';
?>

<div class="page-header">
    <h1>Find Your Car Anywhere in the World</h1>
    <p class="muted">Search available cars across our global offices by any specification, price range, or rental dates.</p>
</div>

<form method="GET" action="index.php" class="card filter-grid">
    <div class="form-group">
        <label>Brand / Model</label>
        <input type="text" name="search" placeholder="e.g. Toyota, Tesla" value="<?= e($search) ?>">
    </div>

    <div class="form-group">
        <label>Country</label>
        <select name="country">
            <option value="">All Countries</option>
            <?php foreach ($countries as $row): ?>
                <option value="<?= e($row['country']) ?>" <?= $country === $row['country'] ? 'selected' : '' ?>>
                    <?= e($row['country']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label>Office / Branch</label>
        <select name="office_id">
            <option value="">All Offices</option>
            <?php foreach ($offices as $off): ?>
                <option value="<?= $off['id'] ?>" <?= (string)$off['id'] === $office_id ? 'selected' : '' ?>>
                    <?= e($off['office_name'] . ' (' . $off['city'] . ')') ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label>Category</label>
        <select name="category_id">
            <option value="">All Categories</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= $cat['id'] ?>" <?= (string)$cat['id'] === $category_id ? 'selected' : '' ?>>
                    <?= e($cat['category_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label>Transmission</label>
        <select name="transmission">
            <option value="">Any</option>
            <option value="Automatic" <?= $transmission === 'Automatic' ? 'selected' : '' ?>>Automatic</option>
            <option value="Manual" <?= $transmission === 'Manual' ? 'selected' : '' ?>>Manual</option>
        </select>
    </div>

    <div class="form-group">
        <label>Fuel Type</label>
        <select name="fuel_type">
            <option value="">Any</option>
            <?php foreach (['Petrol', 'Diesel', 'Hybrid', 'Electric'] as $ft): ?>
                <option value="<?= $ft ?>" <?= $fuel_type === $ft ? 'selected' : '' ?>><?= $ft ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label>Model Year</label>
        <select name="year">
            <option value="">Any Year</option>
            <?php foreach ($years as $row): ?>
                <option value="<?= $row['year'] ?>" <?= (string)$row['year'] === $year ? 'selected' : '' ?>>
                    <?= e($row['year']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label>Min Seats</label>
        <select name="seats">
            <option value="">Any</option>
            <option value="5" <?= $seats === '5' ? 'selected' : '' ?>>5+ Seats</option>
            <option value="7" <?= $seats === '7' ? 'selected' : '' ?>>7+ Seats</option>
        </select>
    </div>

    <div class="form-group">
        <label>Color</label>
        <select name="color">
            <option value="">Any Color</option>
            <?php foreach ($colors as $row): ?>
                <option value="<?= e($row['color']) ?>" <?= $color === $row['color'] ? 'selected' : '' ?>>
                    <?= e($row['color']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label>Min Price (EGP/day)</label>
        <input type="number" name="min_price" min="0" step="50" placeholder="e.g. 500" value="<?= e($min_price) ?>">
    </div>

    <div class="form-group">
        <label>Max Price (EGP/day)</label>
        <input type="number" name="max_price" min="0" step="50" placeholder="e.g. 2500" value="<?= e($max_price) ?>">
    </div>

    <div class="form-group">
        <label>Pickup Date</label>
        <input type="date" id="filter_start" name="start_date" min="<?= date('Y-m-d') ?>" value="<?= e($start_date) ?>">
    </div>

    <div class="form-group">
        <label>Return Date</label>
        <input type="date" id="filter_end" name="end_date" min="<?= is_valid_date($start_date) ? e(date('Y-m-d', strtotime($start_date . ' +1 day'))) : date('Y-m-d', strtotime('+1 day')) ?>" value="<?= e($end_date) ?>">
    </div>

    <div class="form-group filter-actions">
        <button type="submit" class="btn">Filter</button>
        <a href="index.php" class="btn btn-secondary">Reset</a>
    </div>
</form>

<?php if ($date_error !== ''): ?>
    <div class="alert alert-error"><?= e($date_error) ?></div>
<?php endif; ?>

<p class="muted" style="margin-bottom: 14px;">Showing <?= count($cars) ?> available car(s)</p>

<?php if (empty($cars)): ?>
    <div class="card">
        <p>No cars matched your filters. Try clearing some filters or picking different dates.</p>
    </div>
<?php else: ?>
    <div class="car-grid">
        <?php foreach ($cars as $car): ?>
            <?php
            $reserve_url = 'reserve.php?car_id=' . $car['id'];
            if ($has_valid_dates) {
                $reserve_url .= '&start_date=' . urlencode($start_date) . '&end_date=' . urlencode($end_date);
            }
            ?>
            <div class="car-card">
                <div>
                    <div class="car-top">
                        <div>
                            <div class="car-title"><?= e($car['brand'] . ' ' . $car['model']) ?></div>
                            <div class="muted"><?= e($car['year']) ?> &middot; <?= e($car['color']) ?> &middot; <?= e($car['plate_number']) ?></div>
                            <div class="muted"><?= e($car['office_name'] . ' — ' . $car['city'] . ', ' . $car['country']) ?></div>
                        </div>
                        <div class="car-price"><?= number_format((float)$car['daily_rate'], 0) ?> EGP<span class="muted">/day</span></div>
                    </div>

                    <div class="car-specs">
                        <span class="tag"><?= e($car['category_name']) ?></span>
                        <span class="tag"><?= e($car['transmission']) ?></span>
                        <span class="tag"><?= e($car['fuel_type']) ?></span>
                        <span class="tag"><?= e($car['seats']) ?> Seats</span>
                    </div>
                </div>

                <a href="<?= e($reserve_url) ?>" class="btn">View Details &amp; Book</a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script>
const filterStart = document.getElementById('filter_start');
const filterEnd = document.getElementById('filter_end');

filterStart.addEventListener('change', () => {
    if (!filterStart.value) return;
    const parts = filterStart.value.split('-').map(Number);
    const nextDay = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2] + 1)).toISOString().slice(0, 10);
    filterEnd.min = nextDay;
    if (filterEnd.value && filterEnd.value <= filterStart.value) {
        filterEnd.value = nextDay;
    }
});
</script>

<?php require 'footer.php'; ?>
