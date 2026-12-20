<?php
require __DIR__ . '/../../src/bootstrap.php';

$reportToken = $_GET['token'] ?? $_POST['report_token'] ?? '';
$linkExpiresAt = null;
if (is_string($reportToken) && preg_match('/\A[a-f0-9]{48}\z/', $reportToken)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
    }
    $linkSt = $db->prepare(
        'SELECT patient_id, expires_at FROM patient_report_links WHERE token_hash=? AND expires_at>NOW()'
    );
    $linkSt->execute([hash('sha256', $reportToken)]);
    $reportLink = $linkSt->fetch();
    if (!$reportLink) {
        http_response_code(403);
        exit('This patient report link is invalid or has expired.');
    }
    $patientId = (int)$reportLink['patient_id'];
    $linkExpiresAt = $reportLink['expires_at'];
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        ?>
        <!doctype html>
        <html lang="en">
        <head>
          <meta charset="utf-8">
          <meta name="viewport" content="width=device-width, initial-scale=1">
          <title>Open patient report</title>
          <link href="<?= BASE_URL ?>/styles.css" rel="stylesheet">
        </head>
        <body class="clinic-app">
          <main class="patient-report">
            <h1>Open your patient report</h1>
            <p>This private report link expires <?= e($linkExpiresAt) ?>.</p>
            <form method="post" action="<?= BASE_URL ?>/staff/patient-report.php">
              <?= csrf_field() ?>
              <input type="hidden" name="report_token" value="<?= e($reportToken) ?>">
              <button class="btn btn-success" type="submit">View report</button>
            </form>
          </main>
        </body>
        </html>
        <?php
        exit;
    }
} else {
    require_staff_role($db, ['receptionist', 'nurse', 'admin']);
    $patientId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$patientId || $patientId < 1) {
        http_response_code(400);
        exit('A valid patient ID is required.');
    }
}

$patientSt = $db->prepare(
    'SELECT patient_id, full_name, phone, email, location, is_active, created_at
     FROM patients WHERE patient_id=?'
);
$patientSt->execute([$patientId]);
$patient = $patientSt->fetch();
if (!$patient) {
    http_response_code(404);
    exit('Patient not found.');
}

$appointmentSt = $db->prepare(
    'SELECT a.appointment_id, a.appointment_date, a.slot_time, a.reason, a.status,
            s.service_name, q.queue_number, q.status AS queue_status
     FROM appointments a
     JOIN services s ON s.service_id=a.service_id
     LEFT JOIN queue_entries q ON q.appointment_id=a.appointment_id
     WHERE a.patient_id=?
     ORDER BY a.appointment_date DESC, a.slot_time DESC, a.appointment_id DESC'
);
$appointmentSt->execute([$patientId]);
$appointments = $appointmentSt->fetchAll();

$title = 'Patient report - ' . $patient['full_name'];
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?></title>
  <link href="<?= BASE_URL ?>/styles.css" rel="stylesheet">
</head>
<body class="clinic-app patient-report-page">
  <main class="patient-report">
    <?php if (!empty($config['demo_mode'])): ?><p class="report-link-notice"><strong>DEMO ONLY:</strong> Do not enter real patient details or photos.</p><?php endif; ?>
    <div class="report-actions">
      <button class="btn btn-success" type="button" onclick="window.print()">Print / Save as PDF</button>
      <?php if (!$linkExpiresAt): ?><a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/staff/manage.php?section=patients">Back to patients</a><?php endif; ?>
    </div>
    <?php if ($linkExpiresAt): ?><p class="report-link-notice">This private link expires <?= e($linkExpiresAt) ?>.</p><?php endif; ?>

    <header class="report-header">
      <div>
        <p class="report-kicker">Clinic Queue</p>
        <h1>Patient Report</h1>
        <p class="report-subtitle">Patient profile and appointment history</p>
      </div>
      <div class="report-meta">
        <strong>Report date</strong>
        <span><?= e(date('Y-m-d H:i')) ?></span>
        <strong>Patient ID</strong>
        <span><?= (int)$patient['patient_id'] ?></span>
      </div>
    </header>

    <section class="report-section">
      <h2>Patient details</h2>
      <dl class="report-details">
        <div><dt>Full name</dt><dd><?= e($patient['full_name']) ?></dd></div>
        <div><dt>Phone</dt><dd><?= e($patient['phone']) ?></dd></div>
        <div><dt>Email</dt><dd><?= e($patient['email'] ?: 'Not provided') ?></dd></div>
        <div><dt>Location</dt><dd><?= e($patient['location'] ?: 'Not provided') ?></dd></div>
        <div><dt>Account status</dt><dd><?= (int)$patient['is_active'] ? 'Active' : 'Inactive' ?></dd></div>
        <div><dt>Registered</dt><dd><?= e($patient['created_at']) ?></dd></div>
      </dl>
    </section>

    <section class="report-section">
      <h2>Appointments and queue history</h2>
      <?php if ($appointments): ?>
        <table class="report-table">
          <thead>
            <tr>
              <th>Date</th>
              <th>Time</th>
              <th>Service</th>
              <th>Appointment status</th>
              <th>Queue</th>
              <th>Reason</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($appointments as $appointment): ?>
              <tr>
                <td><?= e($appointment['appointment_date']) ?></td>
                <td><?= e(substr($appointment['slot_time'], 0, 5)) ?></td>
                <td><?= e($appointment['service_name']) ?></td>
                <td><?= e(ucwords(str_replace('_', ' ', $appointment['status']))) ?></td>
                <td><?= $appointment['queue_number'] === null ? '—' : '#' . (int)$appointment['queue_number'] . ' (' . e($appointment['queue_status']) . ')' ?></td>
                <td><?= e($appointment['reason'] ?: '—') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p class="report-empty">No appointments recorded.</p>
      <?php endif; ?>
    </section>

    <footer class="report-footer">
      Confidential patient information. Share and store this report securely.
    </footer>
  </main>
</body>
</html>