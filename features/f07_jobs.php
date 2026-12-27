<?php
// F7 — Job progress tracking. The technician moves a job forward one step at a time.
// Rule 4: the order is checked by the trigger booking_before_update, and every step is
// saved in status_logs by booking_after_update. With ?request=.. it shows the timeline of one booking.
require __DIR__ . '/../includes/app.php';
require_login();
const NEXT_STEP = [   // current status => [next status, button text]
    'Pending'     => ['Accepted',    'Accept booking'],
    'Accepted'    => ['On_The_Way',  'I am on the way'],
    'On_The_Way'  => ['Inspecting',  'Start inspecting'],
    'Inspecting'  => ['In_Progress', 'Start the repair'],
    'In_Progress' => ['Completed',   'Mark as completed'],
];

// ---------- Move a job to its next step ----------
if (post('action') === 'next' && $me['role'] === 'Technician') {
    $id = (int)post('request_id');
    $from = post('from');
    try {
        // "AND current_status = ?" ignores a second click on the same button
        $done = isset(NEXT_STEP[$from]) && query("UPDATE service_requests SET current_status = ?
                                                  WHERE request_id = ? AND technician_id = ? AND current_status = ?",
                                                 [NEXT_STEP[$from][0], $id, $me['user_id'], $from])->rowCount();
        flash($done ? "Booking #$id is now " . str_replace('_', ' ', NEXT_STEP[$from][0]) . '. The customer has been told.' : 'That job has already changed. This is its latest status.', $done ? 'success' : 'danger');
    } catch (PDOException $ex) {
        flash(db_error($ex), 'danger');
    }
    redirect('features/f07_jobs.php');
}

$select = "SELECT r.*, c.full_name AS customer, c.phone AS customer_phone, t.full_name AS technician,
                  s.name AS service_name, a.start_time, a.end_time, p.amount AS paid
           FROM service_requests r
           JOIN users c              ON c.user_id = r.customer_id
           JOIN users t              ON t.user_id = r.technician_id
           JOIN services s           ON s.service_id = r.service_id
           JOIN availability_slots a ON a.slot_id = r.slot_id
           LEFT JOIN payments p      ON p.request_id = r.request_id";

// ---------- Timeline of one booking: its customer, its technician, or an admin ----------
if ($request_id = (int)($_GET['request'] ?? 0)) {
    $r = query("$select WHERE r.request_id = ? AND (? = 'Admin' OR ? IN (r.customer_id, r.technician_id))", [$request_id, $me['role'], $me['user_id']])->fetch();
    if (!$r) {
        flash('That booking was not found.', 'danger');
        redirect('index.php');
    }
    $log = query("SELECT status, changed_at FROM status_logs WHERE request_id = ? ORDER BY log_no", [$request_id])->fetchAll(PDO::FETCH_KEY_PAIR);
    $steps = $r['current_status'] === 'Cancelled' ? array_keys($log) : [...array_keys(NEXT_STEP), 'Completed'];
    $page_title = "Booking #$request_id";
    require __DIR__ . '/../includes/header.php'; ?>
    <div class="fm-narrow">
        <a href="<?= ['Customer' => 'f03_bookings.php', 'Technician' => 'f07_jobs.php', 'Admin' => 'f08_monitor.php'][$me['role']] ?>">Back</a>
        <h1 class="mt-2 mb-1"><?= e($r['service_name']) ?> <span class="text-muted">#<?= $request_id ?></span></h1>
        <p class="mb-1"><?= e($r['technician']) ?> for <?= e($r['customer']) ?>, <?= show_date($r['scheduled_date']) ?>, <?= show_time($r['start_time']) ?></p>
        <p class="text-muted mb-4"><?= e($r['problem_description']) ?>. <?= e($r['service_address']) ?></p>
        <ol class="fm-timeline card p-4">
            <?php foreach ($steps as $step): ?>
                <li class="<?= isset($log[$step]) ? 'done' : '' ?>"><strong><?= label($step) ?></strong><span class="text-muted"><?= isset($log[$step]) ? show_moment($log[$step]) : 'Not yet' ?></span></li>
            <?php endforeach; ?>
        </ol>
    </div>
    <?php require __DIR__ . '/../includes/footer.php';
    exit;
}

require_login(['Technician']);
$jobs = query("$select WHERE r.technician_id = ? ORDER BY r.scheduled_date, a.start_time", [$me['user_id']])->fetchAll();
$active = array_filter($jobs, fn($j) => isset(NEXT_STEP[$j['current_status']]));
$finished = array_reverse(array_filter($jobs, fn($j) => !isset(NEXT_STEP[$j['current_status']])));

$page_title = 'My jobs';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="mb-4">My jobs</h1>
<?php if (!$active): ?><div class="alert alert-info">No open jobs. New bookings appear here as soon as a customer books one of your slots.</div><?php endif; ?>
<?php foreach ($active as $j): ?>
    <div class="card p-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h2 class="h5 mb-1"><?= e($j['service_name']) ?> <span class="text-muted">#<?= $j['request_id'] ?></span></h2><?= badge($j['current_status']) ?></div>
        <p class="mb-1"><?= show_date($j['scheduled_date']) ?>, <?= show_time($j['start_time']) ?> to <?= show_time($j['end_time']) ?> for <strong><?= e($j['customer']) ?></strong> (<?= e($j['customer_phone']) ?>)</p>
        <p class="text-muted mb-3"><?= e($j['problem_description']) ?>. <?= e($j['service_address']) ?></p>
        <div class="d-flex flex-wrap gap-2">
            <form method="post"><?= csrf() ?><input type="hidden" name="action" value="next"><input type="hidden" name="request_id" value="<?= $j['request_id'] ?>"><input type="hidden" name="from" value="<?= $j['current_status'] ?>">
                <button class="btn btn-sm btn-primary"><?= NEXT_STEP[$j['current_status']][1] ?></button></form>
            <a class="btn btn-sm btn-outline-primary" href="?request=<?= $j['request_id'] ?>">See progress</a>
            <a class="btn btn-sm btn-link" href="f11_disputes.php?request=<?= $j['request_id'] ?>">Report a problem</a>
        </div>
    </div>
<?php endforeach; ?>
<?php if ($finished): ?>
<h2 class="h5 mt-5">Finished jobs</h2>
<div class="card p-3"><div class="table-responsive"><table class="table mb-0">
    <thead><tr><th>Booking</th><th>Date</th><th>Service</th><th>Customer</th><th>Status</th><th class="text-end">Paid</th></tr></thead><tbody>
    <?php foreach ($finished as $j): ?>
        <tr><td><a href="?request=<?= $j['request_id'] ?>">#<?= $j['request_id'] ?></a></td><td><?= show_date($j['scheduled_date']) ?></td><td><?= e($j['service_name']) ?></td><td><?= e($j['customer']) ?></td><td><?= badge($j['current_status']) ?></td>
            <td class="text-end"><?= $j['paid'] !== null ? tk($j['paid']) : ($j['current_status'] === 'Completed' ? badge('Unpaid') : '') ?></td></tr>
    <?php endforeach; ?></tbody></table></div></div>
<?php endif;
require __DIR__ . '/../includes/footer.php';
