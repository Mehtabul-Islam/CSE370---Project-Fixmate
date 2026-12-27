<?php
// F4 — Reviews and ratings. Rule 7: only a Completed job, once per job (UNIQUE + trigger).
// The trigger review_after_insert recalculates the technician's avg_rating.
require __DIR__ . '/../includes/app.php';
require_login(['Customer', 'Technician']);
$is_customer = $me['role'] === 'Customer';
$request_id = (int)($_GET['request'] ?? 0);
$errors = [];

if ($is_customer && post('action') === 'review') {
    $rating = (int)post('rating');
    $punctuality = (int)post('punctuality');
    if ($rating < 1 || $rating > 5 || $punctuality < 1 || $punctuality > 5) $errors[] = 'Give both scores, from 1 to 5.';
    if (post('comment') === '') $errors[] = 'Write a short review.';
    if (!$errors) {
        try {
            // SELECT ... WHERE customer_id = me: nobody can review someone else's booking
            $done = query("INSERT INTO reviews (request_id, rating, punctuality_score, comment)
                           SELECT request_id, ?, ?, ? FROM service_requests WHERE request_id = ? AND customer_id = ?",
                          [$rating, $punctuality, post('comment'), (int)post('request_id'), $me['user_id']])->rowCount();
            flash($done ? 'Thank you. Your review is saved.' : 'That booking was not found.', $done ? 'success' : 'danger');
            redirect('features/f04_reviews.php');
        } catch (PDOException $ex) {
            $errors[] = db_error($ex);
        }
    }
}

$mine = $is_customer ? 'r.customer_id' : 'r.technician_id';
$reviews = query("SELECT v.*, s.name AS service_name, c.full_name AS customer, t.full_name AS technician
                  FROM reviews v
                  JOIN service_requests r ON r.request_id = v.request_id
                  JOIN services s ON s.service_id = r.service_id
                  JOIN users c ON c.user_id = r.customer_id
                  JOIN users t ON t.user_id = r.technician_id
                  WHERE $mine = ? ORDER BY v.created_at DESC", [$me['user_id']])->fetchAll();
$waiting = $is_customer ? query("SELECT r.request_id, r.scheduled_date, s.name AS service_name, t.full_name AS technician
                                 FROM service_requests r
                                 JOIN services s ON s.service_id = r.service_id
                                 JOIN users t ON t.user_id = r.technician_id
                                 LEFT JOIN reviews v ON v.request_id = r.request_id
                                 WHERE r.customer_id = ? AND r.current_status = 'Completed' AND v.review_id IS NULL
                                 ORDER BY r.request_id = ? DESC, r.scheduled_date DESC", [$me['user_id'], $request_id])->fetchAll() : [];
function stars(int $n): string { return '<span class="fm-star" aria-label="' . $n . ' out of 5">' . str_repeat('★', $n) . str_repeat('☆', 5 - $n) . '</span>'; }

$page_title = 'Reviews';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="mb-4"><?= $is_customer ? 'Reviews' : 'What customers say' ?></h1>
<?php show_errors($errors); ?>
<?php if ($waiting): ?>
<form method="post" class="card p-4 mb-5">
    <?= csrf() ?><input type="hidden" name="action" value="review">
    <h2 class="h5">Review a completed job</h2>
    <label class="form-label" for="request_id">Job</label>
    <select class="form-select mb-3" id="request_id" name="request_id">
        <?php foreach ($waiting as $w): ?><option value="<?= $w['request_id'] ?>">#<?= $w['request_id'] ?> <?= e($w['service_name']) ?> with <?= e($w['technician']) ?>, <?= show_date($w['scheduled_date']) ?></option><?php endforeach; ?>
    </select>
    <div class="row g-3 mb-3">
        <?php foreach (['rating' => 'Quality of the work', 'punctuality' => 'On time'] as $name => $text): ?>
            <div class="col-sm-6"><label class="form-label" for="<?= $name ?>"><?= $text ?></label>
                <select class="form-select" id="<?= $name ?>" name="<?= $name ?>" required><option value="">Choose a score</option>
                    <?php foreach ([5 => 'Excellent', 4 => 'Good', 3 => 'Okay', 2 => 'Poor', 1 => 'Very poor'] as $n => $word): ?><option value="<?= $n ?>" <?= post($name) === (string)$n ? 'selected' : '' ?>><?= "$n, $word" ?></option><?php endforeach; ?>
                </select></div>
        <?php endforeach; ?>
    </div>
    <label class="form-label" for="comment">Your review</label>
    <textarea class="form-control mb-3" id="comment" name="comment" rows="3" required maxlength="1000"><?= e(post('comment')) ?></textarea>
    <div><button class="btn btn-primary">Post review</button></div>
</form>
<?php endif; ?>
<?php if (!$reviews): ?><div class="alert alert-info">No reviews yet. They appear here after a completed job is reviewed.</div><?php endif; ?>
<?php foreach ($reviews as $v): ?>
    <div class="card p-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between gap-2"><strong><?= e($v['service_name']) ?>, <?= e($is_customer ? $v['technician'] : $v['customer']) ?></strong><?= stars($v['rating']) ?></div>
        <p class="mb-1 mt-2"><?= e($v['comment']) ?></p>
        <span class="text-muted small">On time: <?= $v['punctuality_score'] ?> of 5. <?= show_date($v['created_at']) ?></span>
    </div>
<?php endforeach;
require __DIR__ . '/../includes/footer.php';
