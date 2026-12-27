<?php
// F3 — Slot booking. With ?technician=..&service=.. it shows the booking form; otherwise the customer's bookings.
// Rule 3: one booking per slot per date (trigger). Rule 5: the fee is copied at booking time.
// Rule 11: only active technicians can be booked.
require __DIR__ . '/../includes/app.php';
require_login(['Customer']);
const DAYS_AHEAD = 14;

// ---------- Cancel (the trigger allows it only while Pending or Accepted) ----------
if (post('action') === 'cancel') {
    try {
        $done = query("UPDATE service_requests SET current_status = 'Cancelled' WHERE request_id = ? AND customer_id = ?",
                      [(int)post('request_id'), $me['user_id']])->rowCount();
        flash($done ? 'Booking cancelled.' : 'That booking was not found.', $done ? 'success' : 'danger');
    } catch (PDOException $ex) {
        flash('The technician has already started, so this booking cannot be cancelled.', 'danger');
    }
    redirect('features/f03_bookings.php');
}

$technician_id = (int)($_GET['technician'] ?? 0);
$service_id    = (int)($_GET['service'] ?? 0);
$errors = [];

if ($technician_id && $service_id) {
    // The technician must be active, certified, and perform this service
    $chosen = query("SELECT u.full_name, s.name AS service_name, s.base_inspection_fee
                     FROM technician_services ts
                     JOIN users u    ON u.user_id = ts.technician_id AND u.account_status = 'Active'
                     JOIN services s ON s.service_id = ts.service_id
                     WHERE ts.technician_id = ? AND ts.service_id = ?
                       AND EXISTS (SELECT 1 FROM certificates c WHERE c.technician_id = u.user_id AND c.training_institute <> '')",
                    [$technician_id, $service_id])->fetch();
    if (!$chosen) {
        flash('That technician cannot be booked for this service.', 'danger');
        redirect('features/f02_browse.php');
    }

    // Weekly slots turned into real dates, leaving out the ones already booked
    $taken = query("SELECT CONCAT(slot_id, '|', scheduled_date) FROM service_requests
                    WHERE technician_id = ? AND scheduled_date >= CURDATE() AND current_status <> 'Cancelled'",
                   [$technician_id])->fetchAll(PDO::FETCH_COLUMN);
    $slots = query("SELECT * FROM availability_slots WHERE technician_id = ? ORDER BY start_time", [$technician_id])->fetchAll();
    $free = [];
    for ($d = 0; $d <= DAYS_AHEAD; $d++) {
        $date = date('Y-m-d', strtotime("+$d day"));
        foreach ($slots as $s) {
            $key = $s['slot_id'] . '|' . $date;
            if ($s['day_of_week'] === date('l', strtotime($date)) && !in_array($key, $taken) && strtotime("$date {$s['start_time']}") > time()) {
                $free[$key] = $s + ['date' => $date];
            }
        }
    }
    $addresses = query("SELECT address_no, CONCAT_WS(', ', details, street, area, city) AS text FROM customer_addresses
                        WHERE customer_id = ? ORDER BY address_no", [$me['user_id']])->fetchAll(PDO::FETCH_KEY_PAIR);

    if (post('action') === 'book') {
        $slot = $free[post('slot')] ?? null;
        $address = $addresses[(int)post('address_no')] ?? null;
        if (!$slot)                 $errors[] = 'Choose a free time. If you did, someone else has just booked it.';
        if (!$address)              $errors[] = 'Choose an address.';
        if (post('problem') === '') $errors[] = 'Describe the problem, so the technician can prepare.';
        if (!$errors) {
            try {
                $pdo->beginTransaction();
                query("SELECT slot_id FROM availability_slots WHERE slot_id = ? FOR UPDATE", [$slot['slot_id']]);   // two customers cannot book at the same moment
                query("INSERT INTO service_requests (customer_id, technician_id, service_id, slot_id, scheduled_date,
                                                     problem_description, service_address, service_charge)
                       SELECT ?, ?, service_id, ?, ?, ?, ?, base_inspection_fee FROM services WHERE service_id = ?",
                      [$me['user_id'], $technician_id, $slot['slot_id'], $slot['date'], post('problem'), $address, $service_id]);
                $pdo->commit();
                flash('Booked for ' . show_date($slot['date']) . ' at ' . show_time($slot['start_time']) . '. The technician has been told.');
                redirect('features/f03_bookings.php');
            } catch (PDOException $ex) {
                $pdo->rollBack();
                $errors[] = db_error($ex);
            }
        }
    }

    $page_title = 'Book a technician';
    require __DIR__ . '/../includes/header.php'; ?>
    <a href="f02_browse.php?service=<?= $service_id ?>">Back to technicians</a>
    <h1 class="mt-2 mb-1">Book <?= e($chosen['full_name']) ?></h1>
    <p class="text-muted mb-4"><?= e($chosen['service_name']) ?>, <?= tk($chosen['base_inspection_fee']) ?></p>
    <?php show_errors($errors); ?>
    <?php if (!$free): ?>
        <div class="alert alert-info">No free time in the next <?= DAYS_AHEAD ?> days. <a href="f02_browse.php?service=<?= $service_id ?>">Try another technician</a>.</div>
    <?php else: ?>
    <form method="post" class="card p-4">
        <?= csrf() ?><input type="hidden" name="action" value="book">
        <fieldset class="mb-4"><legend class="form-label">Free times in the next <?= DAYS_AHEAD ?> days</legend>
            <div class="fm-choices">
            <?php foreach ($free as $key => $s): ?>
                <label><input type="radio" name="slot" value="<?= $key ?>" required <?= post('slot') === $key ? 'checked' : '' ?>>
                    <span><strong><?= show_date($s['date']) ?></strong><br><?= show_time($s['start_time']) ?> to <?= show_time($s['end_time']) ?></span></label>
            <?php endforeach; ?>
            </div>
        </fieldset>
        <label class="form-label" for="address_no">Where should they come?</label>
        <select class="form-select mb-4" id="address_no" name="address_no">
            <?php foreach ($addresses as $no => $text): ?><option value="<?= $no ?>" <?= (int)post('address_no') === $no ? 'selected' : '' ?>><?= e($text) ?></option><?php endforeach; ?>
        </select>
        <label class="form-label" for="problem">What is the problem?</label>
        <textarea class="form-control mb-4" id="problem" name="problem" rows="3" required maxlength="1000"><?= e(post('problem')) ?></textarea>
        <div><button class="btn btn-primary">Confirm booking</button></div>
    </form>
    <?php endif;
    require __DIR__ . '/../includes/footer.php';
    exit;
}

// ---------- My bookings ----------
$bookings = query("SELECT r.*, u.full_name AS technician, u.phone, s.name AS service_name, a.start_time, a.end_time,
                          p.payment_id, p.amount, v.rating
                   FROM service_requests r
                   JOIN users u              ON u.user_id = r.technician_id
                   JOIN services s           ON s.service_id = r.service_id
                   JOIN availability_slots a ON a.slot_id = r.slot_id
                   LEFT JOIN payments p      ON p.request_id = r.request_id
                   LEFT JOIN reviews v       ON v.request_id = r.request_id
                   WHERE r.customer_id = ?
                   ORDER BY r.current_status IN ('Completed', 'Cancelled'), r.scheduled_date DESC", [$me['user_id']])->fetchAll();

$page_title = 'My bookings';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <h1 class="mb-0">My bookings</h1><a class="btn btn-primary" href="f02_browse.php">New booking</a>
</div>
<?php if (!$bookings): ?><div class="alert alert-info">You have no bookings yet. Start by choosing a service.</div><?php endif; ?>
<?php foreach ($bookings as $b): $id = $b['request_id']; ?>
    <div class="card p-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <h2 class="h5 mb-1"><?= e($b['service_name']) ?> <span class="text-muted">#<?= $id ?></span></h2><?= badge($b['current_status']) ?>
        </div>
        <p class="mb-1"><?= show_date($b['scheduled_date']) ?>, <?= show_time($b['start_time']) ?> to <?= show_time($b['end_time']) ?> with <strong><?= e($b['technician']) ?></strong> (<?= e($b['phone']) ?>)</p>
        <p class="text-muted mb-3"><?= e($b['problem_description']) ?>. <?= e($b['service_address']) ?></p>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php if ($b['current_status'] === 'Completed' && !$b['payment_id']): ?><a class="btn btn-sm btn-primary" href="f09_payments.php?request=<?= $id ?>">Pay <?= tk($b['service_charge']) ?></a><?php endif; ?>
            <?php if ($b['current_status'] === 'Completed' && !$b['rating']): ?><a class="btn btn-sm btn-outline-primary" href="f04_reviews.php?request=<?= $id ?>">Write a review</a><?php endif; ?>
            <a class="btn btn-sm btn-outline-primary" href="f07_jobs.php?request=<?= $id ?>">See progress</a>
            <?php if (in_array($b['current_status'], ['Pending', 'Accepted'])): ?>
                <form method="post" onsubmit="return confirm('Cancel this booking?')"><?= csrf() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="request_id" value="<?= $id ?>"><button class="btn btn-sm btn-link">Cancel booking</button></form>
            <?php endif; ?>
            <a class="btn btn-sm btn-link" href="f11_disputes.php?request=<?= $id ?>">Report a problem</a>
            <?php if ($b['payment_id']): ?><span class="ms-auto text-muted">Paid <?= tk($b['amount']) ?></span><?php endif; ?>
        </div>
    </div>
<?php endforeach;
require __DIR__ . '/../includes/footer.php';
