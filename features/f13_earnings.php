<?php
// F13 — Technician earnings dashboard.
// Monthly totals of completed jobs and income per technician.
// A technician sees only their own earnings; an admin can pick any technician.
require __DIR__ . '/../includes/app.php';
require_login(['Technician', 'Admin']);

// ---- 1. Which technician? -------------------------------------------
$technicians = [];
if ($me['role'] === 'Admin') {
    $technicians = $pdo->query(
        "SELECT t.user_id, u.full_name
         FROM technicians t
         JOIN users u ON u.user_id = t.user_id
         ORDER BY u.full_name"
    )->fetchAll();
    $tech_id = (int)($_GET['tech'] ?? ($technicians[0]['user_id'] ?? 0));
} else {
    $tech_id = (int)$me['user_id'];
}

// ---- 2. Technician profile ------------------------------------------
$st = $pdo->prepare(
    "SELECT u.full_name, t.technician_type, t.experience_years, t.avg_rating, c.name AS company_name
     FROM technicians t
     JOIN users u                     ON u.user_id = t.user_id
     LEFT JOIN company_technicians ct ON ct.technician_id = t.user_id
     LEFT JOIN companies c            ON c.company_id = ct.company_id
     WHERE t.user_id = ?"
);
$st->execute([$tech_id]);
$tech = $st->fetch();
if (!$tech) {
    die('Technician not found.');
}

// ---- 3. Years that have completed jobs (for the year filter) --------
$st = $pdo->prepare(
    "SELECT DISTINCT YEAR(scheduled_date) AS y
     FROM service_requests
     WHERE technician_id = ? AND current_status = 'Completed'
     ORDER BY y DESC"
);
$st->execute([$tech_id]);
$years = array_column($st->fetchAll(), 'y');
if (!$years) {
    $years = [(int)date('Y')];
}
$year = (int)($_GET['year'] ?? $years[0]);

// ---- 4. Monthly totals for the chosen year (the core F13 query) ----
$st = $pdo->prepare(
    "SELECT MONTH(sr.scheduled_date)            AS m,
            COUNT(*)                            AS completed_jobs,
            SUM(sr.service_charge)              AS gross,
            COALESCE(SUM(p.discount_amount), 0) AS discounts,
            COALESCE(SUM(p.amount), 0)          AS income,
            SUM(p.payment_id IS NULL)           AS unpaid_jobs
     FROM service_requests sr
     LEFT JOIN payments p ON p.request_id = sr.request_id AND p.payment_status = 'Paid'
     WHERE sr.technician_id = ?
       AND sr.current_status = 'Completed'
       AND YEAR(sr.scheduled_date) = ?
     GROUP BY MONTH(sr.scheduled_date)
     ORDER BY m"
);
$st->execute([$tech_id, $year]);
$monthly = [];
foreach ($st->fetchAll() as $row) {
    $monthly[(int)$row['m']] = $row;
}

// Year totals and chart data (all 12 months, empty months = 0)
$total = ['completed_jobs' => 0, 'gross' => 0, 'discounts' => 0, 'income' => 0, 'unpaid_jobs' => 0];
$chart_labels = [];
$chart_income = [];
$chart_colors = [];
for ($m = 1; $m <= 12; $m++) {
    $chart_labels[] = date('M', mktime(0, 0, 0, $m, 1));
    $chart_income[] = isset($monthly[$m]) ? (float)$monthly[$m]['income'] : 0;
    $is_now = ($year == date('Y') && $m == date('n'));
    $chart_colors[] = $is_now ? '#f2b705' : '#1f6f78';
    if (isset($monthly[$m])) {
        foreach ($total as $k => $v) {
            $total[$k] += $monthly[$m][$k];
        }
    }
}

// ---- 5. This month -------------------------------------------------
$st = $pdo->prepare(
    "SELECT COUNT(*) AS jobs, COALESCE(SUM(p.amount), 0) AS income
     FROM service_requests sr
     LEFT JOIN payments p ON p.request_id = sr.request_id AND p.payment_status = 'Paid'
     WHERE sr.technician_id = ?
       AND sr.current_status = 'Completed'
       AND YEAR(sr.scheduled_date) = YEAR(CURDATE())
       AND MONTH(sr.scheduled_date) = MONTH(CURDATE())"
);
$st->execute([$tech_id]);
$this_month = $st->fetch();

// ---- 6. Recent completed jobs in the chosen year -------------------
$st = $pdo->prepare(
    "SELECT sr.request_id, sr.scheduled_date, s.name AS service_name, cu.full_name AS customer_name,
            sr.service_charge, p.discount_amount, p.amount, p.method
     FROM service_requests sr
     JOIN services s ON s.service_id = sr.service_id
     JOIN users cu   ON cu.user_id   = sr.customer_id
     LEFT JOIN payments p ON p.request_id = sr.request_id AND p.payment_status = 'Paid'
     WHERE sr.technician_id = ?
       AND sr.current_status = 'Completed'
       AND YEAR(sr.scheduled_date) = ?
     ORDER BY sr.scheduled_date DESC
     LIMIT 10"
);
$st->execute([$tech_id, $year]);
$recent = $st->fetchAll();

$page_title = 'Earnings';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
        <h1 class="mb-2"><?= $technicians ? e($tech['full_name']) . "'s earnings" : 'My earnings' ?></h1>
        <div class="d-flex flex-wrap gap-2">
            <span class="fm-chip"><i class="bi bi-person-badge"></i><?= e($tech['technician_type']) ?> technician</span>
            <?php if ($tech['company_name']): ?>
                <span class="fm-chip"><i class="bi bi-buildings"></i><?= e($tech['company_name']) ?></span>
            <?php endif; ?>
            <span class="fm-chip"><i class="bi bi-tools"></i><?= (int)$tech['experience_years'] ?> years experience</span>
        </div>
    </div>
    <form method="get" class="d-flex gap-2">
        <?php if ($technicians): ?>
            <select name="tech" class="form-select" aria-label="Technician" onchange="this.form.submit()">
                <?php foreach ($technicians as $t): ?>
                    <option value="<?= $t['user_id'] ?>" <?= $t['user_id'] == $tech_id ? 'selected' : '' ?>><?= e($t['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <select name="year" class="form-select" aria-label="Year" onchange="this.form.submit()">
            <?php foreach ($years as $y): ?>
                <option value="<?= $y ?>" <?= $y == $year ? 'selected' : '' ?>><?= $y ?></option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="card p-3 h-100">
        <span class="stat-label">Income in <?= $year ?></span>
        <span class="stat-value"><?= tk($total['income']) ?></span>
    </div></div>
    <div class="col-6 col-lg-3"><div class="card p-3 h-100">
        <span class="stat-label">Completed jobs in <?= $year ?></span>
        <span class="stat-value"><?= (int)$total['completed_jobs'] ?></span>
    </div></div>
    <div class="col-6 col-lg-3"><div class="card p-3 h-100">
        <span class="stat-label">This month</span>
        <span class="stat-value"><?= tk($this_month['income']) ?></span>
        <span class="small text-muted"><?= (int)$this_month['jobs'] ?> completed jobs</span>
    </div></div>
    <div class="col-6 col-lg-3"><div class="card p-3 h-100">
        <span class="stat-label">Average rating</span>
        <span class="stat-value"><?= number_format((float)$tech['avg_rating'], 2) ?> <small class="text-muted fs-6">/ 5</small></span>
    </div></div>
</div>

<div class="card p-3 mb-4">
    <h2 class="h6 mb-3">Monthly income, <?= $year ?></h2>
    <div class="chart-box"><canvas id="incomeChart"></canvas></div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card p-3 h-100">
            <h2 class="h6 mb-3">Monthly totals</h2>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr>
                        <th>Month</th><th class="text-end">Jobs</th><th class="text-end">Charged</th>
                        <th class="text-end">Discounts</th><th class="text-end">Income</th>
                    </tr></thead>
                    <tbody>
                    <?php if (!$monthly): ?>
                        <tr><td colspan="5" class="text-muted">No completed jobs in <?= $year ?>.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($monthly as $m => $r): ?>
                        <tr>
                            <td><?= date('F', mktime(0, 0, 0, $m, 1)) ?></td>
                            <td class="text-end"><?= (int)$r['completed_jobs'] ?></td>
                            <td class="text-end"><?= tk($r['gross']) ?></td>
                            <td class="text-end"><?= tk($r['discounts']) ?></td>
                            <td class="text-end fw-semibold"><?= tk($r['income']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <?php if ($monthly): ?>
                    <tfoot><tr class="fw-bold">
                        <td>Total</td>
                        <td class="text-end"><?= (int)$total['completed_jobs'] ?></td>
                        <td class="text-end"><?= tk($total['gross']) ?></td>
                        <td class="text-end"><?= tk($total['discounts']) ?></td>
                        <td class="text-end"><?= tk($total['income']) ?></td>
                    </tr></tfoot>
                    <?php endif; ?>
                </table>
            </div>
            <?php if ($total['unpaid_jobs'] > 0): ?>
                <p class="small text-muted mt-2 mb-0"><?= (int)$total['unpaid_jobs'] ?> completed job(s) not paid yet, so not counted as income.</p>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card p-3 h-100">
            <h2 class="h6 mb-3">Recent completed jobs</h2>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>#</th><th>Date</th><th>Service</th><th>Customer</th><th class="text-end">Paid</th></tr></thead>
                    <tbody>
                    <?php if (!$recent): ?>
                        <tr><td colspan="5" class="text-muted">No completed jobs yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($recent as $r): ?>
                        <tr>
                            <td><?= (int)$r['request_id'] ?></td>
                            <td><?= e(date('d M', strtotime($r['scheduled_date']))) ?></td>
                            <td><?= e($r['service_name']) ?></td>
                            <td><?= e($r['customer_name']) ?></td>
                            <td class="text-end">
                                <?php if ($r['amount'] === null): ?>
                                    <?= badge('Unpaid') ?>
                                <?php else: ?>
                                    <?= tk($r['amount']) ?> <span class="text-muted small"><?= e($r['method']) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="<?= BASE_URL ?>assets/vendor/chart.umd.js"></script>
<script>
Chart.defaults.font.family = 'Barlow, system-ui, sans-serif';
Chart.defaults.font.size = 13;
new Chart(document.getElementById('incomeChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($chart_labels) ?>,
        datasets: [{ label: 'Income (Tk)', data: <?= json_encode($chart_income) ?>,
                     // the current month is yellow, every other month is teal
                     backgroundColor: <?= json_encode($chart_colors) ?>, borderRadius: 3, maxBarThickness: 44 }]
    },
    options: {
        maintainAspectRatio: false,
        plugins: { legend: { display: false },
                   tooltip: { callbacks: { label: c => ' Tk ' + c.parsed.y.toLocaleString('en-IN') } } },
        scales: {
            y: { beginAtZero: true, grid: { color: '#e3e9e8' }, border: { display: false },
                 ticks: { color: '#5d7178', callback: v => 'Tk ' + v.toLocaleString('en-IN') } },
            x: { grid: { display: false }, ticks: { color: '#5d7178' } }
        }
    }
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
