<?php
require 'db.php';
require_login();
$page_title = 'My Profile - DriveSmart';

$user_id = (int)$_SESSION['user_id'];
$error = '';

// Load current user details
$stmt = $conn->prepare("SELECT id, full_name, email, phone, address, driver_license, password, role, created_at FROM users WHERE id = ?");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Update personal information
    if ($action === 'update_profile') {
        $full_name      = trim($_POST['full_name'] ?? '');
        $email          = trim($_POST['email'] ?? '');
        $phone          = trim($_POST['phone'] ?? '');
        $address        = trim($_POST['address'] ?? '');
        $driver_license = trim($_POST['driver_license'] ?? '');

        if ($full_name === '' || $email === '' || $phone === '' || $address === '' || $driver_license === '') {
            $error = 'All profile fields are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            // Check if another account already uses this email
            $check = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $check->bind_param('si', $email, $user_id);
            $check->execute();

            if ($check->get_result()->num_rows > 0) {
                $error = 'Another account is already using that email address.';
            } else {
                $upd = $conn->prepare(
                    "UPDATE users
                     SET full_name = ?, email = ?, phone = ?, address = ?, driver_license = ?
                     WHERE id = ?"
                );
                $upd->bind_param('sssssi', $full_name, $email, $phone, $address, $driver_license, $user_id);
                $upd->execute();

                $_SESSION['user_name'] = $full_name;
                set_flash('Profile updated successfully.');
                header('Location: profile.php');
                exit;
            }
        }

        // Preserve submitted values on error
        $user['full_name']      = $full_name;
        $user['email']          = $email;
        $user['phone']          = $phone;
        $user['address']        = $address;
        $user['driver_license'] = $driver_license;
    }

    // 2. Change password
    if ($action === 'change_password') {
        $current_password = $_POST['current_password'] ?? '';
        $new_password     = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (!password_verify($current_password, $user['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($new_password) < 8 || !preg_match('/[A-Za-z]/', $new_password) || !preg_match('/[0-9]/', $new_password)) {
            $error = 'New password must be at least 8 characters and include both letters and numbers.';
        } elseif ($new_password !== $confirm_password) {
            $error = 'New password confirmation does not match.';
        } else {
            $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $upd->bind_param('si', $new_hash, $user_id);
            $upd->execute();

            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            set_flash('Password changed successfully.');
            header('Location: profile.php');
            exit;
        }
    }
}

require 'header.php';
?>

<div class="page-header">
    <h1>My Profile</h1>
    <p class="muted">Manage your personal information and account password.</p>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<div class="car-grid" style="grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));">
    <!-- Personal Information Form -->
    <div class="card">
        <h2 style="margin-bottom: 14px; font-size: 1.2rem;">Personal Information</h2>
        <form method="POST" action="profile.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">

            <div class="form-group">
                <label>Full Name</label>
                <input type="text" name="full_name" required maxlength="100" value="<?= e($user['full_name']) ?>">
            </div>

            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" required maxlength="120" value="<?= e($user['email']) ?>">
            </div>

            <div class="form-group">
                <label>Phone</label>
                <input type="text" name="phone" required maxlength="30" value="<?= e($user['phone']) ?>">
            </div>

            <div class="form-group">
                <label>Address</label>
                <input type="text" name="address" required maxlength="200" value="<?= e($user['address']) ?>">
            </div>

            <div class="form-group">
                <label>Driver License Number</label>
                <input type="text" name="driver_license" required maxlength="50" value="<?= e($user['driver_license']) ?>">
            </div>

            <button type="submit" class="btn">Save Profile</button>
        </form>
    </div>

    <!-- Change Password Form -->
    <div class="card">
        <h2 style="margin-bottom: 14px; font-size: 1.2rem;">Change Password</h2>
        <p class="muted" style="margin-bottom: 14px;">
            Account role: <strong><?= e(ucfirst($user['role'])) ?></strong> &middot;
            Member since <?= e(substr($user['created_at'], 0, 10)) ?>
        </p>

        <form method="POST" action="profile.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">

            <div class="form-group">
                <label>Current Password</label>
                <input type="password" name="current_password" required autocomplete="current-password">
            </div>

            <div class="form-group">
                <label>New Password</label>
                <input type="password" name="new_password" required minlength="8" placeholder="8+ chars with letters & numbers" autocomplete="new-password">
            </div>

            <div class="form-group">
                <label>Confirm New Password</label>
                <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password">
            </div>

            <button type="submit" class="btn btn-secondary">Update Password</button>
        </form>
    </div>
</div>

<?php require 'footer.php'; ?>
