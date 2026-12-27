<?php
// F10 — Vouchers and discounts. A company technician issues the company's vouchers; an individual issues discounts.
// Rule 9: an offer works once, before it expires, and only for its own issuer's jobs. It is used in F9 (payment).
require __DIR__ . '/../includes/app.php';
require_login(['Customer', 'Technician']);
$errors = [];

if ($me['role'] === 'Technician') {
    // Issuer: the company for company technicians, otherwise the technician
    $company = query("SELECT c.company_id, c.name FROM company_technicians ct JOIN companies c ON c.company_id = ct.company_id WHERE ct.technician_id = ?", [$me['user_id']])->fetch();
    $kind = $company ? 'Voucher' : 'Discount';
    [$column, $issuer_id] = $company ? ['company_id', $company['company_id']] : ['individual_id', $me['user_id']];

    if (post('action') === 'create') {
        $code = strtoupper(post('code'));
        if (!preg_match('/^[A-Z0-9]{4,20}$/', $code))                       $errors[] = 'Use 4 to 20 letters and numbers for the code.';
        if (!is_numeric(post('value')) || post('value') < 1 || post('value') > 99999) $errors[] = 'Enter an amount of at least ৳1.';
        if (!strtotime(post('expiry')) || post('expiry') < date('Y-m-d'))   $errors[] = 'Choose an expiry date from today onwards.';
        if (!$errors) {
            try {
                query("INSERT INTO offers ($column, offer_type, code, value, expiry_date) VALUES (?, ?, ?, ?, ?)", [$issuer_id, $kind, $code, post('value'), post('expiry')]);
                flash("$kind $code is ready for customers to use.");
                redirect('features/f10_offers.php');
            } catch (PDOException $ex) {
                $errors[] = db_error($ex);
            }
        }
    }
    if (post('action') === 'delete') {
        $done = query("DELETE FROM offers WHERE offer_id = ? AND $column = ? AND is_used = 0", [(int)post('offer_id'), $issuer_id])->rowCount();
        flash($done ? 'Offer deleted.' : 'A used offer cannot be deleted, because a payment refers to it.', $done ? 'success' : 'danger');
        redirect('features/f10_offers.php');
    }
    $offers = query("SELECT * FROM offers WHERE $column = ? ORDER BY is_used, expiry_date DESC", [$issuer_id])->fetchAll();
} else {
    $offers = query("SELECT o.*, COALESCE(c.name, u.full_name) AS issuer
                     FROM offers o LEFT JOIN companies c ON c.company_id = o.company_id LEFT JOIN users u ON u.user_id = o.individual_id
                     WHERE o.is_used = 0 AND o.expiry_date >= CURDATE() ORDER BY o.value DESC")->fetchAll();
}

$page_title = 'Offers';
require __DIR__ . '/../includes/header.php';

if ($me['role'] === 'Customer'): ?>
<h1 class="mb-1">Offers</h1>
<p class="text-muted mb-4">Choose one when you pay for a job by the same company or technician. Each works once.</p>
<?php if (!$offers): ?><div class="alert alert-info">No offers right now.</div><?php endif; ?>
<div class="row g-3">
    <?php foreach ($offers as $o): ?>
        <div class="col-sm-6 col-lg-4"><div class="card p-4 h-100"><span class="h3 mb-1"><?= tk($o['value']) ?> off</span><span><?= e($o['issuer']) ?></span><span class="text-muted"><?= $o['offer_type'] ?> <strong><?= e($o['code']) ?></strong>, until <?= show_date($o['expiry_date']) ?></span></div></div>
    <?php endforeach; ?>
</div>
<?php else: ?>
<h1 class="mb-4"><?= $company ? e($company['name']) . ' vouchers' : 'My discounts' ?></h1>
<div class="row g-4">
    <div class="col-lg-4"><form method="post" class="card p-4"><?= csrf() ?><input type="hidden" name="action" value="create">
        <h2 class="h5">New <?= strtolower($kind) ?></h2><?php show_errors($errors); ?>
        <label class="form-label" for="code">Code</label><input class="form-control mb-3" id="code" name="code" required maxlength="20" placeholder="SAVE100" value="<?= e(post('code')) ?>">
        <label class="form-label" for="value">Amount off (taka)</label><input class="form-control mb-3" id="value" name="value" type="number" min="1" max="99999" required value="<?= e(post('value')) ?>">
        <label class="form-label" for="expiry">Expires on</label><input class="form-control mb-3" id="expiry" name="expiry" type="date" required min="<?= date('Y-m-d') ?>" value="<?= e(post('expiry')) ?>">
        <div><button class="btn btn-primary">Create <?= strtolower($kind) ?></button></div></form></div>
    <div class="col-lg-8"><div class="card p-3"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Code</th><th>Expires</th><th>Status</th><th class="text-end">Amount</th><th></th></tr></thead><tbody>
        <?php foreach ($offers as $o): $state = $o['is_used'] ? 'Used' : ($o['expiry_date'] < date('Y-m-d') ? 'Expired' : 'Available'); ?>
            <tr><td><strong><?= e($o['code']) ?></strong></td><td><?= show_date($o['expiry_date']) ?></td><td><?= badge($state) ?></td><td class="text-end"><?= tk($o['value']) ?></td>
                <td class="text-end"><?php if (!$o['is_used']): ?><form method="post" onsubmit="return confirm('Delete this offer?')"><?= csrf() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="offer_id" value="<?= $o['offer_id'] ?>"><button class="btn btn-sm btn-link">Delete</button></form><?php endif; ?></td></tr>
        <?php endforeach; ?></tbody></table></div><?php if (!$offers): ?><p class="text-muted m-3">Nothing yet. Create your first one.</p><?php endif; ?></div></div>
</div>
<?php endif;
require __DIR__ . '/../includes/footer.php';
