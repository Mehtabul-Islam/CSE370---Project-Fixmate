<?php
// F5 — Technician registration and certificate upload. Visitors register; a logged-in technician manages the profile.
// Rule 2: a company technician must be linked to a company, and is listed only after uploading a certificate.
require __DIR__ . '/../includes/app.php';
if ($me) require_login(['Technician']);

$errors = [];
$action = post('action');
$services = query("SELECT s.service_id, s.name, c.name AS category FROM services s
                   JOIN service_categories c ON c.category_id = s.category_id ORDER BY c.category_id, s.name")->fetchAll();
$companies = query("SELECT company_id, name FROM companies ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);
$picked = array_intersect(array_map('intval', (array)($_POST['services'] ?? [])), array_column($services, 'service_id'));

function save_services(int $technician_id, array $service_ids): void {
    query("DELETE FROM technician_services WHERE technician_id = ?", [$technician_id]);
    foreach ($service_ids as $id) query("INSERT INTO technician_services (technician_id, service_id) VALUES (?, ?)", [$technician_id, $id]);
}

// ---------- Register: users + technicians + company or individual + services, together or not at all ----------
if (!$me && $action === 'register') {
    $type = post('type');
    $years = filter_var(post('years'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 60]]);
    $errors = check_account(post('full_name'), post('phone'), post('nid'), $_POST['password'] ?? '');
    if (!in_array($type, ['Company', 'Individual'], true))              $errors[] = 'Choose how you work: for a company, or on your own.';
    if ($type === 'Company' && !isset($companies[(int)post('company')])) $errors[] = 'Choose your company.';
    if ($years === false)                                               $errors[] = 'Enter your years of experience, from 0 to 60.';
    if (!$picked)                                                       $errors[] = 'Choose at least one service you perform.';
    if (!$errors) {
        try {
            $pdo->beginTransaction();
            query("INSERT INTO users (full_name, phone, password, role, nid) VALUES (?, ?, ?, 'Technician', ?)",
                  [post('full_name'), post('phone'), $_POST['password'], post('nid')]);
            $id = (int)$pdo->lastInsertId();
            query("INSERT INTO technicians (user_id, technician_type, experience_years) VALUES (?, ?, ?)", [$id, $type, $years]);
            if ($type === 'Company') query("INSERT INTO company_technicians (technician_id, company_id, joined_date) VALUES (?, ?, CURDATE())", [$id, (int)post('company')]);
            else                     query("INSERT INTO individual_technicians (technician_id) VALUES (?)", [$id]);
            save_services($id, $picked);
            $pdo->commit();
            log_in($id);
            flash('Your account is ready. Upload a certificate next, so customers can find you.');
            redirect('features/f05_technician.php');
        } catch (PDOException $ex) {
            $pdo->rollBack();
            $errors[] = db_error($ex);
        }
    }
}

// ---------- Change the list of services ----------
if ($me && $action === 'services') {
    if ($picked) {
        $pdo->beginTransaction();
        save_services($me['user_id'], $picked);
        $pdo->commit();
        flash('Your services are updated.');
        redirect('features/f05_technician.php');
    }
    $errors[] = 'Keep at least one service.';
}

// ---------- Upload a certificate: the file goes to uploads/, its path goes to the database ----------
if ($me && $action === 'certificate') {
    $file = $_FILES['file'] ?? ['error' => UPLOAD_ERR_NO_FILE];
    $issued = post('issue_date');
    if (post('title') === '')     $errors[] = 'Enter the certificate title.';
    if (post('institute') === '') $errors[] = 'Enter the training institute.';
    if (!strtotime($issued) || $issued > date('Y-m-d')) $errors[] = 'Enter an issue date that is not in the future.';
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = $file['error'] === UPLOAD_ERR_NO_FILE ? 'Choose the certificate file.' : 'The file could not be uploaded. Use one smaller than 2 MB.';
    } elseif ($file['size'] > 2 * 1024 * 1024) {
        $errors[] = 'The file is larger than 2 MB.';
    } else {
        // Look at the first bytes of the file, because a file name can lie
        $start = file_get_contents($file['tmp_name'], false, null, 0, 8);
        $ending = str_starts_with($start, '%PDF') ? 'pdf' : (str_starts_with($start, "\xFF\xD8\xFF") ? 'jpg' : (str_starts_with($start, "\x89PNG") ? 'png' : null));
        if (!$ending) $errors[] = 'Upload a PDF, JPG or PNG file.';
    }
    if (!$errors) {
        $path = "uploads/certificates/{$me['user_id']}_" . bin2hex(random_bytes(6)) . ".$ending";
        if (move_uploaded_file($file['tmp_name'], __DIR__ . "/../$path")) {
            query("INSERT INTO certificates (technician_id, title, training_institute, issue_date, file_path) VALUES (?, ?, ?, ?, ?)",
                  [$me['user_id'], post('title'), post('institute'), $issued, $path]);
            flash('Certificate uploaded.');
            redirect('features/f05_technician.php');
        }
        $errors[] = 'The file could not be saved. Check that the uploads/certificates folder exists.';
    }
}

function service_boxes(array $services, array $picked): void {
    $category = '';
    foreach ($services as $s) {
        if ($s['category'] !== $category) echo '<strong class="d-block mt-2">' . e($category = $s['category']) . '</strong>';
        echo '<label class="form-check"><input class="form-check-input" type="checkbox" name="services[]" value="' . $s['service_id'] . '"'
           . (in_array($s['service_id'], $picked) ? ' checked' : '') . '> ' . e($s['name']) . '</label>';
    }
}

$page_title = $me ? 'My profile' : 'Register';
require __DIR__ . '/../includes/header.php';

if (!$me): ?>
<div class="fm-narrow">
    <h1 class="mb-1">Register as a technician</h1>
    <p class="text-muted mb-4">Need something fixed instead? <a href="f01_customer.php">Register as a customer</a>.</p>
    <?php show_errors($errors); ?>
    <form method="post" class="card p-4">
        <?= csrf() ?><input type="hidden" name="action" value="register">
        <div class="row g-3 mb-3">
            <div class="col-sm-6"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" required maxlength="100" value="<?= e(post('full_name')) ?>"></div>
            <div class="col-sm-6"><label class="form-label" for="phone">Phone number</label><input class="form-control" id="phone" name="phone" required placeholder="01XXXXXXXXX" value="<?= e(post('phone')) ?>"></div>
            <div class="col-sm-6"><label class="form-label" for="nid">NID number</label><input class="form-control" id="nid" name="nid" required inputmode="numeric" value="<?= e(post('nid')) ?>"></div>
            <div class="col-sm-6"><label class="form-label" for="password">Password</label><input class="form-control" id="password" name="password" type="password" required minlength="6" autocomplete="new-password"></div>
            <div class="col-sm-6"><label class="form-label" for="type">How do you work?</label>
                <select class="form-select" id="type" name="type"><option value="Individual">On my own</option><option value="Company" <?= post('type') === 'Company' ? 'selected' : '' ?>>For a company</option></select></div>
            <div class="col-sm-6"><label class="form-label" for="years">Years of experience</label><input class="form-control" id="years" name="years" type="number" min="0" max="60" required value="<?= e(post('years')) ?>"></div>
            <div class="col-12" id="company-box"><label class="form-label" for="company">Company</label>
                <select class="form-select" id="company" name="company"><option value="">Choose your company</option>
                    <?php foreach ($companies as $id => $name): ?><option value="<?= $id ?>" <?= (int)post('company') === $id ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></div>
        </div>
        <span class="form-label">Services you perform</span>
        <div class="mb-4"><?php service_boxes($services, $picked); ?></div>
        <button class="btn btn-primary">Create account</button>
    </form>
</div>
<script>
const type = document.getElementById('type'), box = document.getElementById('company-box');
const show = () => box.hidden = type.value !== 'Company';
type.onchange = show; show();
</script>
<?php else:
    $t = query("SELECT t.*, u.nid, c.name AS company FROM technicians t JOIN users u ON u.user_id = t.user_id
                LEFT JOIN company_technicians ct ON ct.technician_id = t.user_id
                LEFT JOIN companies c ON c.company_id = ct.company_id WHERE t.user_id = ?", [$me['user_id']])->fetch();
    $certificates = query("SELECT * FROM certificates WHERE technician_id = ? ORDER BY issue_date DESC", [$me['user_id']])->fetchAll();
    $current = query("SELECT service_id FROM technician_services WHERE technician_id = ?", [$me['user_id']])->fetchAll(PDO::FETCH_COLUMN); ?>
<h1 class="mb-4">My profile</h1>
<?php show_errors($errors); ?>
<?php if (!$certificates): ?><div class="alert alert-info">Customers cannot see you yet. Upload at least one certificate to be listed.</div><?php endif; ?>
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card p-4 mb-4"><h2 class="h5">Your details</h2>
            <dl class="fm-facts mb-0"><dt>Name</dt><dd><?= e($me['full_name']) ?></dd><dt>Phone</dt><dd><?= e($me['phone']) ?></dd><dt>NID</dt><dd><?= e($t['nid']) ?></dd>
                <dt>Works</dt><dd><?= $t['company'] ? 'For ' . e($t['company']) : 'On their own' ?></dd><dt>Experience</dt><dd><?= $t['experience_years'] ?> years</dd></dl></div>
        <form method="post" class="card p-4"><?= csrf() ?><input type="hidden" name="action" value="services">
            <h2 class="h5 mb-0">Services you perform</h2><div class="mb-3"><?php service_boxes($services, $picked ?: $current); ?></div>
            <div><button class="btn btn-outline-primary">Save services</button></div></form>
    </div>
    <div class="col-lg-7"><div class="card p-4">
        <h2 class="h5">Certificates</h2>
        <ul class="fm-rows mb-4">
            <?php foreach ($certificates as $c): ?><li><span><strong><?= e($c['title']) ?></strong><br><span class="text-muted"><?= e($c['training_institute']) ?>, <?= show_date($c['issue_date']) ?></span></span><a href="../<?= e($c['file_path']) ?>" target="_blank">Open file</a></li><?php endforeach; ?>
        </ul>
        <h3 class="h6">Upload a certificate</h3>
        <form method="post" enctype="multipart/form-data"><?= csrf() ?><input type="hidden" name="action" value="certificate">
            <div class="row g-3">
                <div class="col-sm-6"><label class="form-label" for="title">Title</label><input class="form-control" id="title" name="title" required maxlength="120" value="<?= e(post('title')) ?>"></div>
                <div class="col-sm-6"><label class="form-label" for="institute">Training institute</label><input class="form-control" id="institute" name="institute" required maxlength="120" value="<?= e(post('institute')) ?>"></div>
                <div class="col-sm-6"><label class="form-label" for="issue_date">Issue date</label><input class="form-control" id="issue_date" name="issue_date" type="date" required max="<?= date('Y-m-d') ?>" value="<?= e(post('issue_date')) ?>"></div>
                <div class="col-sm-6"><label class="form-label" for="file">File (PDF, JPG or PNG, up to 2 MB)</label><input class="form-control" id="file" name="file" type="file" accept=".pdf,.jpg,.jpeg,.png" required></div>
                <div class="col-12"><button class="btn btn-primary">Upload certificate</button></div>
            </div></form>
    </div></div>
</div>
<?php endif;
require __DIR__ . '/../includes/footer.php';
