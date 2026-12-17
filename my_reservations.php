<?php
require 'db.php';
require_login();
$page_title = 'My Reservations - DriveSmart';

// Handle customer actions (Pay Now or Cancel) — CSRF-protected & scoped to logged-in user
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (isset($_POST['cancel_id'])) {
        $cancel_id = (int)$_POST['cancel_id'];
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare(
                "UPDATE reservations SET status = 'Cancelled'
                 WHERE id = ? AND user_id = ? AND status = 'Confirmed'"
            );
            $stmt->bind_param('ii', $cancel_id, $_SESSION['user_id']);
            $stmt->execute();

            if ($stmt->affected_rows > 0) {
                $refund = $conn->prepare("UPDATE payments SET status = 'Refunded' WHERE reservation_id = ? AND status = 'Paid'");
                $refund->bind_param('i', $cancel_id);
                $refund->execute();
                $conn->commit();
                set_flash('Reservation #' . $cancel_id . ' has been cancelled.');
            } else {
                $conn->rollback();
                set_flash('Could not cancel this reservation.', 'error');
            }
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('Cancel reservation failed: ' . $ex->getMessage());
            set_flash('Could not cancel this reservation.', 'error');
        }
        header('Location: my_reservations.php');
        exit;
    }

    if (isset($_POST['pay_id'])) {
        $pay_res_id = (int)$_POST['pay_id'];
        $today = date('Y-m-d');
        $stmt = $conn->prepare(
            "UPDATE payments p
             JOIN reservations r ON r.id = p.reservation_id
             SET p.status = 'Paid', p.payment_date = ?
             WHERE r.id = ? AND r.user_id = ? AND r.status != 'Cancelled' AND p.status = 'Pending'"
        );
        $stmt->bind_param('sii', $today, $pay_res_id, $_SESSION['user_id']);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            set_flash('Payment completed for Reservation #' . $pay_res_id . '!');
        }
        header('Location: my_reservations.php');
        exit;
    }
}

// Fetch only this customer's reservations with pickup/return offices and payment info
$stmt = $conn->prepare(
    "SELECT r.*, c.brand, c.model, c.year, c.plate_number,
            po.office_name AS pickup_office, po.city AS pickup_city, po.country AS pickup_country,
            ro.office_name AS return_office, ro.city AS return_city,
            p.payment_method, p.status AS payment_status
     FROM reservations r
     JOIN cars c ON c.id = r.car_id
     JOIN offices po ON po.id = r.pickup_office_id
     JOIN offices ro ON ro.id = r.return_office_id
     LEFT JOIN payments p ON p.reservation_id = r.id
     WHERE r.user_id = ?
     ORDER BY r.created_at DESC"
);
$stmt->bind_param('i', $_SESSION['user_id']);
$stmt->execute();
$reservations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

require 'header.php';
?>

<div class="page-header">
    <h1>My Reservations</h1>
    <p class="muted">Track your bookings, pickup/return offices, payments, and rental status.</p>
</div>

<?php if (empty($reservations)): ?>
    <div class="card">
        <p style="margin-bottom: 12px;">You have no reservations yet.</p>
        <a href="index.php" class="btn">Browse Cars</a>
    </div>
<?php else: ?>
    <div class="card table-wrap">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Car</th>
                    <th>Pickup &rarr; Return Office</th>
                    <th>Dates</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Payment</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reservations as $res): ?>
                    <?php
                    $res_badge = strtolower(str_replace(' ', '-', $res['status']));
                    $pay_status = $res['payment_status'] ?? 'Pending';
                    $pay_badge = strtolower($pay_status);
                    ?>
                    <tr>
                        <td><?= $res['id'] ?></td>
                        <td>
                            <strong><?= e($res['brand'] . ' ' . $res['model']) ?></strong><br>
                            <span class="muted"><?= e($res['year']) ?> &middot; <?= e($res['plate_number']) ?></span>
                        </td>
                        <td>
                            <?= e($res['pickup_office']) ?> <span class="muted">(<?= e($res['pickup_city']) ?>)</span>
                            <?php if ($res['pickup_office_id'] !== $res['return_office_id']): ?>
                                <br><span class="muted">&rarr; Return: <?= e($res['return_office'] . ' (' . $res['return_city'] . ')') ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($res['start_date']) ?> to <?= e($res['end_date']) ?></td>
                        <td><strong><?= number_format((float)$res['total_cost'], 2) ?> EGP</strong></td>
                        <td><span class="badge badge-<?= e($res_badge) ?>"><?= e($res['status']) ?></span></td>
                        <td>
                            <span class="badge badge-<?= e($pay_badge) ?>"><?= e($pay_status) ?></span><br>
                            <span class="muted"><?= e($res['payment_method'] ?? 'Cash') ?></span>
                        </td>
                        <td>
                            <div class="filter-actions">
                                <?php if ($pay_status === 'Pending' && $res['status'] !== 'Cancelled'): ?>
                                    <form method="POST" action="my_reservations.php">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="pay_id" value="<?= $res['id'] ?>">
                                        <button type="submit" class="btn btn-success btn-sm">Pay Now</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($res['status'] === 'Confirmed'): ?>
                                    <form method="POST" action="my_reservations.php" onsubmit="return confirm('Cancel this reservation?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="cancel_id" value="<?= $res['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($res['status'] !== 'Confirmed' && !($pay_status === 'Pending' && $res['status'] !== 'Cancelled')): ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require 'footer.php'; ?>
