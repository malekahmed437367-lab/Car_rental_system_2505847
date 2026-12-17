<?php
// Hide raw PHP/DB errors from browser users (errors are still logged server-side)
ini_set('display_errors', '0');
error_reporting(E_ALL);

// Sync PHP timezone with MySQL
date_default_timezone_set('Africa/Cairo');

// Security HTTP headers
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline';");
}

// Hardened session startup (prevents XSS cookie theft & session fixation)
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $is_https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Database connection (XAMPP defaults)
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'car_rental_db';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
    $conn->set_charset('utf8mb4');
    $conn->query("SET time_zone = '+02:00'");
} catch (mysqli_sql_exception $ex) {
    error_log('Database connection error: ' . $ex->getMessage());
    http_response_code(503);
    die('Service temporarily unavailable. Please try again later.');
}

// Safe HTML output helper (prevents XSS)
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Strict YYYY-MM-DD date validator
function is_valid_date($date) {
    $dt = DateTime::createFromFormat('Y-m-d', (string)$date);
    return $dt !== false && $dt->format('Y-m-d') === (string)$date;
}

// CSRF protection helpers
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf() {
    $submitted = (string)($_POST['csrf_token'] ?? '');
    $expected  = (string)($_SESSION['csrf_token'] ?? '');
    if ($expected === '' || !hash_equals($expected, $submitted)) {
        http_response_code(403);
        set_flash('Invalid or expired security token. Please try again.', 'error');
        $back = $_SERVER['HTTP_REFERER'] ?? 'index.php';
        // Only redirect back to local paths (prevents open redirect)
        $path = parse_url($back, PHP_URL_PATH);
        $safe = ($path && strpos($path, '//') === false) ? basename($path) : 'index.php';
        header('Location: ' . ($safe ?: 'index.php'));
        exit;
    }
}

// Auth helpers
function is_logged_in() {
    return !empty($_SESSION['user_id']);
}

function is_admin() {
    return is_logged_in() && ($_SESSION['user_role'] ?? '') === 'admin';
}

function is_employee() {
    return is_logged_in() && ($_SESSION['user_role'] ?? '') === 'employee';
}

function require_login() {
    if (!is_logged_in()) {
        set_flash('Please log in to continue.', 'error');
        header('Location: login.php');
        exit;
    }
}

function require_employee() {
    if (!is_employee() && !is_admin()) {
        set_flash('Employee or admin access required.', 'error');
        header('Location: login.php');
        exit;
    }
}

function require_admin() {
    if (!is_admin()) {
        set_flash('Admin access required.', 'error');
        header('Location: login.php');
        exit;
    }
}

// Simple flash message helpers
function set_flash($message, $type = 'success') {
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function get_flash() {
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

// Universal filter helper: automatically adds WHERE conditions for any non-empty input
// with strict allowlisted rules and safe ORDER BY validation.
function run_filter_query($conn, $base_sql, $input, $rules, $order_by = '', $allowed_orders = []) {
    $sql    = $base_sql;
    $types  = '';
    $params = [];

    foreach ($rules as $key => $rule) {
        $val = trim((string)($input[$key] ?? ''));
        if ($val === '') {
            continue;
        }

        if (isset($rule['valid']) && !$rule['valid']($val, $input)) {
            continue;
        }

        $sql   .= ' AND ' . $rule['sql'];
        $types .= $rule['types'];

        if (isset($rule['params'])) {
            foreach ($rule['params']($val, $input) as $p) {
                $params[] = $p;
            }
        } else {
            $params[] = $val;
        }
    }

    if ($order_by !== '') {
        if (!empty($allowed_orders)) {
            if (in_array($order_by, $allowed_orders, true)) {
                $sql .= ' ORDER BY ' . $order_by;
            }
        } elseif (preg_match('/^[a-zA-Z0-9_.\s,]+(ASC|DESC)?$/i', $order_by)) {
            $sql .= ' ORDER BY ' . $order_by;
        }
    }

    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
