<?php
$page_title = $page_title ?? 'DriveSmart Car Rental';
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($page_title) ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <header class="navbar">
        <div class="container nav-inner">
            <a href="index.php" class="brand">DriveSmart</a>
            <nav class="nav-links">
                <a href="index.php">Browse Cars</a>
                <?php if (is_logged_in()): ?>
                    <a href="my_reservations.php">My Reservations</a>
                    <a href="profile.php">My Profile</a>
                    <?php if (is_employee()): ?>
                        <a href="employee.php">Employee Desk</a>
                    <?php endif; ?>
                    <?php if (is_admin()): ?>
                        <a href="admin.php">Admin Panel</a>
                        <a href="reports.php">Reports</a>
                    <?php endif; ?>
                    <span class="nav-user">Hi, <?= e($_SESSION['user_name']) ?></span>
                    <form method="POST" action="logout.php" style="display: inline; margin: 0;">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline btn-sm">Logout</button>
                    </form>
                <?php else: ?>
                    <a href="login.php">Login</a>
                    <a href="register.php" class="btn btn-sm">Register</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container">
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>
