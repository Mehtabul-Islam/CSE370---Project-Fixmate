<?php
// F1 — Customer account. Visitors register here; a logged-in customer sees their details and addresses.
// Tables: users, customers, customer_addresses. Rule 1: phone and NID are unique (UNIQUE in the database).
require __DIR__ . '/../includes/app.php';
if ($me) require_login(['Customer']);

$errors = [];
$action = post('action');

// Reads the address boxes of the form and skips empty rows
function read_addresses(): array {
    $rows = [];
    foreach ((array)($_POST['area'] ?? []) as $i => $area) {
        $row = array_map(fn($f) => trim((string)($_POST[$f][$i] ?? '')), ['area', 'street', 'city', 'details']);
        if (implode('', [$row[0], $row[1], $row[3]]) !== '') $rows[] = $row;
    }
    return $rows;
}
function check_addresses(array $rows): array {
    if (!$rows) return ['Add at least one address.'];
    foreach ($rows as [$area, $street, $city]) {
        if ($area === '' || $street === '' || $city === '') return ['Every address needs an area, a street and a city.'];
    }
    return [];
}
function save_addresses(int $customer_id, array $rows): void {
    foreach ($rows as [$area, $street, $city, $details]) {
        query("INSERT INTO customer_addresses (customer_id, address_no, area, street, city, details)
               SELECT ?, COALESCE(MAX(address_no), 0) + 1, ?, ?, ?, NULLIF(?, '')
               FROM customer_addresses WHERE customer_id = ?",
              [$customer_id, $area, $street, $city, $details, $customer_id]);
    }
}

// ---------- Register: users + customers + addresses are saved together or not at all ----------
if (!$me && $action === 'register') {
    $addresses = read_addresses();
    $errors = array_merge(check_account(post('full_name'), post('phone'), post('nid'), $_POST['password'] ?? ''), check_addresses($addresses));
    if (!$errors) {
        try {
            $pdo->beginTransaction();
            query("INSERT INTO users (full_name, phone, password, role, nid) VALUES (?, ?, ?, 'Customer', ?)",
                  [post('full_name'), post('phone'), $_POST['password'], post('nid')]);
            $id = (int)$pdo->lastInsertId();
            query("INSERT INTO customers (user_id) VALUES (?)", [$id]);
            save_addresses($id, $addresses);
            $pdo->commit();
            log_in($id);
            flash('Your account is ready. Pick a service to make your first booking.');
            redirect('features/f02_browse.php');
        } catch (PDOException $ex) {
            $pdo->rollBack();
            $errors[] = db_error($ex);
        }
    }
}

// ---------- Logged in: add or remove an address ----------
if ($me && $action === 'add_address') {
    $addresses = read_addresses();
    $errors = check_addresses($addresses);
    if (!$errors) {
        save_addresses($me['user_id'], $addresses);
        flash('Address added.');
        redirect('features/f01_customer.php');
    }
}
if ($me && $action === 'remove_address') {
    if (query("SELECT COUNT(*) FROM customer_addresses WHERE customer_id = ?", [$me['user_id']])->fetchColumn() > 1) {
        query("DELETE FROM customer_addresses WHERE customer_id = ? AND address_no = ?", [$me['user_id'], (int)post('address_no')]);
        flash('Address removed.');
    } else {
        flash('Keep at least one address, so technicians know where to go.', 'danger');
    }
    redirect('features/f01_customer.php');
}

function address_fields(): void { ?>
    <div class="row g-2 address-row mb-3">
        <div class="col-sm-6"><input class="form-control" name="area[]" placeholder="Area, e.g. Mohammadpur" aria-label="Area" maxlength="60"></div>
        <div class="col-sm-6"><input class="form-control" name="street[]" placeholder="House and road" aria-label="House and road" maxlength="100"></div>
        <div class="col-sm-6"><input class="form-control" name="city[]" value="Dhaka" aria-label="City" maxlength="40"></div>
        <div class="col-sm-6"><input class="form-control" name="details[]" placeholder="Flat or floor (optional)" aria-label="Flat or floor" maxlength="150"></div>
    </div>
<?php }

$page_title = $me ? 'My account' : 'Register';
require __DIR__ . '/../includes/header.php';

if (!$me): ?>
<div class="fm-narrow">
    <h1 class="mb-1">Register as a customer</h1>
    <p class="text-muted mb-4">Fixing things for a living? <a href="f05_technician.php">Register as a technician</a>.</p>
    <?php show_errors($errors); ?>
    <form method="post" class="card p-4">
        <?= csrf() ?><input type="hidden" name="action" value="register">
        <div class="row g-3 mb-4">
            <div class="col-sm-6"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" required maxlength="100" value="<?= e(post('full_name')) ?>"></div>
            <div class="col-sm-6"><label class="form-label" for="phone">Phone number</label><input class="form-control" id="phone" name="phone" required placeholder="01XXXXXXXXX" value="<?= e(post('phone')) ?>"></div>
            <div class="col-sm-6"><label class="form-label" for="nid">NID number</label><input class="form-control" id="nid" name="nid" required inputmode="numeric" value="<?= e(post('nid')) ?>"></div>
            <div class="col-sm-6"><label class="form-label" for="password">Password</label><input class="form-control" id="password" name="password" type="password" required minlength="6" autocomplete="new-password"></div>
        </div>
        <h2 class="h5">Your addresses</h2>
        <div id="addresses"><?php address_fields(); ?></div>
        <div><button type="button" class="btn btn-sm btn-outline-primary mb-4" id="more">Add another address</button></div>
        <button class="btn btn-primary">Create account</button>
    </form>
</div>
<script>
document.getElementById('more').onclick = () => {
    const box = document.getElementById('addresses');
    const row = box.firstElementChild.cloneNode(true);
    row.querySelectorAll('input').forEach(i => { if (i.name !== 'city[]') i.value = ''; });
    box.append(row);
};
</script>
<?php else:
    $nid = query("SELECT nid FROM users WHERE user_id = ?", [$me['user_id']])->fetchColumn();
    $addresses = query("SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY address_no", [$me['user_id']])->fetchAll(); ?>
<h1 class="mb-4">My account</h1>
<?php show_errors($errors); ?>
<div class="row g-4">
    <div class="col-lg-5"><div class="card p-4">
        <h2 class="h5">Your details</h2>
        <dl class="fm-facts mb-0"><dt>Name</dt><dd><?= e($me['full_name']) ?></dd><dt>Phone</dt><dd><?= e($me['phone']) ?></dd><dt>NID</dt><dd><?= e($nid) ?></dd></dl>
    </div></div>
    <div class="col-lg-7"><div class="card p-4">
        <h2 class="h5">Your addresses</h2>
        <ul class="fm-rows mb-4">
            <?php foreach ($addresses as $a): ?>
                <li><span><?= e(implode(', ', array_filter([$a['details'], $a['street'], $a['area'], $a['city']]))) ?></span>
                    <form method="post"><?= csrf() ?><input type="hidden" name="action" value="remove_address"><input type="hidden" name="address_no" value="<?= $a['address_no'] ?>"><button class="btn btn-sm btn-link">Remove</button></form></li>
            <?php endforeach; ?>
        </ul>
        <h3 class="h6">Add an address</h3>
        <form method="post"><?= csrf() ?><input type="hidden" name="action" value="add_address"><?php address_fields(); ?><button class="btn btn-outline-primary">Add address</button></form>
    </div></div>
</div>
<?php endif;
require __DIR__ . '/../includes/footer.php';
