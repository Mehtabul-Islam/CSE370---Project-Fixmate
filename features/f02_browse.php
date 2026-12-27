<?php
// F2 — Service categories and technician browsing. Three steps in one page:
//   f02_browse.php  ->  ?category=1 (its services)  ->  ?service=1 (its technicians)
// Rule 2: only technicians with a certificate that names a training institute are listed.
require __DIR__ . '/../includes/app.php';
require_login(['Customer', 'Admin']);

$category_id = (int)($_GET['category'] ?? 0);
$service_id  = (int)($_GET['service'] ?? 0);
$max_price   = $_GET['max_price'] ?? '';
$type        = $_GET['type'] ?? '';
$min_rating  = $_GET['min_rating'] ?? '';

$service  = $service_id ? query("SELECT * FROM services WHERE service_id = ?", [$service_id])->fetch() : null;
$category = $category_id && !$service ? query("SELECT * FROM service_categories WHERE category_id = ?", [$category_id])->fetch() : null;

if ($service) {
    // Step 3: technicians for one service. A filter is added only when it was chosen.
    $sql = "SELECT u.user_id, u.full_name, t.technician_type, t.experience_years, t.avg_rating,
                   c.company_id, c.name AS company_name,
                   (SELECT COUNT(*) FROM reviews v JOIN service_requests r ON r.request_id = v.request_id
                    WHERE r.technician_id = t.user_id) AS review_count
            FROM technician_services ts
            JOIN technicians t ON t.user_id = ts.technician_id
            JOIN users u       ON u.user_id = t.user_id
            LEFT JOIN company_technicians ct ON ct.technician_id = t.user_id
            LEFT JOIN companies c            ON c.company_id = ct.company_id
            WHERE ts.service_id = ?
              AND u.account_status = 'Active'
              AND EXISTS (SELECT 1 FROM certificates ce
                          WHERE ce.technician_id = t.user_id AND ce.training_institute <> '')";
    $values = [$service_id];
    if ($type === 'Company' || $type === 'Individual') { $sql .= " AND t.technician_type = ?"; $values[] = $type; }
    if (is_numeric($min_rating))                       { $sql .= " AND t.avg_rating >= ?";     $values[] = $min_rating; }
    $technicians = query($sql . " ORDER BY t.avg_rating DESC, u.full_name", $values)->fetchAll();
} elseif ($category) {
    // Step 2: services of one category, with the price filter
    $sql = "SELECT * FROM services WHERE category_id = ?";
    $values = [$category_id];
    if (is_numeric($max_price)) { $sql .= " AND base_inspection_fee <= ?"; $values[] = $max_price; }
    $services = query($sql . " ORDER BY base_inspection_fee", $values)->fetchAll();
} else {
    // Step 1: the categories, each with its number of services
    $categories = query("SELECT c.*, (SELECT COUNT(*) FROM services s WHERE s.category_id = c.category_id) AS service_count
                         FROM service_categories c ORDER BY c.category_id")->fetchAll();
}

$page_title = 'Find a technician';
require __DIR__ . '/../includes/header.php';

if ($service): ?>
    <a href="?category=<?= $service['category_id'] ?>">Back to services</a>
    <h1 class="mt-2 mb-1"><?= e($service['name']) ?></h1>
    <p class="text-muted">Inspection fee <?= tk($service['base_inspection_fee']) ?></p>
    <form class="fm-filters">
        <input type="hidden" name="service" value="<?= $service_id ?>">
        <select name="type" class="form-select" aria-label="Technician type">
            <option value="">Any type</option>
            <?php foreach (['Company', 'Individual'] as $t): ?><option <?= $type === $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
        </select>
        <select name="min_rating" class="form-select" aria-label="Lowest rating">
            <option value="">Any rating</option>
            <?php foreach (['3', '4', '4.5'] as $r): ?><option value="<?= $r ?>" <?= $min_rating === $r ? 'selected' : '' ?>><?= $r ?> stars or more</option><?php endforeach; ?>
        </select>
        <button class="btn btn-outline-primary">Filter</button>
        <a class="btn btn-link" href="?service=<?= $service_id ?>">Clear</a>
    </form>
    <?php if (!$technicians): ?><div class="alert alert-info">No technician matches. Clear the filters to see everyone.</div><?php endif; ?>
    <?php foreach ($technicians as $t):
        $certificates = query("SELECT * FROM certificates WHERE technician_id = ? ORDER BY issue_date DESC", [$t['user_id']])->fetchAll();
        $offers = query("SELECT * FROM offers WHERE (company_id = ? OR individual_id = ?) AND is_used = 0 AND expiry_date >= CURDATE()",
                        [$t['company_id'], $t['user_id']])->fetchAll(); ?>
        <div class="card p-4 mb-3">
            <div class="d-flex flex-wrap justify-content-between gap-3">
                <div>
                    <h2 class="h5 mb-1"><?= e($t['full_name']) ?></h2>
                    <p class="text-muted mb-2"><?= $t['company_name'] ? e($t['company_name']) : 'Individual technician' ?>, <?= $t['experience_years'] ?> years of experience</p>
                </div>
                <div class="text-end">
                    <strong><i class="bi bi-star-fill fm-star"></i> <?= $t['review_count'] ? number_format($t['avg_rating'], 1) : 'New' ?></strong>
                    <div class="text-muted small"><?= $t['review_count'] ?> review<?= $t['review_count'] == 1 ? '' : 's' ?></div>
                </div>
            </div>
            <?php foreach ($certificates as $c): ?>
                <div><i class="bi bi-patch-check-fill fm-ok"></i> <a href="../<?= e($c['file_path']) ?>" target="_blank"><?= e($c['title']) ?></a>, <?= e($c['training_institute']) ?></div>
            <?php endforeach; ?>
            <?php foreach ($offers as $o): ?>
                <div><i class="bi bi-ticket-perforated-fill fm-star"></i> <?= $o['offer_type'] ?> <strong><?= e($o['code']) ?></strong>: <?= tk($o['value']) ?> off until <?= show_date($o['expiry_date']) ?></div>
            <?php endforeach; ?>
            <?php if ($me['role'] === 'Customer'): ?>
                <div class="mt-3"><a class="btn btn-primary" href="f03_bookings.php?technician=<?= $t['user_id'] ?>&service=<?= $service_id ?>">Choose a time</a></div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

<?php elseif ($category): ?>
    <a href="f02_browse.php">Back to categories</a>
    <h1 class="mt-2 mb-3"><?= e($category['name']) ?></h1>
    <form class="fm-filters">
        <input type="hidden" name="category" value="<?= $category_id ?>">
        <input type="number" name="max_price" class="form-control" placeholder="Highest fee" aria-label="Highest fee" value="<?= e($max_price) ?>">
        <button class="btn btn-outline-primary">Filter</button>
        <a class="btn btn-link" href="?category=<?= $category_id ?>">Clear</a>
    </form>
    <?php if (!$services): ?><div class="alert alert-info">No service at that price. Raise the highest fee or clear the filter.</div><?php endif; ?>
    <div class="list-group">
        <?php foreach ($services as $s): ?>
            <a class="list-group-item list-group-item-action d-flex justify-content-between" href="?service=<?= $s['service_id'] ?>"><span><?= e($s['name']) ?></span><strong><?= tk($s['base_inspection_fee']) ?></strong></a>
        <?php endforeach; ?>
    </div>

<?php else: ?>
    <h1 class="mb-4">What needs fixing?</h1>
    <div class="row g-3">
        <?php $icons = ['Plumber' => 'bi-droplet', 'Electrician' => 'bi-lightning-charge', 'AC Technician' => 'bi-snow'];
        foreach ($categories as $c): ?>
            <div class="col-6 col-lg-3"><a class="card p-4 h-100 text-decoration-none" href="?category=<?= $c['category_id'] ?>">
                <span class="fm-tool-icon mb-3"><i class="bi <?= $icons[$c['name']] ?? 'bi-tools' ?>"></i></span>
                <span class="h5 mb-1"><?= e($c['name']) ?></span><span class="text-muted"><?= $c['service_count'] ?> services</span>
            </a></div>
        <?php endforeach; ?>
    </div>
<?php endif;
require __DIR__ . '/../includes/footer.php';
