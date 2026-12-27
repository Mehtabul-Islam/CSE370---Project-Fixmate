<?php
// F11 — Dispute resolution center. The customer or technician of a booking files a dispute;
// the admin reads the evidence and moves it Open -> Under_Review -> Resolved.
// Rule 10: only forward, and notes are required to resolve (trigger dispute_before_update).
require __DIR__ . '/../includes/app.php';
require_login();
const CATEGORIES = ['Overcharging', 'Incomplete_Work', 'No_Show', 'Damage'];
$is_admin = $me['role'] === 'Admin';
$request_id = (int)($_GET['request'] ?? 0);
$errors = [];

// ---------- Customer or technician files a dispute about one of their own bookings ----------
if (!$is_admin && post('action') === 'file') {
    if (!in_array(post('category'), CATEGORIES, true)) $errors[] = 'Choose what went wrong.';
    if (post('description') === '')                    $errors[] = 'Describe what happened.';
    if (!$errors) {
        $done = query("INSERT INTO disputes (request_id, filed_by, category, description)
                       SELECT request_id, ?, ?, ? FROM service_requests WHERE request_id = ? AND ? IN (customer_id, technician_id)",
                      [$me['user_id'], post('category'), post('description'), (int)post('request_id'), $me['user_id']])->rowCount();
        flash($done ? 'Your dispute is filed. An admin will look into it.' : 'That booking was not found.', $done ? 'success' : 'danger');
        redirect('features/f11_disputes.php');
    }
}

// ---------- Admin moves a dispute forward ----------
if ($is_admin && post('action') === 'move') {
    $id = (int)post('dispute_id');
    try {
        if (post('to') === 'Resolved') {
            query("UPDATE disputes SET resolution_status = 'Resolved', resolution_notes = ?, resolved_by = ?, resolved_at = NOW() WHERE dispute_id = ?", [post('notes'), $me['user_id'], $id]);
        } else {
            query("UPDATE disputes SET resolution_status = 'Under_Review' WHERE dispute_id = ?", [$id]);
        }
        flash("Dispute #$id is updated. Both sides have been told.");
    } catch (PDOException $ex) {
        flash(db_error($ex), 'danger');
    }
    redirect('features/f11_disputes.php');
}

$disputes = query("SELECT d.*, f.full_name AS filed_name, f.role AS filed_role, s.name AS service_name, r.service_charge, r.current_status,
                          c.full_name AS customer, t.full_name AS technician, p.amount, p.method, p.discount_amount, p.paid_at, a.full_name AS admin_name
                   FROM disputes d
                   JOIN service_requests r ON r.request_id = d.request_id
                   JOIN services s ON s.service_id = r.service_id
                   JOIN users f ON f.user_id = d.filed_by
                   JOIN users c ON c.user_id = r.customer_id
                   JOIN users t ON t.user_id = r.technician_id
                   LEFT JOIN payments p ON p.request_id = r.request_id
                   LEFT JOIN users a ON a.user_id = d.resolved_by
                   WHERE ? = 'Admin' OR ? IN (r.customer_id, r.technician_id)
                   ORDER BY d.resolution_status, d.filed_at DESC", [$me['role'], $me['user_id']])->fetchAll();
$bookings = $is_admin ? [] : query("SELECT r.request_id, r.scheduled_date, s.name AS service_name FROM service_requests r JOIN services s ON s.service_id = r.service_id
                                    WHERE ? IN (r.customer_id, r.technician_id) ORDER BY r.scheduled_date DESC", [$me['user_id']])->fetchAll();

$page_title = 'Disputes';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="mb-4">Disputes</h1>
<?php show_errors($errors); ?>
<?php if ($bookings): $selected = (int)post('request_id') ?: $request_id; ?>
<details class="card p-4 mb-4" <?= $request_id || $errors ? 'open' : '' ?>>
    <summary class="h5 mb-0">Report a problem with a booking</summary>
    <form method="post" class="mt-3"><?= csrf() ?><input type="hidden" name="action" value="file">
        <div class="row g-3 mb-3">
            <div class="col-sm-7"><label class="form-label" for="request_id">Booking</label><select class="form-select" id="request_id" name="request_id"><?php foreach ($bookings as $b): ?><option value="<?= $b['request_id'] ?>" <?= $b['request_id'] === $selected ? 'selected' : '' ?>>#<?= $b['request_id'] ?> <?= e($b['service_name']) ?>, <?= show_date($b['scheduled_date']) ?></option><?php endforeach; ?></select></div>
            <div class="col-sm-5"><label class="form-label" for="category">What went wrong?</label><select class="form-select" id="category" name="category" required><option value="">Choose one</option><?php foreach (CATEGORIES as $c): ?><option value="<?= $c ?>" <?= post('category') === $c ? 'selected' : '' ?>><?= label($c) ?></option><?php endforeach; ?></select></div>
        </div>
        <label class="form-label" for="description">What happened?</label><textarea class="form-control mb-3" id="description" name="description" rows="3" required maxlength="1000"><?= e(post('description')) ?></textarea>
        <button class="btn btn-primary">File dispute</button>
    </form>
</details>
<?php endif; ?>
<?php if (!$disputes): ?><div class="alert alert-info">No disputes.</div><?php endif; ?>
<?php foreach ($disputes as $d): ?>
    <div class="card p-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h2 class="h5 mb-1"><?= label($d['category']) ?> <span class="text-muted">#<?= $d['dispute_id'] ?></span></h2><?= badge($d['resolution_status']) ?></div>
        <p class="text-muted mb-2"><?= e($d['service_name']) ?>, booking #<?= $d['request_id'] ?>. Filed by <?= e($d['filed_name']) ?> (<?= strtolower($d['filed_role']) ?>) on <?= show_date($d['filed_at']) ?></p>
        <p class="mb-2"><?= e($d['description']) ?></p>
        <?php if ($d['resolution_notes']): ?><div class="fm-note"><strong>Decision by <?= e($d['admin_name']) ?>, <?= show_date($d['resolved_at']) ?></strong><br><?= e($d['resolution_notes']) ?></div><?php endif; ?>
        <?php if ($is_admin): $log = query("SELECT status, changed_at FROM status_logs WHERE request_id = ? ORDER BY log_no", [$d['request_id']])->fetchAll(); ?>
            <details class="mt-2" <?= $d['resolution_status'] === 'Under_Review' ? 'open' : '' ?>><summary>Evidence: status log and payment</summary>
                <div class="row g-4 mt-0">
                    <div class="col-md-6"><strong>Status log</strong><ul class="fm-rows"><?php foreach ($log as $l): ?><li><span><?= label($l['status']) ?></span><span class="text-muted"><?= show_moment($l['changed_at']) ?></span></li><?php endforeach; ?></ul></div>
                    <div class="col-md-6"><strong>Payment</strong><dl class="fm-facts mb-0"><dt>Customer</dt><dd><?= e($d['customer']) ?></dd><dt>Technician</dt><dd><?= e($d['technician']) ?></dd><dt>Charge</dt><dd><?= tk($d['service_charge']) ?></dd>
                        <dt>Paid</dt><dd><?= $d['amount'] !== null ? tk($d['amount']) . ' by ' . e($d['method']) . ', ' . show_moment($d['paid_at']) : 'Not paid' ?></dd></dl></div>
                </div></details>
            <?php if ($d['resolution_status'] === 'Open'): ?>
                <form method="post" class="mt-3"><?= csrf() ?><input type="hidden" name="action" value="move"><input type="hidden" name="to" value="Under_Review"><input type="hidden" name="dispute_id" value="<?= $d['dispute_id'] ?>"><button class="btn btn-primary">Start review</button></form>
            <?php elseif ($d['resolution_status'] === 'Under_Review'): ?>
                <form method="post" class="mt-3"><?= csrf() ?><input type="hidden" name="action" value="move"><input type="hidden" name="to" value="Resolved"><input type="hidden" name="dispute_id" value="<?= $d['dispute_id'] ?>">
                    <label class="form-label" for="notes<?= $d['dispute_id'] ?>">Resolution notes</label><textarea class="form-control mb-3" id="notes<?= $d['dispute_id'] ?>" name="notes" rows="2" required maxlength="1000"></textarea><button class="btn btn-primary">Resolve dispute</button></form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endforeach;
require __DIR__ . '/../includes/footer.php';
