<?php
// F9 — Payment (simulated) by Cash, bKash, Nagad or Card.
// Rule 6: a job is paid once (UNIQUE), and amount = service charge - discount.
// Rule 9: the trigger payment_before_insert checks the offer and works out the amount.
require __DIR__ . '/../includes/app.php';
require_login(['Customer']);
const METHODS = ['bKash', 'Nagad', 'Card', 'Cash'];

$request_id = (int)($_GET['request'] ?? 0);
$errors = [];
$job = $request_id ? query("SELECT r.*, s.name AS service_name, u.full_name AS technician
                            FROM service_requests r
                            JOIN services s ON s.service_id = r.service_id
                            JOIN users u ON u.user_id = r.technician_id
                            LEFT JOIN payments p ON p.request_id = r.request_id
                            WHERE r.request_id = ? AND r.customer_id = ? AND r.current_status = 'Completed' AND p.payment_id IS NULL",
                           [$request_id, $me['user_id']])->fetch() : null;

if ($job && post('action') === 'pay') {
    if (!in_array(post('method'), METHODS, true)) $errors[] = 'Choose how you want to pay.';
    if (!$errors) {
        try {
            query("INSERT INTO payments (request_id, offer_id, discount_amount, amount, method, payment_status, paid_at)
                   VALUES (?, NULLIF(?, 0), 0, 0, ?, 'Paid', NOW())", [$request_id, (int)post('offer_id'), post('method')]);   // the trigger fills in both amounts
            flash('Paid. Thank you!');
            redirect('features/f09_payments.php');
        } catch (PDOException $ex) {
            $errors[] = db_error($ex);
        }
    }
}

// Unused offers from this technician, or from the technician's company
$offers = $job ? query("SELECT o.* FROM offers o
                        LEFT JOIN company_technicians ct ON ct.company_id = o.company_id AND ct.technician_id = ?
                        WHERE o.is_used = 0 AND o.expiry_date >= CURDATE() AND (o.individual_id = ? OR ct.technician_id IS NOT NULL)
                        ORDER BY o.value DESC", [$job['technician_id'], $job['technician_id']])->fetchAll() : [];
$due = query("SELECT r.request_id, r.scheduled_date, r.service_charge, s.name AS service_name, u.full_name AS technician
              FROM service_requests r JOIN services s ON s.service_id = r.service_id JOIN users u ON u.user_id = r.technician_id
              LEFT JOIN payments p ON p.request_id = r.request_id
              WHERE r.customer_id = ? AND r.current_status = 'Completed' AND p.payment_id IS NULL ORDER BY r.scheduled_date", [$me['user_id']])->fetchAll();
$receipts = query("SELECT p.*, r.service_charge, s.name AS service_name, o.code
                   FROM payments p JOIN service_requests r ON r.request_id = p.request_id JOIN services s ON s.service_id = r.service_id
                   LEFT JOIN offers o ON o.offer_id = p.offer_id
                   WHERE r.customer_id = ? ORDER BY p.paid_at DESC", [$me['user_id']])->fetchAll();

$page_title = 'Payments';
require __DIR__ . '/../includes/header.php';

if ($job): ?>
<div class="fm-narrow">
    <a href="f09_payments.php">Back to payments</a>
    <h1 class="mt-2 mb-1">Pay for <?= e($job['service_name']) ?></h1>
    <p class="text-muted mb-4">Booking #<?= $request_id ?> with <?= e($job['technician']) ?>, <?= show_date($job['scheduled_date']) ?></p>
    <?php show_errors($errors); ?>
    <form method="post" class="card p-4"><?= csrf() ?><input type="hidden" name="action" value="pay">
        <label class="form-label" for="offer_id">Voucher or discount</label>
        <select class="form-select mb-4" id="offer_id" name="offer_id" data-charge="<?= $job['service_charge'] ?>">
            <option value="0" data-value="0"><?= $offers ? 'No offer' : 'No offer available for this technician' ?></option>
            <?php foreach ($offers as $o): ?><option value="<?= $o['offer_id'] ?>" data-value="<?= $o['value'] ?>" <?= (int)post('offer_id') === $o['offer_id'] ? 'selected' : '' ?>><?= e($o['code']) ?>, <?= tk($o['value']) ?> off</option><?php endforeach; ?>
        </select>
        <fieldset class="mb-4"><legend class="form-label">Pay with</legend><div class="fm-choices">
            <?php foreach (METHODS as $m): ?><label><input type="radio" name="method" value="<?= $m ?>" required <?= post('method') === $m ? 'checked' : '' ?>><span><strong><?= $m ?></strong></span></label><?php endforeach; ?>
        </div></fieldset>
        <dl class="fm-facts"><dt>Service charge</dt><dd><?= tk($job['service_charge']) ?></dd><dt>Discount</dt><dd id="discount"></dd><dt>You pay</dt><dd><strong id="total"></strong></dd></dl>
        <div><button class="btn btn-primary">Pay now</button></div>
        <p class="text-muted small mt-3 mb-0">This is a simulation. No real money moves.</p>
    </form>
</div>
<script>
const offer = document.getElementById('offer_id'), money = n => '৳' + n.toLocaleString('en-IN', {minimumFractionDigits: 2});
const show = () => {
    const charge = +offer.dataset.charge, off = Math.min(charge, +offer.selectedOptions[0].dataset.value);
    document.getElementById('discount').textContent = money(off);
    document.getElementById('total').textContent = money(charge - off);
};
offer.onchange = show; show();
</script>
<?php else: ?>
<h1 class="mb-4">Payments</h1>
<?php foreach ($due as $d): ?>
    <div class="card p-4 mb-3 d-flex flex-row flex-wrap justify-content-between align-items-center gap-3">
        <span><strong><?= e($d['service_name']) ?></strong> with <?= e($d['technician']) ?><br><span class="text-muted">Booking #<?= $d['request_id'] ?>, <?= show_date($d['scheduled_date']) ?></span></span>
        <a class="btn btn-primary" href="?request=<?= $d['request_id'] ?>">Pay <?= tk($d['service_charge']) ?></a>
    </div>
<?php endforeach; ?>
<?php if (!$due): ?><div class="alert alert-info">Nothing to pay. Completed jobs appear here.</div><?php endif; ?>
<?php if ($receipts): ?>
<h2 class="h5 mt-5">Receipts</h2>
<div class="card p-3"><div class="table-responsive"><table class="table mb-0">
    <thead><tr><th>Paid on</th><th>Service</th><th>Method</th><th class="text-end">Charge</th><th class="text-end">Discount</th><th class="text-end">Paid</th></tr></thead><tbody>
    <?php foreach ($receipts as $p): ?><tr><td><?= show_moment($p['paid_at']) ?></td><td><?= e($p['service_name']) ?> <span class="text-muted">#<?= $p['request_id'] ?></span></td><td><?= e($p['method']) ?></td><td class="text-end"><?= tk($p['service_charge']) ?></td>
        <td class="text-end"><?= tk($p['discount_amount']) ?><?= $p['code'] ? '<br><span class="text-muted small">' . e($p['code']) . '</span>' : '' ?></td><td class="text-end"><strong><?= tk($p['amount']) ?></strong></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php endif; endif;
require __DIR__ . '/../includes/footer.php';
