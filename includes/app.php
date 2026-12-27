<?php
// includes/app.php — loaded first by every page:
// session, database connection, the logged-in user, and small helpers.

date_default_timezone_set('Asia/Dhaka');
session_start();

// The website's address, worked out automatically, so the project folder can have any name
$folder = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
if (basename($folder) === 'features') $folder = dirname($folder);
define('BASE_URL', str_replace(' ', '%20', rtrim(str_replace('\\', '/', $folder), '/')) . '/');

// ---------- Database (PDO, no ORM) ----------
$config = require __DIR__ . '/config.php';
try {
    $pdo = new PDO(
        "mysql:host={$config['host']};port={$config['port']};dbname={$config['name']};charset=utf8mb4",
        $config['user'], $config['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $pdo->exec("SET time_zone = '+06:00'");
} catch (PDOException $ex) {
    die('<h2>FixMate cannot reach the database</h2><ol>
         <li>Start <b>MySQL</b> in the XAMPP Control Panel.</li>
         <li>In phpMyAdmin, import <b>database/fixmate_db.sql</b>.</li>
         <li>If MySQL has a password or another port, set it in <b>includes/config.php</b>.</li></ol>');
}

// Runs one SQL statement safely. Values fill the ? marks and never become part of the SQL text.
//   query("SELECT * FROM users WHERE phone = ?", [$phone])->fetch();
function query(string $sql, array $values = []): PDOStatement {
    global $pdo;
    $st = $pdo->prepare($sql);
    $st->execute($values);
    return $st;
}

// ---------- The logged-in user ($me), or null ----------
$me = null;
if (!empty($_SESSION['user_id'])) {
    $me = query("SELECT user_id, full_name, phone, role FROM users
                 WHERE user_id = ? AND account_status = 'Active'", [$_SESSION['user_id']])->fetch() ?: null;
    if (!$me) unset($_SESSION['user_id']);          // suspended or deleted: logged out at once
}
query("SET @app_user_id = ?", [$me['user_id'] ?? null]);   // the triggers write this in audit_logs

// First line of every protected page. $roles = who may open it.
function require_login(array $roles = []): void {
    global $me;
    if (!$me) redirect('login.php');
    if ($roles && !in_array($me['role'], $roles, true)) {
        flash('You do not have access to that page.', 'danger');
        redirect('index.php');
    }
}

function log_in(int $user_id): void {
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user_id;
}

// ---------- Moving between pages ----------
function redirect(string $page): never {
    header('Location: ' . BASE_URL . $page);
    exit;
}

// A message shown once, on the next page
function flash(string $message, string $type = 'success'): void {
    $_SESSION['flash'][] = [$message, $type];
}

// ---------- Forms: a secret token proves the form came from this website ----------
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
function csrf(): string {
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
    flash('That form expired, or the file was too large. Please try again.', 'danger');
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// Reads one text field from a submitted form
function post(string $name): string {
    return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
}

// Turns a database error into a sentence for the user
function db_error(PDOException $ex): string {
    [$state, $code, $text] = $ex->errorInfo + [null, null, ''];
    if ($state === '45000') return $text;                                   // written in our own triggers
    if ($code == 1062 && str_contains($text, 'uq_users_phone')) return 'That phone number is already registered.';
    if ($code == 1062 && str_contains($text, 'uq_users_nid'))   return 'That NID is already registered.';
    if ($code == 1062 && str_contains($text, 'uq_offers_code')) return 'That offer code is already taken.';
    if ($code == 1062) return 'This was already saved.';
    return 'Something went wrong. Nothing was saved, please try again.';
}

// Checks shared by both registration forms (F1 and F5)
function check_account(string $name, string $phone, string $nid, string $password): array {
    $errors = [];
    if ($name === '')                                 $errors[] = 'Enter your full name.';
    if (!preg_match('/^01[3-9]\d{8}$/', $phone))      $errors[] = 'Enter an 11-digit phone number, such as 01712345678.';
    if (!preg_match('/^(\d{10}|\d{13}|\d{17})$/', $nid)) $errors[] = 'An NID has 10, 13 or 17 digits.';
    if (strlen($password) < 6)                        $errors[] = 'Use a password of at least 6 characters.';
    return $errors;
}

// ---------- Printing ----------
function e($text): string        { return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'); }
function tk($amount): string     { return '৳' . number_format((float)$amount, 2); }
function label($value): string   { return e(str_replace('_', ' ', (string)$value)); }        // On_The_Way -> On The Way
function show_date($d): string   { return date('D, j M Y', strtotime($d)); }
function show_time($t): string   { return date('g:i A', strtotime($t)); }
function show_moment($t): string { return date('j M Y, g:i A', strtotime($t)); }
function show_errors(array $errors): void {
    foreach ($errors as $error) echo '<div class="alert alert-danger" role="alert">' . e($error) . '</div>';
}
function badge(string $status): string {
    $style = ['Completed' => 'ok', 'Paid' => 'ok', 'Resolved' => 'ok', 'Cancelled' => 'off', 'Used' => 'off',
              'Expired' => 'off', 'Pending' => 'wait', 'Open' => 'wait', 'Unpaid' => 'wait'][$status] ?? 'busy';
    return '<span class="tag tag-' . $style . '">' . label($status) . '</span>';
}
