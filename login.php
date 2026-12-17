<?php
require 'db.php';
$page_title = 'Login - DriveSmart';

if (is_logged_in()) {
    $dest = is_admin() ? 'admin.php' : (is_employee() ? 'employee.php' : 'index.php');
    header('Location: ' . $dest);
    exit;
}

$error = '';
$email = '';

// Brute-force protection settings (5 failed attempts -> 5 minute lockout)
$max_attempts    = 5;
$lockout_seconds = 300;
$now             = time();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $lockout_until = (int)($_SESSION['login_lockout_until'] ?? 0);
    $email         = trim($_POST['email'] ?? '');
    $password      = $_POST['password'] ?? '';

    if ($lockout_until > $now) {
        $wait = ceil(($lockout_until - $now) / 60);
        $error = 'Too many failed login attempts. Please wait ' . $wait . ' minute(s) and try again.';
    } elseif ($email === '' || $password === '') {
        $error = 'Please enter both email and password.';
    } else {
        $stmt = $conn->prepare("SELECT id, office_id, full_name, password, role FROM users WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if ($user && password_verify($password, $user['password'])) {
            // Prevent session fixation by regenerating session ID on privilege elevation
            session_regenerate_id(true);
            unset($_SESSION['login_attempts'], $_SESSION['login_lockout_until']);
            $_SESSION['csrf_token']     = bin2hex(random_bytes(32));
            $_SESSION['user_id']        = $user['id'];
            $_SESSION['user_name']      = $user['full_name'];
            $_SESSION['user_role']      = $user['role'];
            $_SESSION['user_office_id'] = $user['office_id'];

            set_flash('Welcome back, ' . $user['full_name'] . '!');
            $dest = ($user['role'] === 'admin') ? 'admin.php' : (($user['role'] === 'employee') ? 'employee.php' : 'index.php');
            header('Location: ' . $dest);
            exit;
        } else {
            $attempts = (int)($_SESSION['login_attempts'] ?? 0) + 1;
            $_SESSION['login_attempts'] = $attempts;
            if ($attempts >= $max_attempts) {
                $_SESSION['login_lockout_until'] = $now + $lockout_seconds;
                $_SESSION['login_attempts'] = 0;
                $error = 'Too many failed login attempts. Login is locked for 5 minutes.';
            } else {
                $remaining = $max_attempts - $attempts;
                $error = 'Invalid email or password. (' . $remaining . ' attempt(s) remaining)';
            }
        }
    }
}

require 'header.php';
?>

<div class="card auth-card">
    <h1 style="margin-bottom: 14px;">Login</h1>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="login.php">
        <?= csrf_field() ?>

        <div class="form-group">
            <label>Email</label>
            <input type="email" name="email" required value="<?= e($email) ?>" placeholder="you@example.com" autocomplete="email">
        </div>

        <div class="form-group">
            <label>Password</label>
            <input type="password" name="password" required placeholder="Enter password" autocomplete="current-password">
        </div>

        <button type="submit" class="btn" style="width: 100%;">Login</button>
    </form>

    <p class="muted" style="margin-top: 14px; text-align: center;">
        New here? <a href="register.php">Create an account</a>
    </p>

    <div class="demo-hint">
        <strong>Demo accounts (password: <code>123456</code>):</strong><br>
        Customer: <code>ahmed@example.com</code><br>
        Employee (Alexandria): <code>alex.staff@example.com</code><br>
        Employee (Cairo): <code>cairo.staff@example.com</code><br>
        Admin: <code>admin@example.com</code>
    </div>
</div>

<?php require 'footer.php'; ?>
