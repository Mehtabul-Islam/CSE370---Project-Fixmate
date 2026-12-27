<?php
// logout.php — ends the session.
require __DIR__ . '/includes/app.php';
$_SESSION = [];
session_destroy();
redirect('login.php');
