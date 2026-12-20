<?php
require __DIR__ . '/../../src/bootstrap.php';
$staff = require_staff_role($db, ['receptionist', 'nurse', 'admin']);
$isAdmin = $staff['role'] === 'admin';
$sections = [
    'patients' => 'Patients',
    'appointments' => 'Appointments',
    'queue' => 'Queue',
];
if ($isAdmin) {
    $sections += [
        'staff' => 'Staff',
        'services' => 'Services',
        'notifications' => 'Notifications',
    ];
}
$section = $_GET['section'] ?? 'patients';
if (!isset($sections[$section])) {
    http_response_code(403);
    exit('You do not have permission to manage this record type.');
}
$errors = [];
$today = date('Y-m-d');

$dateIsValid = static function (string $value): bool {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;

    try {
        switch ($section) {
            case 'patients':
                if ($action === 'deactivate' && $id > 0) {
                    $db->prepare('UPDATE patients SET is_active=0 WHERE patient_id=?')->execute([$id]);
                    flash('Patient account deactivated. Appointment history was kept.', 'warning');
                } elseif ($action === 'save') {
                    $name = trim($_POST['full_name'] ?? '');
                    $phone = preg_replace('/\s+/', '', $_POST['phone'] ?? '');
                    $email = trim($_POST['email'] ?? '');
                    $location = trim($_POST['location'] ?? '');
                    $ghanaCardNumber = strtoupper(preg_replace('/\s+/', '', $_POST['ghana_card_number'] ?? ''));
                    $password = $_POST['password'] ?? '';
                    if ($name === '' || strlen($name) > 100) $errors[] = 'Enter a patient name (up to 100 characters).';
                    if (!preg_match('/^0\d{9}$/', $phone)) $errors[] = 'Enter a 10-digit phone number starting with 0.';
                    if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120)) $errors[] = 'Enter a valid email address (up to 120 characters).';
                    if (strlen($location) > 150) $errors[] = 'Location must be 150 characters or fewer.';
                    if ($ghanaCardNumber !== '' && !preg_match('/^GHA-\d{9}-\d$/', $ghanaCardNumber)) $errors[] = 'Enter a valid Ghana Card number (for example, GHA-123456789-0).';
                    if (!$id && strlen($password) < 6) $errors[] = 'New patient passwords must be at least 6 characters.';
                    if ($password !== '' && strlen($password) < 6) $errors[] = 'Passwords must be at least 6 characters.';
                    if (!$errors) {
                        if ($id) {
                            $sql = 'UPDATE patients SET full_name=?, phone=?, email=?, location=?, ghana_card_number=?, is_active=1' . ($password !== '' ? ', password_hash=?' : '') . ' WHERE patient_id=?';
                            $values = [$name, $phone, $email ?: null, $location ?: null, $ghanaCardNumber ?: null];
                            if ($password !== '') $values[] = password_hash($password, PASSWORD_DEFAULT);
                            $values[] = $id;
                            $db->prepare($sql)->execute($values);
                            flash('Patient record updated and activated.', 'success');
                        } else {
                            $db->prepare('INSERT INTO patients (full_name, phone, email, location, ghana_card_number, password_hash) VALUES (?,?,?,?,?,?)')
                                ->execute([$name, $phone, $email ?: null, $location ?: null, $ghanaCardNumber ?: null, password_hash($password, PASSWORD_DEFAULT)]);
                            flash('Patient account created.', 'success');
                        }
                    }
                }
                break;

            case 'appointments':
                if ($action === 'cancel' && $id > 0) {
                    $db->prepare("UPDATE appointments SET status='cancelled' WHERE appointment_id=? AND status='booked'")->execute([$id]);
                    flash('Appointment cancelled; history was kept.', 'warning');
                } elseif ($action === 'save') {
                    $patientId = (int)($_POST['patient_id'] ?? 0);
                    $serviceId = (int)($_POST['service_id'] ?? 0);
                    $date = trim($_POST['appointment_date'] ?? '');
                    $time = trim($_POST['slot_time'] ?? '');
                    $reason = trim($_POST['reason'] ?? '');
                    $patientSt = $db->prepare('SELECT COUNT(*) FROM patients WHERE patient_id=? AND is_active=1');
                    $patientSt->execute([$patientId]);
                    $serviceSt = $db->prepare('SELECT daily_capacity FROM services WHERE service_id=? AND is_active=1');
                    $serviceSt->execute([$serviceId]);
                    $capacity = $serviceSt->fetchColumn();
                    if (!$patientId || !(int)$patientSt->fetchColumn()) $errors[] = 'Choose an active patient.';
                    if ($capacity === false) $errors[] = 'Choose an active service.';
                    if (!$dateIsValid($date)) $errors[] = 'Choose a valid appointment date.';
                    elseif ($date < $today) $errors[] = 'Choose today or a future appointment date.';
                    if (!preg_match('/^(?:0[8-9]|1[0-6]):[0-5][0-9]$/', $time) || !in_array(substr($time, 3, 2), ['00', '30'], true) || ($time > '16:30')) $errors[] = 'Choose a valid half-hour slot from 08:00 to 16:30.';
                    if (strlen($reason) > 255) $errors[] = 'Reason must be 255 characters or fewer.';
                    if (!$errors) {
                        $db->beginTransaction();
                        $serviceSt = $db->prepare('SELECT daily_capacity FROM services WHERE service_id=? AND is_active=1 FOR UPDATE');
                        $serviceSt->execute([$serviceId]);
                        $capacity = $serviceSt->fetchColumn();
                        if ($capacity === false) throw new RuntimeException('Choose an active service.');
                        $capSt = $db->prepare("SELECT COUNT(*) FROM appointments WHERE service_id=? AND appointment_date=? AND status<>'cancelled' AND appointment_id<>?");
                        $capSt->execute([$serviceId, $date, $id]);
                        if ((int)$capSt->fetchColumn() >= (int)$capacity) $errors[] = 'That service is fully booked on this date.';
                    }
                    if (!$errors) {
                        if ($id) {
                            $update = $db->prepare("UPDATE appointments SET patient_id=?, service_id=?, appointment_date=?, slot_time=?, reason=? WHERE appointment_id=? AND status='booked'");
                            $update->execute([$patientId, $serviceId, $date, $time . ':00', $reason ?: null, $id]);
                            if ($update->rowCount() === 0) {
                                $check = $db->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_id=? AND status='booked'");
                                $check->execute([$id]);
                                if (!(int)$check->fetchColumn()) $errors[] = 'Only booked appointments can be edited.';
                            }
                            if (!$errors) flash('Appointment updated.', 'success');
                        } else {
                            $db->prepare("INSERT INTO appointments (patient_id, service_id, appointment_date, slot_time, reason) VALUES (?,?,?,?,?)")
                                ->execute([$patientId, $serviceId, $date, $time . ':00', $reason ?: null]);
                            flash('Appointment created.', 'success');
                        }
                    }
                    if ($db->inTransaction()) {
                        if ($errors) $db->rollBack();
                        else $db->commit();
                    }
                }
                break;

            case 'staff':
                if ($action === 'deactivate' && $id > 0) {
                    if ($id === (int)$_SESSION['staff_id']) {
                        $errors[] = 'You cannot deactivate your own account.';
                    } else {
                        $target = $db->prepare("SELECT role FROM staff WHERE staff_id=? AND is_active=1");
                        $target->execute([$id]);
                        $targetRole = $target->fetchColumn();
                        if ($targetRole === 'admin') {
                            $countAdmins = $db->query("SELECT COUNT(*) FROM staff WHERE role='admin' AND is_active=1")->fetchColumn();
                            if ((int)$countAdmins <= 1) {
                                $errors[] = 'The last active admin account cannot be deactivated.';
                            }
                        }
                        if (!$errors) {
                            $db->prepare('UPDATE staff SET is_active=0 WHERE staff_id=?')->execute([$id]);
                            flash('Staff account deactivated; queue history was kept.', 'warning');
                        }
                    }
                } elseif ($action === 'save') {
                    $name = trim($_POST['full_name'] ?? '');
                    $username = trim($_POST['username'] ?? '');
                    $role = $_POST['role'] ?? '';
                    $password = $_POST['password'] ?? '';
                    if ($name === '' || strlen($name) > 100) $errors[] = 'Enter a staff name (up to 100 characters).';
                    if ($username === '' || strlen($username) > 50) $errors[] = 'Enter a username (up to 50 characters).';
                    if (!in_array($role, ['receptionist', 'nurse', 'admin'], true)) $errors[] = 'Choose a valid staff role.';
                    if ($id === (int)$_SESSION['staff_id'] && $role !== 'admin') $errors[] = 'You cannot remove your own admin role.';
                    if (!$id && strlen($password) < 6) $errors[] = 'New staff passwords must be at least 6 characters.';
                    if ($password !== '' && strlen($password) < 6) $errors[] = 'Passwords must be at least 6 characters.';
                    if (!$errors) {
                        if ($id) {
                            $sql = 'UPDATE staff SET full_name=?, username=?, role=?, is_active=1' . ($password !== '' ? ', password_hash=?' : '') . ' WHERE staff_id=?';
                            $values = [$name, $username, $role];
                            if ($password !== '') $values[] = password_hash($password, PASSWORD_DEFAULT);
                            $values[] = $id;
                            $db->prepare($sql)->execute($values);
                            flash('Staff record updated and activated.', 'success');
                        } else {
                            $db->prepare('INSERT INTO staff (full_name, username, password_hash, role) VALUES (?,?,?,?)')
                                ->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT), $role]);
                            flash('Staff account created.', 'success');
                        }
                    }
                }
                break;

            case 'services':
                if ($action === 'deactivate' && $id > 0) {
                    $db->prepare('UPDATE services SET is_active=0 WHERE service_id=?')->execute([$id]);
                    flash('Service deactivated; existing appointments were kept.', 'warning');
                } elseif ($action === 'save') {
                    $name = trim($_POST['service_name'] ?? '');
                    $minutes = filter_var($_POST['avg_minutes'] ?? null, FILTER_VALIDATE_INT);
                    $capacity = filter_var($_POST['daily_capacity'] ?? null, FILTER_VALIDATE_INT);
                    if ($name === '' || strlen($name) > 80) $errors[] = 'Enter a service name (up to 80 characters).';
                    if ($minutes === false || $minutes < 1 || $minutes > 600) $errors[] = 'Average duration must be between 1 and 600 minutes.';
                    if ($capacity === false || $capacity < 1 || $capacity > 5000) $errors[] = 'Daily capacity must be between 1 and 5000.';
                    if (!$errors) {
                        if ($id) {
                            $db->prepare('UPDATE services SET service_name=?, avg_minutes=?, daily_capacity=?, is_active=1 WHERE service_id=?')
                                ->execute([$name, $minutes, $capacity, $id]);
                            flash('Service updated and activated.', 'success');
                        } else {
                            $db->prepare('INSERT INTO services (service_name, avg_minutes, daily_capacity) VALUES (?,?,?)')
                                ->execute([$name, $minutes, $capacity]);
                            flash('Service created.', 'success');
                        }
                    }
                }
                break;

            case 'queue':
                $queueId = (int)($_POST['queue_id'] ?? 0);
                if ($action === 'check_in') {
                    $appointmentId = (int)($_POST['appointment_id'] ?? 0);
                    $apptSt = $db->prepare("SELECT patient_id FROM appointments WHERE appointment_id=? AND appointment_date=? AND status='booked'");
                    $apptSt->execute([$appointmentId, $today]);
                    $patientId = $apptSt->fetchColumn();
                    if (!$patientId) {
                        $errors[] = 'Choose a booked appointment scheduled for today.';
                    } else {
                        $queue->checkIn($appointmentId, (int)$patientId);
                        flash('Patient checked in to the queue.', 'success');
                    }
                } elseif ($action === 'call_next') {
                    $called = $queue->callNext((int)$_SESSION['staff_id']);
                    flash($called ? 'Next patient called.' : 'Nobody is waiting.', $called ? 'success' : 'info');
                } elseif ($action === 'served' && $queueId) {
                    $queueSt = $db->prepare("SELECT COUNT(*) FROM queue_entries WHERE queue_id=? AND status IN ('waiting','called')");
                    $queueSt->execute([$queueId]);
                    if (!(int)$queueSt->fetchColumn()) $errors[] = 'Only waiting or called patients can be marked as served.';
                    else {
                        $reportSent = $queue->markServed($queueId);
                        flash($reportSent
                            ? 'Patient marked as served. The report link is queued for SMS delivery.'
                            : 'Patient marked as served, but the report link SMS could not be queued.', $reportSent ? 'success' : 'warning');
                    }
                } elseif ($action === 'no_show' && $queueId) {
                    $queueSt = $db->prepare("SELECT COUNT(*) FROM queue_entries WHERE queue_id=? AND status IN ('waiting','called')");
                    $queueSt->execute([$queueId]);
                    if (!(int)$queueSt->fetchColumn()) $errors[] = 'Only waiting or called patients can be marked as no-show.';
                    else {
                        $queue->markNoShow($queueId);
                        flash('Patient marked as no-show; queue history was kept.', 'warning');
                    }
                } elseif ($action === 'priority' && $queueId) {
                    $queueSt = $db->prepare("SELECT COUNT(*) FROM queue_entries WHERE queue_id=? AND status='waiting' AND is_emergency=0");
                    $queueSt->execute([$queueId]);
                    if (!(int)$queueSt->fetchColumn()) $errors[] = 'Only non-priority waiting patients can be moved to priority.';
                    else {
                        $queue->setEmergency($queueId, true);
                        flash('Patient moved to priority.', 'warning');
                    }
                }
                break;

            case 'notifications':
                if ($action === 'archive' && $id > 0) {
                    $db->prepare('UPDATE notifications SET archived_at=NOW() WHERE notification_id=? AND archived_at IS NULL')->execute([$id]);
                    flash('Notification archived; delivery history was kept.', 'warning');
                } elseif ($action === 'save') {
                    $patientId = (int)($_POST['patient_id'] ?? 0);
                    $queueId = (int)($_POST['queue_id'] ?? 0) ?: null;
                    $type = $_POST['type'] ?? '';
                    $message = trim($_POST['message'] ?? '');
                    $patientSt = $db->prepare('SELECT COUNT(*) FROM patients WHERE patient_id=?');
                    $patientSt->execute([$patientId]);
                    $validQueue = true;
                    if ($queueId) {
                        $queueSt = $db->prepare(
                            'SELECT COUNT(*) FROM queue_entries q
                             JOIN appointments a ON a.appointment_id=q.appointment_id
                             WHERE q.queue_id=? AND a.patient_id=?'
                        );
                        $queueSt->execute([$queueId, $patientId]);
                        $validQueue = (int)$queueSt->fetchColumn() > 0;
                    }
                    if (!$patientId || !(int)$patientSt->fetchColumn()) $errors[] = 'Choose a patient.';
                    if (!$validQueue) $errors[] = 'Choose a valid queue entry or leave the queue blank.';
                    if (!in_array($type, ['booking_confirmation', 'queue_update', 'your_turn', 'reminder', 'report_link'], true)) $errors[] = 'Choose a valid notification type.';
                    if ($message === '' || strlen($message) > 320) $errors[] = 'Message must be between 1 and 320 characters.';
                    if (!$errors && $id) {
                        $db->prepare("UPDATE notifications SET patient_id=?, queue_id=?, type=?, message=? WHERE notification_id=? AND archived_at IS NULL")
                            ->execute([$patientId, $queueId, $type, $message, $id]);
                        flash('Notification log updated.', 'success');
                    } elseif (!$errors) {
                        $db->prepare("INSERT INTO notifications (patient_id, queue_id, type, message, delivery_status) VALUES (?,?,?,?,'queued')")
                            ->execute([$patientId, $queueId, $type, $message]);
                        flash('Notification log entry created (queued; no SMS was sent).', 'success');
                    }
                }
                break;
        }
    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($e->getCode() === '23000') {
            $errors[] = 'This change conflicts with an existing record or referenced history.';
        } else {
            throw $e;
        }
    } catch (RuntimeException $e) {
        if ($db->inTransaction()) $db->rollBack();
        $errors[] = $e->getMessage();
    }

    if (!$errors) {
        redirect('/staff/manage.php?section=' . rawurlencode($section));
    }
}

$editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$record = null;
$rows = [];
$patients = [];
$services = [];
$appointments = [];
$queueEntries = [];

if (in_array($section, ['patients', 'appointments', 'notifications'], true)) {
    $patientFilter = $section === 'appointments' ? ' WHERE is_active=1' : '';
    $patients = $db->query('SELECT patient_id, full_name, phone FROM patients' . $patientFilter . ' ORDER BY full_name')->fetchAll();
}
if (in_array($section, ['appointments'], true)) {
    $services = $db->query('SELECT service_id, service_name FROM services WHERE is_active=1 ORDER BY service_name')->fetchAll();
}
if ($section === 'queue') {
    $appointments = $db->query(
        "SELECT a.appointment_id, p.full_name, s.service_name FROM appointments a
         JOIN patients p ON p.patient_id=a.patient_id JOIN services s ON s.service_id=a.service_id
         WHERE a.appointment_date=CURDATE() AND a.status='booked' ORDER BY a.slot_time"
    )->fetchAll();
}
if ($section === 'notifications') {
    $queueEntries = $db->query('SELECT queue_id, queue_number, queue_date FROM queue_entries ORDER BY queue_date DESC, queue_number DESC LIMIT 200')->fetchAll();
}

if ($editId) {
    $tables = [
        'patients' => ['SELECT patient_id AS id, full_name, phone, email, location, ghana_card_number, is_active FROM patients WHERE patient_id=?', true],
        'appointments' => ["SELECT appointment_id AS id, patient_id, service_id, appointment_date, TIME_FORMAT(slot_time,'%H:%i') AS slot_time, reason FROM appointments WHERE appointment_id=? AND status='booked'", false],
        'staff' => ['SELECT staff_id AS id, full_name, username, role, is_active FROM staff WHERE staff_id=?', false],
        'services' => ['SELECT service_id AS id, service_name, avg_minutes, daily_capacity, is_active FROM services WHERE service_id=?', false],
        'notifications' => ['SELECT notification_id AS id, patient_id, queue_id, type, message FROM notifications WHERE notification_id=? AND archived_at IS NULL', false],
    ];
    if (isset($tables[$section])) {
        [$sql] = $tables[$section];
        $editSt = $db->prepare($sql);
        $editSt->execute([$editId]);
        $record = $editSt->fetch() ?: null;
    }
}

switch ($section) {
    case 'patients':
        $rows = $db->query('SELECT patient_id, full_name, phone, email, is_active FROM patients ORDER BY patient_id DESC LIMIT 200')->fetchAll();
        break;
    case 'appointments':
        $rows = $db->query(
            'SELECT a.appointment_id, a.appointment_date, a.slot_time, a.reason, a.status, p.full_name, s.service_name
             FROM appointments a JOIN patients p ON p.patient_id=a.patient_id JOIN services s ON s.service_id=a.service_id
             ORDER BY a.appointment_date DESC, a.slot_time DESC LIMIT 200'
        )->fetchAll();
        break;
    case 'staff':
        $rows = $db->query('SELECT staff_id, full_name, username, role, is_active FROM staff ORDER BY staff_id')->fetchAll();
        break;
    case 'services':
        $rows = $db->query('SELECT service_id, service_name, avg_minutes, daily_capacity, is_active FROM services ORDER BY service_name')->fetchAll();
        break;
    case 'queue':
        $rows = $db->query(
            'SELECT q.queue_id, q.queue_number, q.queue_date, q.status, q.is_emergency, p.full_name, s.service_name
             FROM queue_entries q JOIN appointments a ON a.appointment_id=q.appointment_id
             JOIN patients p ON p.patient_id=a.patient_id JOIN services s ON s.service_id=a.service_id
             ORDER BY q.queue_date DESC, q.queue_number DESC LIMIT 200'
        )->fetchAll();
        break;
    case 'notifications':
        $rows = $db->query(
            'SELECT n.notification_id, n.type, n.message, n.delivery_status, n.created_at, p.full_name
             FROM notifications n JOIN patients p ON p.patient_id=n.patient_id
             WHERE n.archived_at IS NULL ORDER BY n.notification_id DESC LIMIT 200'
        )->fetchAll();
        break;
}

$title = 'Manage ' . $sections[$section];
require __DIR__ . '/../partials/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h3 class="mb-0">Manage records</h3>
  <div class="btn-group flex-wrap" role="group" aria-label="Record type">
    <?php foreach ($sections as $key => $label): ?>
      <a class="btn btn-sm <?= $section === $key ? 'btn-success' : 'btn-outline-success' ?>"
         href="<?= BASE_URL ?>/staff/manage.php?section=<?= e($key) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
</div>
<h5 class="mb-3"><?= e($sections[$section]) ?></h5>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endforeach; ?>

<div class="card card-body mb-4">
  <h6><?= $record ? 'Edit record' : 'Create record' ?></h6>
  <?php if ($section === 'queue'): ?>
    <form method="post" class="mb-2">
      <?= csrf_field() ?>
      <label class="form-label">Check in a booked appointment for today</label>
      <select class="form-select mb-2" name="appointment_id" required><option value="">Choose appointment</option><?php foreach ($appointments as $a): ?><option value="<?= (int)$a['appointment_id'] ?>"><?= e($a['full_name'] . ' — ' . $a['service_name']) ?></option><?php endforeach; ?></select>
      <button class="btn btn-success" name="action" value="check_in">Check in</button>
    </form>
    <form method="post">
      <?= csrf_field() ?>
      <button class="btn btn-outline-success" name="action" value="call_next">Call next patient</button>
    </form>
  <?php else: ?>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <?php if ($record): ?><input type="hidden" name="id" value="<?= (int)$record['id'] ?>"><?php endif; ?>
    <?php if ($section === 'patients'): ?>
      <div class="row g-2">
        <div class="col-md-4"><label class="form-label">Full name</label><input class="form-control" name="full_name" maxlength="100" value="<?= e($record['full_name'] ?? '') ?>" required></div>
        <div class="col-md-4"><label class="form-label">Phone</label><input class="form-control" name="phone" value="<?= e($record['phone'] ?? '') ?>" placeholder="0244123456" required></div>
        <div class="col-md-4"><label class="form-label">Email (optional)</label><input class="form-control" type="email" name="email" maxlength="120" value="<?= e($record['email'] ?? '') ?>"></div>
      </div>
      <div class="row g-2 mt-1">
        <div class="col-md-6"><label class="form-label">Location (optional)</label><input class="form-control" name="location" maxlength="150" value="<?= e($record['location'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label">Ghana Card Number (optional)</label><input class="form-control" name="ghana_card_number" maxlength="15" placeholder="GHA-123456789-0" value="<?= e($record['ghana_card_number'] ?? '') ?>"></div>
      </div>
      <label class="form-label mt-2">Password <?= $record ? '(leave blank to keep current)' : '' ?></label><input class="form-control" type="password" name="password" minlength="6" <?= $record ? '' : 'required' ?>>
    <?php elseif ($section === 'appointments'): ?>
      <div class="row g-2">
        <div class="col-md-4"><label class="form-label">Patient</label><select class="form-select" name="patient_id" required><?php foreach ($patients as $p): ?><option value="<?= (int)$p['patient_id'] ?>" <?= (int)($record['patient_id'] ?? 0) === (int)$p['patient_id'] ? 'selected' : '' ?>><?= e($p['full_name'] . ' (' . $p['phone'] . ')') ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label">Service</label><select class="form-select" name="service_id" required><?php foreach ($services as $s): ?><option value="<?= (int)$s['service_id'] ?>" <?= (int)($record['service_id'] ?? 0) === (int)$s['service_id'] ? 'selected' : '' ?>><?= e($s['service_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2"><label class="form-label">Date</label><input class="form-control" type="date" name="appointment_date" min="<?= $today ?>" value="<?= e($record['appointment_date'] ?? $today) ?>" required></div>
        <div class="col-md-2"><label class="form-label">Time</label><input class="form-control" type="time" step="1800" min="08:00" max="16:30" name="slot_time" value="<?= e($record['slot_time'] ?? '08:00') ?>" required></div>
      </div>
      <label class="form-label mt-2">Reason (optional)</label><input class="form-control" name="reason" maxlength="255" value="<?= e($record['reason'] ?? '') ?>">
      <?php if ($record): ?><small class="text-muted">Only booked appointments can be edited. Cancellation preserves history.</small><?php endif; ?>
    <?php elseif ($section === 'staff'): ?>
      <div class="row g-2">
        <div class="col-md-4"><label class="form-label">Full name</label><input class="form-control" name="full_name" maxlength="100" value="<?= e($record['full_name'] ?? '') ?>" required></div>
        <div class="col-md-4"><label class="form-label">Username</label><input class="form-control" name="username" maxlength="50" value="<?= e($record['username'] ?? '') ?>" required></div>
        <div class="col-md-4"><label class="form-label">Role</label><select class="form-select" name="role"><?php foreach (['receptionist', 'nurse', 'admin'] as $role): ?><option value="<?= $role ?>" <?= ($record['role'] ?? 'receptionist') === $role ? 'selected' : '' ?>><?= e(ucfirst($role)) ?></option><?php endforeach; ?></select></div>
      </div>
      <label class="form-label mt-2">Password <?= $record ? '(leave blank to keep current)' : '' ?></label><input class="form-control" type="password" name="password" minlength="6" <?= $record ? '' : 'required' ?>>
    <?php elseif ($section === 'services'): ?>
      <div class="row g-2">
        <div class="col-md-6"><label class="form-label">Service name</label><input class="form-control" name="service_name" maxlength="80" value="<?= e($record['service_name'] ?? '') ?>" required></div>
        <div class="col-md-3"><label class="form-label">Average minutes</label><input class="form-control" type="number" min="1" max="600" name="avg_minutes" value="<?= e((string)($record['avg_minutes'] ?? 15)) ?>" required></div>
        <div class="col-md-3"><label class="form-label">Daily capacity</label><input class="form-control" type="number" min="1" max="5000" name="daily_capacity" value="<?= e((string)($record['daily_capacity'] ?? 40)) ?>" required></div>
      </div>
    <?php elseif ($section === 'notifications'): ?>
      <div class="row g-2">
        <?php if ($record): ?><input type="hidden" name="id" value="<?= (int)$record['id'] ?>"><?php endif; ?>
        <div class="col-md-4"><label class="form-label">Patient</label><select class="form-select" name="patient_id" required><?php foreach ($patients as $p): ?><option value="<?= (int)$p['patient_id'] ?>" <?= (int)($record['patient_id'] ?? 0) === (int)$p['patient_id'] ? 'selected' : '' ?>><?= e($p['full_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label">Queue entry (optional)</label><select class="form-select" name="queue_id"><option value="">None</option><?php foreach ($queueEntries as $q): ?><option value="<?= (int)$q['queue_id'] ?>" <?= (int)($record['queue_id'] ?? 0) === (int)$q['queue_id'] ? 'selected' : '' ?>><?= e('#' . $q['queue_number'] . ' (' . $q['queue_date'] . ')') ?></option><?php endforeach; ?></select></div>
        <div class="col-md-5"><label class="form-label">Type</label><select class="form-select" name="type"><?php foreach (['booking_confirmation', 'queue_update', 'your_turn', 'reminder', 'report_link'] as $type): ?><option value="<?= $type ?>" <?= ($record['type'] ?? '') === $type ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $type))) ?></option><?php endforeach; ?></select></div>
      </div>
      <label class="form-label mt-2">Message</label><textarea class="form-control" name="message" maxlength="320" required><?= e($record['message'] ?? '') ?></textarea>
      <small class="text-muted">Creating a notification only records it as queued; it does not send an SMS.</small>
    <?php endif; ?>
    <div class="d-flex gap-2 mt-3"><button class="btn btn-success"><?= $record ? 'Save changes' : 'Create' ?></button><?php if ($record): ?><a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/staff/manage.php?section=<?= e($section) ?>">Cancel edit</a><?php endif; ?></div>
  </form>
  <?php endif; ?>
</div>

<div class="table-responsive"><table class="table bg-white align-middle">
  <thead><tr>
    <?php
    $headers = [
        'patients' => ['ID', 'Name', 'Phone', 'Email', 'State', 'Actions'],
        'appointments' => ['ID', 'Patient', 'Service', 'Date', 'Time', 'Status', 'Actions'],
        'staff' => ['ID', 'Name', 'Username', 'Role', 'State', 'Actions'],
        'services' => ['ID', 'Service', 'Avg. minutes', 'Capacity', 'State', 'Actions'],
        'queue' => ['ID', 'Patient', 'Service', 'Date', 'Number', 'Status', 'Actions'],
        'notifications' => ['ID', 'Patient', 'Type', 'Message', 'Delivery', 'Created', 'Actions'],
    ];
    foreach ($headers[$section] as $header): ?><th><?= e($header) ?></th><?php endforeach; ?>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $row): ?>
    <tr>
      <?php if ($section === 'patients'): ?>
        <td><?= (int)$row['patient_id'] ?></td><td><?= e($row['full_name']) ?></td><td><?= e($row['phone']) ?></td><td><?= e($row['email'] ?? '') ?></td><td><?= $row['is_active'] ? 'Active' : 'Inactive' ?></td>
        <td><a class="btn btn-sm btn-outline-success" href="<?= BASE_URL ?>/staff/patient-report.php?id=<?= (int)$row['patient_id'] ?>">Report</a> <a class="btn btn-sm btn-outline-success" href="<?= BASE_URL ?>/staff/manage.php?section=patients&edit=<?= (int)$row['patient_id'] ?>">Edit</a><?php if ($row['is_active']): ?><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['patient_id'] ?>"><button class="btn btn-sm btn-outline-danger" name="action" value="deactivate">Deactivate</button></form><?php endif; ?></td>
      <?php elseif ($section === 'appointments'): ?>
        <td><?= (int)$row['appointment_id'] ?></td><td><?= e($row['full_name']) ?></td><td><?= e($row['service_name']) ?></td><td><?= e($row['appointment_date']) ?></td><td><?= e(substr($row['slot_time'], 0, 5)) ?></td><td><?= e($row['status']) ?></td>
        <td><?php if ($row['status'] === 'booked'): ?><a class="btn btn-sm btn-outline-success" href="<?= BASE_URL ?>/staff/manage.php?section=appointments&edit=<?= (int)$row['appointment_id'] ?>">Edit</a><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['appointment_id'] ?>"><button class="btn btn-sm btn-outline-danger" name="action" value="cancel">Cancel</button></form><?php endif; ?></td>
      <?php elseif ($section === 'staff'): ?>
        <td><?= (int)$row['staff_id'] ?></td><td><?= e($row['full_name']) ?></td><td><?= e($row['username']) ?></td><td><?= e($row['role']) ?></td><td><?= $row['is_active'] ? 'Active' : 'Inactive' ?></td>
        <td><a class="btn btn-sm btn-outline-success" href="<?= BASE_URL ?>/staff/manage.php?section=staff&edit=<?= (int)$row['staff_id'] ?>">Edit</a><?php if ($row['is_active']): ?><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['staff_id'] ?>"><button class="btn btn-sm btn-outline-danger" name="action" value="deactivate">Deactivate</button></form><?php endif; ?></td>
      <?php elseif ($section === 'services'): ?>
        <td><?= (int)$row['service_id'] ?></td><td><?= e($row['service_name']) ?></td><td><?= (int)$row['avg_minutes'] ?></td><td><?= (int)$row['daily_capacity'] ?></td><td><?= $row['is_active'] ? 'Active' : 'Inactive' ?></td>
        <td><a class="btn btn-sm btn-outline-success" href="<?= BASE_URL ?>/staff/manage.php?section=services&edit=<?= (int)$row['service_id'] ?>">Edit</a><?php if ($row['is_active']): ?><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['service_id'] ?>"><button class="btn btn-sm btn-outline-danger" name="action" value="deactivate">Deactivate</button></form><?php endif; ?></td>
      <?php elseif ($section === 'queue'): ?>
        <td><?= (int)$row['queue_id'] ?></td><td><?= e($row['full_name']) ?></td><td><?= e($row['service_name']) ?></td><td><?= e($row['queue_date']) ?></td><td>#<?= (int)$row['queue_number'] ?></td><td><?= e($row['status']) ?><?= $row['is_emergency'] ? ' (priority)' : '' ?></td>
        <td><?php if ($row['status'] === 'waiting'): ?><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="queue_id" value="<?= (int)$row['queue_id'] ?>"><?php if (!$row['is_emergency']): ?><button class="btn btn-sm btn-outline-danger" name="action" value="priority">Priority</button><?php endif; ?><button class="btn btn-sm btn-outline-secondary" name="action" value="no_show">No-show</button></form><?php elseif ($row['status'] === 'called'): ?><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="queue_id" value="<?= (int)$row['queue_id'] ?>"><button class="btn btn-sm btn-success" name="action" value="served">Served</button><button class="btn btn-sm btn-outline-secondary" name="action" value="no_show">No-show</button></form><?php endif; ?></td>
      <?php elseif ($section === 'notifications'): ?>
        <td><?= (int)$row['notification_id'] ?></td><td><?= e($row['full_name']) ?></td><td><?= e($row['type']) ?></td><td><?= e($row['message']) ?></td><td><?= e($row['delivery_status']) ?></td><td><?= e($row['created_at']) ?></td>
        <td><a class="btn btn-sm btn-outline-success" href="<?= BASE_URL ?>/staff/manage.php?section=notifications&edit=<?= (int)$row['notification_id'] ?>">Edit</a><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['notification_id'] ?>"><button class="btn btn-sm btn-outline-danger" name="action" value="archive">Archive</button></form></td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="<?= count($headers[$section]) ?>" class="text-center text-muted">No records found.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php require __DIR__ . '/../partials/footer.php'; ?>