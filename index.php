<?php
// index.php — home page: the features this user can open.
require __DIR__ . '/includes/app.php';
require_login();

$hour = (int)date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

$page_title = 'Home';
require __DIR__ . '/includes/header.php';
?>
<h1 class="mb-4"><?= $greeting ?>, <?= e(explode(' ', $me['full_name'])[0]) ?></h1>
<ul class="fm-tools">
    <?php foreach ($menu as [$code, $file, $roles, $icon, $title, $text]): ?>
        <li><a class="fm-tool" href="features/<?= $file ?>.php">
            <span class="fm-tool-icon"><i class="bi <?= $icon ?>"></i></span>
            <span><span class="fm-tool-title d-block"><?= e($title) ?></span><span class="text-muted"><?= e($text) ?></span></span>
            <span class="fm-tool-code"><?= $code ?></span>
        </a></li>
    <?php endforeach; ?>
</ul>
<?php require __DIR__ . '/includes/footer.php'; ?>
