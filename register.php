<?php
require 'db.php';
$page_title = 'Register - DriveSmart';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$error = '';
$full_name = '';
$email = '';
$phone = '';
$address = '';
$driver_license = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $full_name      = trim($_POST['full_name'] ?? '');
    $email          = trim($_POST['email'] ?? '');
    $phone          = trim($_POST['phone'] ?? '');
    $address        = trim($_POST['address'] ?? '');
    $driver_license = trim($_POST['driver_license'] ?? '');
    $password       = $_POST['password'] ?? '';

    if ($full_name === '' || $email === '' || $phone === '' || $address === '' || $driver_license === '' || $password === '') {
        $error = 'All fields are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $error = 'Password must be at least 8 characters and include both letters and numbers.';
    } else {
        $check = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $check->bind_param('s', $email);
        $check->execute();

        if ($check->get_result()->num_rows > 0) {
            $error = 'This email is already registered.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare(
                "INSERT INTO users (full_name, email, phone, address, driver_license, password, role)
                 VALUES (?, ?, ?, ?, ?, ?, 'customer')"
            );
            $stmt->bind_param('ssssss', $full_name, $email, $phone, $address, $driver_license, $hash);
            $stmt->execute();

            // Regenerate session ID & CSRF token after account creation
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['user_id']        = $conn->insert_id;
            $_SESSION['user_name']      = $full_name;
            $_SESSION['user_role']      = 'customer';
            $_SESSION['user_office_id'] = null;

            set_flash('Account created! Welcome, ' . $full_name . '.');
            header('Location: index.php');
            exit;
        }
    }
}

require 'header.php';
?>

<div class="card auth-card">
    <h1 style="margin-bottom: 14px;">Create Customer Account</h1>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="register.php">
        <?= csrf_field() ?>

        <div class="form-group">
            <label>Full Name</label>
            <input type="text" name="full_name" required maxlength="100" value="<?= e($full_name) ?>" placeholder="Ahmed Hassan">
        </div>

        <div class="form-group">
            <label>Email</label>
            <input type="email" name="email" required maxlength="120" value="<?= e($email) ?>" placeholder="you@example.com">
        </div>

        <div class="form-group">
            <label>Phone</label>
            <input type="text" name="phone" required maxlength="30" value="<?= e($phone) ?>" placeholder="01012345678">
        </div>

        <div class="form-group">
            <label>Address</label>
            <input type="text" name="address" required maxlength="200" value="<?= e($address) ?>" placeholder="15 Smouha St, Alexandria">
        </div>

        <div class="form-group">
            <label>Driver License Number</label>
            <input type="text" name="driver_license" required maxlength="50" value="<?= e($driver_license) ?>" placeholder="EG-DL-12345">
        </div>

        <div class="form-group">
            <label>Password</label>
            <input type="password" name="password" required minlength="8" placeholder="8+ chars with letters & numbers" autocomplete="new-password">
        </div>

        <button type="submit" class="btn" style="width: 100%;">Register</button>
    </form>

    <p class="muted" style="margin-top: 14px; text-align: center;">
        Already have an account? <a href="login.php">Login</a>
    </p>
</div>

<?php require 'footer.php'; ?>
