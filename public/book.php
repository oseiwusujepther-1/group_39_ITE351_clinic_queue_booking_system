<?php
require __DIR__ . '/../src/bootstrap.php';
require_patient();

$services = $db->query("SELECT * FROM services WHERE is_active=1 ORDER BY service_name")->fetchAll();
$slots = [];
for ($t = strtotime('08:00'); $t <= strtotime('16:30'); $t += 1800) $slots[] = date('H:i:s', $t);
$minDate = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+7 days'));
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $serviceId = (int)($_POST['service_id'] ?? 0);
    $date      = $_POST['appointment_date'] ?? '';
    $slot      = $_POST['slot_time'] ?? '';
    $reason    = trim($_POST['reason'] ?? '');

    $svc = null;
    foreach ($services as $s) if ((int)$s['service_id'] === $serviceId) $svc = $s;

    if (!$svc)                                    $errors[] = 'Choose a service.';
    if (!valid_appointment_date($date, $minDate, $maxDate)) $errors[] = 'Pick a date within the next 7 days.';
    if (!in_array($slot, $slots, true))           $errors[] = 'Pick a valid time slot.';
    elseif ($date === $minDate && substr($slot, 0, 5) < date('H:i')) $errors[] = 'Pick a time that has not passed.';
    if (strlen($reason) > 255) $errors[] = 'Reason must be 255 characters or fewer.';

    if (!$errors) {
        try {
            $db->beginTransaction();
            $lock = $db->prepare("SELECT daily_capacity FROM services WHERE service_id=? AND is_active=1 FOR UPDATE");
            $lock->execute([$serviceId]);
            $capacity = $lock->fetchColumn();
            if ($capacity === false) throw new RuntimeException('Choose a service.');
            $c = $db->prepare("SELECT COUNT(*) FROM appointments WHERE service_id=? AND appointment_date=? AND status<>'cancelled'");
            $c->execute([$serviceId, $date]);
            if ((int)$c->fetchColumn() >= (int)$capacity) throw new RuntimeException('That service is fully booked on this date.');
            $st = $db->prepare("INSERT INTO appointments (patient_id, service_id, appointment_date, slot_time, reason) VALUES (?,?,?,?,?)");
            $st->execute([$_SESSION['patient_id'], $serviceId, $date, $slot, $reason ?: null]);
            $db->commit();
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            if (($e->errorInfo[1] ?? null) === 1062) $errors[] = 'You already have a booking at that time.';
            else throw $e;
        } catch (RuntimeException $e) {
            if ($db->inTransaction()) $db->rollBack();
            $errors[] = $e->getMessage();
        }
        if (!$errors) {
            $p = $db->prepare("SELECT phone FROM patients WHERE patient_id=?");
            $p->execute([$_SESSION['patient_id']]);
            $smsSent = $sms->send((int)$_SESSION['patient_id'], $p->fetchColumn(), 'booking_confirmation',
                "Clinic: booked {$svc['service_name']} on $date at " . substr($slot, 0, 5) . ". Check in on arrival.");

            flash(
                $smsSent
                    ? 'Appointment booked. A confirmation SMS is queued for delivery.'
                    : 'Appointment booked, but the confirmation SMS could not be queued.',
                $smsSent ? 'success' : 'warning'
            );
            redirect('/dashboard.php');
        }
    }
}
$title = 'Book appointment';
require __DIR__ . '/partials/header.php';
?>
<div class="row justify-content-center"><div class="col-md-6">
  <h3>Book an appointment</h3>
  <?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post" class="card card-body">
    <?= csrf_field() ?>
    <label class="form-label">Service</label>
    <select class="form-select mb-3" name="service_id" required>
      <?php foreach ($services as $s): ?>
        <option value="<?= (int)$s['service_id'] ?>" <?= (int)($_POST['service_id'] ?? 0) === (int)$s['service_id'] ? 'selected' : '' ?>><?= e($s['service_name']) ?></option>
      <?php endforeach; ?>
    </select>
    <label class="form-label">Date</label>
    <input class="form-control mb-3" type="date" name="appointment_date" min="<?= $minDate ?>" max="<?= $maxDate ?>" value="<?= e($_POST['appointment_date'] ?? $minDate) ?>" required>
    <label class="form-label">Time slot</label>
    <select class="form-select mb-3" name="slot_time">
      <?php foreach ($slots as $s): ?><option value="<?= $s ?>" <?= ($_POST['slot_time'] ?? '') === $s ? 'selected' : '' ?>><?= substr($s, 0, 5) ?></option><?php endforeach; ?>
    </select>
    <label class="form-label">Reason (optional)</label>
    <input class="form-control mb-3" name="reason" maxlength="255" value="<?= e($_POST['reason'] ?? '') ?>">
    <button class="btn btn-success">Book</button>
  </form>
</div></div>
<?php require __DIR__ . '/partials/footer.php'; ?>