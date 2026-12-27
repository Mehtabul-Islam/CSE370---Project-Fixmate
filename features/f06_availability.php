<?php
// F6 — Weekly availability slots: a technician adds, edits and deletes them.
// Rule 3: slots of the same technician cannot overlap. A slot with bookings cannot be edited or deleted.
require __DIR__ . '/../includes/app.php';
require_login(['Technician']);
const DAYS = ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

$tech_id = (int)$me['user_id'];
$errors = [];

// How many bookings use this slot (any status)
function booking_count(int $slot_id): int {
    return (int)query("SELECT COUNT(*) FROM service_requests WHERE slot_id = ?", [$slot_id])->fetchColumn();
}
// Two slots overlap when one starts before the other ends AND ends after the other starts.
// $except leaves out the slot being edited, so it is not compared with itself.
function slot_overlaps(int $tech_id, string $day, string $start, string $end, int $except): bool {
    return (bool)query("SELECT 1 FROM availability_slots
                        WHERE technician_id = ? AND day_of_week = ? AND start_time < ? AND end_time > ? AND slot_id <> ? LIMIT 1",
                       [$tech_id, $day, $end, $start, $except])->fetchColumn();
}

$edit_id = (int)($_GET['edit'] ?? 0);
$slot = $edit_id ? query("SELECT * FROM availability_slots WHERE slot_id = ? AND technician_id = ?", [$edit_id, $tech_id])->fetch() : null;
if ($edit_id && (!$slot || booking_count($edit_id))) {
    flash('That slot cannot be edited, because it has bookings or is not yours.', 'danger');
    redirect('features/f06_availability.php');
}

// ---------- Add a slot, or save the one being edited ----------
if (post('action') === 'save') {
    [$day, $start, $end] = [post('day'), post('start'), post('end')];
    $is_time = fn($t) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
    if (!in_array($day, DAYS, true))             $errors[] = 'Choose a day.';
    if (!$is_time($start) || !$is_time($end))    $errors[] = 'Enter a start and an end time.';
    elseif ($end <= $start)                      $errors[] = 'The end time must be later than the start time.';
    if (!$errors) {
        $pdo->beginTransaction();
        query("SELECT user_id FROM technicians WHERE user_id = ? FOR UPDATE", [$tech_id]);   // two saves at once must wait for each other
        if (slot_overlaps($tech_id, $day, $start, $end, $edit_id)) {
            $errors[] = "This overlaps a slot you already have on $day.";
        } elseif ($edit_id && booking_count($edit_id)) {
            $errors[] = 'Someone has just booked this slot, so it can no longer change.';
        } elseif ($edit_id) {
            query("UPDATE availability_slots SET day_of_week = ?, start_time = ?, end_time = ? WHERE slot_id = ? AND technician_id = ?", [$day, $start, $end, $edit_id, $tech_id]);
        } else {
            query("INSERT INTO availability_slots (technician_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)", [$tech_id, $day, $start, $end]);
        }
        $errors ? $pdo->rollBack() : $pdo->commit();
        if (!$errors) {
            flash($edit_id ? 'Slot updated.' : 'Slot added.');
            redirect('features/f06_availability.php');
        }
    }
}

// ---------- Delete a slot (the foreign key from service_requests also refuses a booked one) ----------
if (post('action') === 'delete') {
    $slot_id = (int)post('slot_id');
    if (booking_count($slot_id)) {
        flash('This slot has bookings, so it cannot be deleted.', 'danger');
    } else {
        query("DELETE FROM availability_slots WHERE slot_id = ? AND technician_id = ?", [$slot_id, $tech_id]);
        flash('Slot deleted.');
    }
    redirect('features/f06_availability.php');
}

$week = array_fill_keys(DAYS, []);
foreach (query("SELECT s.*, (SELECT COUNT(*) FROM service_requests r WHERE r.slot_id = s.slot_id) AS bookings
                FROM availability_slots s WHERE s.technician_id = ? ORDER BY s.start_time", [$tech_id]) as $s) {
    $week[$s['day_of_week']][] = $s;
}
// What the form shows: what was just typed, or the slot being edited, or nothing
$form = post('action') === 'save' ? ['day' => post('day'), 'start' => post('start'), 'end' => post('end')]
      : ['day' => $slot['day_of_week'] ?? '', 'start' => substr($slot['start_time'] ?? '', 0, 5), 'end' => substr($slot['end_time'] ?? '', 0, 5)];

$page_title = 'Availability';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="mb-1">Weekly availability</h1>
<p class="text-muted mb-4">Customers can book only the hours you list here.</p>
<div class="row g-4">
    <div class="col-lg-4">
        <form method="post" class="card p-4"><?= csrf() ?><input type="hidden" name="action" value="save">
            <h2 class="h5"><?= $edit_id ? 'Edit slot' : 'Add a slot' ?></h2>
            <?php show_errors($errors); ?>
            <label class="form-label" for="day">Day</label>
            <select class="form-select mb-3" id="day" name="day" required><option value="">Choose a day</option>
                <?php foreach (DAYS as $d): ?><option <?= $form['day'] === $d ? 'selected' : '' ?>><?= $d ?></option><?php endforeach; ?></select>
            <div class="row g-2 mb-3">
                <div class="col-6"><label class="form-label" for="start">Starts</label><input class="form-control" id="start" name="start" type="time" required value="<?= e($form['start']) ?>"></div>
                <div class="col-6"><label class="form-label" for="end">Ends</label><input class="form-control" id="end" name="end" type="time" required value="<?= e($form['end']) ?>"></div>
            </div>
            <div><button class="btn btn-primary"><?= $edit_id ? 'Save changes' : 'Add slot' ?></button>
                <?php if ($edit_id): ?><a class="btn btn-link" href="f06_availability.php">Cancel</a><?php endif; ?></div>
        </form>
    </div>
    <div class="col-lg-8"><div class="card">
        <?php foreach ($week as $day => $slots): ?>
            <div class="fm-day"><h2 class="h6 mb-0"><?= $day ?></h2><div>
                <?php if (!$slots): ?><span class="text-muted">No slots</span><?php endif; ?>
                <?php foreach ($slots as $s): ?>
                    <div class="fm-slot <?= $s['bookings'] ? 'booked' : '' ?>"><strong><?= show_time($s['start_time']) ?> to <?= show_time($s['end_time']) ?></strong>
                        <?php if ($s['bookings']): ?><span class="tag tag-busy">Booked</span>
                        <?php else: ?><a href="?edit=<?= $s['slot_id'] ?>">Edit</a>
                            <form method="post" onsubmit="return confirm('Delete this slot?')"><?= csrf() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="slot_id" value="<?= $s['slot_id'] ?>"><button class="btn btn-link p-0">Delete</button></form><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div></div>
        <?php endforeach; ?>
    </div></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
