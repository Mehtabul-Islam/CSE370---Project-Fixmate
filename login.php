<?php
// login.php — part of F1. Phone and password for every role; only Active accounts get in (rule 11).
require __DIR__ . '/includes/app.php';
if ($me) redirect('index.php');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = query("SELECT user_id, password, account_status FROM users WHERE phone = ?", [post('phone')])->fetch();
    if (!$user || $user['password'] !== ($_POST['password'] ?? '')) {      // plain-text passwords: team decision
        $errors[] = 'That phone number and password do not match. Check both and try again.';
    } elseif ($user['account_status'] !== 'Active') {
        $errors[] = 'This account is ' . strtolower($user['account_status']) . ', so it cannot log in.';
    } else {
        log_in($user['user_id']);
        redirect('index.php');
    }
}

$page_title = 'Log in';
require __DIR__ . '/includes/header.php';
?>
<div class="fm-login">
    <section class="fm-login-side">
        <h1>Fix it this week.</h1>
        <p>Book a certified plumber, electrician or AC technician in Dhaka, and follow the job from booking to payment.</p>
        <ul>
            <li><i class="bi bi-patch-check-fill"></i>Only technicians with a certificate are listed</li>
            <li><i class="bi bi-calendar-check-fill"></i>Book a time slot that suits you</li>
            <li><i class="bi bi-cash-coin"></i>Pay by bKash, Nagad, card or cash</li>
        </ul>
        <div class="fm-tape" aria-hidden="true"></div>
    </section>
    <section class="fm-login-form">
        <h2>Log in</h2>
        <?php show_errors($errors); ?>
        <form method="post">
            <?= csrf() ?>
            <label class="form-label" for="phone">Phone number</label>
            <input class="form-control mb-3" id="phone" name="phone" inputmode="tel" autocomplete="username" placeholder="01XXXXXXXXX" required value="<?= e(post('phone')) ?>">
            <label class="form-label" for="password">Password</label>
            <input class="form-control mb-4" id="password" name="password" type="password" autocomplete="current-password" required>
            <button class="btn btn-primary w-100 py-2">Log in</button>
        </form>
        <p class="mt-4 mb-0">New here? Register as a <a href="features/f01_customer.php">customer</a> or a <a href="features/f05_technician.php">technician</a>.</p>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
