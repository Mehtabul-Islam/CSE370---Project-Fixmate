<?php
// F8 — Admin monitoring: platform-wide booking history with filters, and the audit log.
// Rule 12: the audit log is written by the database triggers, so no page can forget it.
require __DIR__ . '/../includes/app.php';
require_login(['Admin']);
const STATUSES = ['Pending', 'Accepted', 'On_The_Way', 'Inspecting', 'In_Progress', 'Completed', 'Cancelled'];
const AREAS = ['service_requests' => 'Bookings', 'payments' => 'Payments', 'disputes' => 'Disputes'];

$view = ($_GET['view'] ?? '') === 'audit' ? 'audit' : 'bookings';
$get = fn($name) => is_string($_GET[$name] ?? null) ? trim($_GET[$name]) : '';
[$status, $category, $from, $to, $name, $area] = array_map($get, ['status', 'category', 'from', 'to', 'name', 'area']);

// A filter joins the WHERE only when it was used. Values always go in through ? marks.
$where = []; $values = [];
$filter = function (bool $used, string $sql, ...$v) use (&$where, &$values) {
    if ($used) { $where[] = $sql; array_push($values, ...$v); }
};
if ($view === 'bookings') {
    $filter(in_array($status, STATUSES, true), 'r.current_status = ?', $status);
    $filter(ctype_digit($category), 's.category_id = ?', $category);
    $filter((bool)strtotime($from), 'r.scheduled_date >= ?', $from);
    $filter((bool)strtotime($to), 'r.scheduled_date <= ?', $to);
    $filter($name !== '', '(c.full_name LIKE ? OR t.full_name LIKE ?)', "%$name%", "%$name%");
    $rows = query("SELECT r.*, s.name AS service_name, k.name AS category, c.full_name AS customer, t.full_name AS technician, p.amount
                   FROM service_requests r
                   JOIN services s           ON s.service_id = r.service_id
                   JOIN service_categories k ON k.category_id = s.category_id
                   JOIN users c              ON c.user_id = r.customer_id
                   JOIN users t              ON t.user_id = r.technician_id
                   LEFT JOIN payments p      ON p.request_id = r.request_id
                   " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
                   ORDER BY r.scheduled_date DESC, r.request_id DESC LIMIT 200", $values)->fetchAll();
    $categories = query("SELECT category_id, name FROM service_categories ORDER BY category_id")->fetchAll(PDO::FETCH_KEY_PAIR);
} else {
    $filter(isset(AREAS[$area]), 'a.table_name = ?', $area);
    $filter((bool)strtotime($from), 'a.logged_at >= ?', $from);
    $filter((bool)strtotime($to), 'a.logged_at < ? + INTERVAL 1 DAY', $to);
    $filter($name !== '', 'u.full_name LIKE ?', "%$name%");
    $rows = query("SELECT a.*, u.full_name, u.role FROM audit_logs a JOIN users u ON u.user_id = a.performed_by
                   " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
                   ORDER BY a.logged_at DESC, a.log_id DESC LIMIT 200", $values)->fetchAll();
}

$page_title = 'Monitor';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="mb-3">Monitor</h1>
<ul class="nav fm-tabs mb-4">
    <li><a class="<?= $view === 'bookings' ? 'active' : '' ?>" href="f08_monitor.php">Booking history</a></li>
    <li><a class="<?= $view === 'audit' ? 'active' : '' ?>" href="?view=audit">Audit log</a></li>
</ul>
<form class="fm-filters">
    <input type="hidden" name="view" value="<?= $view ?>">
    <?php if ($view === 'bookings'): ?>
        <select class="form-select" name="status" aria-label="Status"><option value="">Any status</option><?php foreach (STATUSES as $s): ?><option value="<?= $s ?>" <?= $s === $status ? 'selected' : '' ?>><?= label($s) ?></option><?php endforeach; ?></select>
        <select class="form-select" name="category" aria-label="Category"><option value="">Any category</option><?php foreach ($categories as $id => $text): ?><option value="<?= $id ?>" <?= (string)$id === $category ? 'selected' : '' ?>><?= e($text) ?></option><?php endforeach; ?></select>
    <?php else: ?>
        <select class="form-select" name="area" aria-label="Kind of change"><option value="">All changes</option><?php foreach (AREAS as $key => $text): ?><option value="<?= $key ?>" <?= $key === $area ? 'selected' : '' ?>><?= $text ?></option><?php endforeach; ?></select>
    <?php endif; ?>
    <input class="form-control" type="date" name="from" aria-label="From date" value="<?= e($from) ?>"><input class="form-control" type="date" name="to" aria-label="To date" value="<?= e($to) ?>">
    <input class="form-control" name="name" placeholder="Person's name" aria-label="Person's name" value="<?= e($name) ?>">
    <button class="btn btn-outline-primary">Filter</button><a class="btn btn-link" href="?view=<?= $view ?>">Clear</a>
</form>
<p class="text-muted"><?= count($rows) ?> <?= $view === 'bookings' ? 'bookings' : 'entries' ?><?= count($rows) === 200 ? ' (the newest 200)' : '' ?></p>
<div class="card p-3"><div class="table-responsive"><table class="table mb-0">
<?php if ($view === 'bookings'): ?>
    <thead><tr><th>Booking</th><th>Date</th><th>Service</th><th>Customer</th><th>Technician</th><th>Status</th><th class="text-end">Charge</th><th class="text-end">Paid</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
        <tr><td><a href="f07_jobs.php?request=<?= $r['request_id'] ?>">#<?= $r['request_id'] ?></a></td><td><?= show_date($r['scheduled_date']) ?></td><td><?= e($r['service_name']) ?><br><span class="text-muted small"><?= e($r['category']) ?></span></td><td><?= e($r['customer']) ?></td><td><?= e($r['technician']) ?></td><td><?= badge($r['current_status']) ?></td>
            <td class="text-end"><?= tk($r['service_charge']) ?></td><td class="text-end"><?= $r['amount'] !== null ? tk($r['amount']) : '' ?></td></tr>
    <?php endforeach; ?></tbody>
<?php else: ?>
    <thead><tr><th>When</th><th>Who</th><th>What</th><th>Record</th></tr></thead><tbody>
    <?php foreach ($rows as $a): ?>
        <tr><td><?= show_moment($a['logged_at']) ?></td><td><?= e($a['full_name']) ?> <span class="text-muted small"><?= e($a['role']) ?></span></td><td><?= label(ucfirst(strtolower($a['action']))) ?></td><td><?= e($a['table_name']) ?> #<?= $a['record_id'] ?></td></tr>
    <?php endforeach; ?></tbody>
<?php endif; ?>
</table></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
