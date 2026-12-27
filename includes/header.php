<?php
// includes/header.php — top of every page. Set $page_title before including it.
$menu = array_filter(require __DIR__ . '/menu.php', fn($f) => $me && in_array($me['role'], $f[2], true));
$here = basename($_SERVER['SCRIPT_NAME'], '.php');
$unread = $me ? query("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL", [$me['user_id']])->fetchColumn() : 0;
$account = ['Customer' => 'features/f01_customer.php', 'Technician' => 'features/f05_technician.php'][$me['role'] ?? ''] ?? 'index.php';
$in_corner = ['f12_notifications', 'f01_customer', 'f05_technician'];   // reached from the bell and the name instead
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($page_title) ?> | FixMate</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%23f2b705'/%3E%3Ctext x='16' y='23' font-family='Arial' font-weight='700' font-size='19' text-anchor='middle' fill='%2312343b'%3EF%3C/text%3E%3C/svg%3E">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/vendor/icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/style.css">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark fm-nav">
    <div class="container">
        <a class="fm-brand me-3" href="<?= BASE_URL ?>index.php">
            <span class="fm-brand-mark"><i class="bi bi-wrench-adjustable"></i></span>FixMate
        </a>
        <?php if ($me): ?>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav" aria-controls="nav" aria-expanded="false" aria-label="Open menu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="nav">
            <ul class="navbar-nav me-auto">
                <?php foreach ($menu as [$code, $file, $roles, $icon, $title]): if (in_array($file, $in_corner)) continue; ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $here === $file ? 'active' : '' ?>" <?= $here === $file ? 'aria-current="page"' : '' ?>
                           href="<?= BASE_URL ?>features/<?= $file ?>.php"><?= e($title) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="d-flex align-items-center gap-3 py-2 py-lg-0">
                <a class="fm-bell" href="<?= BASE_URL ?>features/f12_notifications.php" aria-label="Notifications, <?= $unread ?> unread">
                    <i class="bi bi-bell"></i><?php if ($unread): ?><span><?= $unread ?></span><?php endif; ?>
                </a>
                <a class="fm-user" href="<?= BASE_URL . $account ?>"><strong><?= e($me['full_name']) ?></strong><small><?= e($me['role']) ?></small></a>
                <a class="btn btn-sm btn-fm-logout" href="<?= BASE_URL ?>logout.php">Log out</a>
            </div>
        </div>
        <?php endif; ?>
    </div>
</nav>
<div class="fm-tape" aria-hidden="true"></div>
<main class="container py-4 py-lg-5">
<?php foreach ($_SESSION['flash'] ?? [] as [$message, $type]): ?>
    <div class="alert alert-<?= e($type) ?>" role="alert"><?= e($message) ?></div>
<?php endforeach; unset($_SESSION['flash']); ?>
