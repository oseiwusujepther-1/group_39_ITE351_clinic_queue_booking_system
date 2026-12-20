<?php
require __DIR__ . '/../src/bootstrap.php';
require_patient();

$patientId = (int)$_SESSION['patient_id'];
$appointmentId = filter_var($_GET['id'] ?? $_POST['appointment_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$appointmentSt = $db->prepare(
    "SELECT * FROM appointments WHERE appointment_id=? AND patient_id=? AND status='booked'"
);
$appointmentSt->execute([$appointmentId, $patientId]);
$appointment = $appointmentSt->fetch();
if (!$appointment) {
    http_response_code(404);
    exit('Booked appointment not found.');
}

$services = $db->query('SELECT service_id, service_name, daily_capacity FROM services WHERE is_active=1 ORDER BY service_name')->fetchAll();
$slots = [];
for ($time = strtotime('08:00'); $time <= strtotime('16:30'); $time += 1800) {
    $slots[] = date('H:i', $time);
}
$minDate = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+7 days'));
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $serviceId = (int)($_POST['service_id'] ?? 0);
    $date = $_POST['appointment_date'] ?? '';
    $slot = $_POST['slot_time'] ?? '';
    $reason = trim($_POST['reason'] ?? '');
    $service = null;
    foreach ($services as $candidate) {
        if ((int)$candidate['service_id'] === $serviceId) $service = $candidate;
    }

    if (!$service) $errors[] = 'Choose an available service.';
    if (!valid_appointment_date($date, $minDate, $maxDate)) $errors[] = 'Pick a date within the next 7 days.';
    if (!in_array($slot, $slots, true)) $errors[] = 'Pick a valid time slot.';
    elseif ($date === $minDate && $slot . ':00' < date('H:i:s')) $errors[] = 'Pick a time that has not passed.';
    if (strlen($reason) > 255) $errors[] = 'Reason must be 255 characters or fewer.';

    if (!$errors) {
        try {
            $db->beginTransaction();
            $lock = $db->prepare("SELECT daily_capacity FROM services WHERE service_id=? AND is_active=1 FOR UPDATE");
            $lock->execute([$serviceId]);
            $capacity = $lock->fetchColumn();
            if ($capacity === false) throw new RuntimeException('Choose an available service.');
            $current = $db->prepare("SELECT appointment_id FROM appointments WHERE appointment_id=? AND patient_id=? AND status='booked' FOR UPDATE");
            $current->execute([$appointmentId, $patientId]);
            if (!$current->fetch()) throw new RuntimeException('Booked appointment not found.');
            $count = $db->prepare("SELECT COUNT(*) FROM appointments WHERE service_id=? AND appointment_date=? AND status<>'cancelled' AND appointment_id<>?");
            $count->execute([$serviceId, $date, $appointmentId]);
            if ((int)$count->fetchColumn() >= (int)$capacity) throw new RuntimeException('That service is fully booked on this date.');
            $update = $db->prepare(
                "UPDATE appointments SET service_id=?, appointment_date=?, slot_time=?, reason=?
                 WHERE appointment_id=? AND patient_id=? AND status='booked'"
            );
            $update->execute([$serviceId, $date, $slot . ':00', $reason ?: null, $appointmentId, $patientId]);
            $db->commit();
            flash('Appointment updated.', 'success');
            redirect('/dashboard.php');
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            if (($e->errorInfo[1] ?? null) === 1062) $errors[] = 'You already have an appointment at that time.';
            else throw $e;
        } catch (RuntimeException $e) {
            if ($db->inTransaction()) $db->rollBack();
            $errors[] = $e->getMessage();
        }
    }
}

$title = 'Edit appointment';
require __DIR__ . '/partials/header.php';
?>
<div class="row justify-content-center"><div class="col-md-6">
  <h3>Edit appointment</h3>
  <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endforeach; ?>
  <form method="post" class="card card-body">
    <?= csrf_field() ?>
    <input type="hidden" name="appointment_id" value="<?= $appointmentId ?>">
    <label class="form-label">Service</label>
    <select class="form-select mb-3" name="service_id" required>
      <?php foreach ($services as $service): ?><option value="<?= (int)$service['service_id'] ?>" <?= (int)($_POST['service_id'] ?? $appointment['service_id']) === (int)$service['service_id'] ? 'selected' : '' ?>><?= e($service['service_name']) ?></option><?php endforeach; ?>
    </select>
    <label class="form-label">Date</label>
    <input class="form-control mb-3" type="date" name="appointment_date" min="<?= $minDate ?>" max="<?= $maxDate ?>" value="<?= e($_POST['appointment_date'] ?? $appointment['appointment_date']) ?>" required>
    <label class="form-label">Time slot</label>
    <select class="form-select mb-3" name="slot_time" required>
      <?php foreach ($slots as $slot): ?><option value="<?= $slot ?>" <?= substr($_POST['slot_time'] ?? $appointment['slot_time'], 0, 5) === $slot ? 'selected' : '' ?>><?= $slot ?></option><?php endforeach; ?>
    </select>
    <label class="form-label">Reason (optional)</label>
    <input class="form-control mb-3" name="reason" maxlength="255" value="<?= e($_POST['reason'] ?? $appointment['reason'] ?? '') ?>">
    <div class="d-flex gap-2"><button class="btn btn-success">Save changes</button><a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/dashboard.php">Cancel</a></div>
  </form>
</div></div>
<?php require __DIR__ . '/partials/footer.php'; ?>