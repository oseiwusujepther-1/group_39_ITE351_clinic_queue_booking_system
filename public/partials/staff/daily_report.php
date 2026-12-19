<?php
require __DIR__ . '/../../src/bootstrap.php';
require_staff_role($db, ['receptionist', 'nurse', 'admin']);

$date = $_GET['date'] ?? date('Y-m-d');
$parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) {
    http_response_code(400);
    exit('Choose a valid report date.');
}

$st = $db->prepare(
    "SELECT q.queue_number, q.served_at, p.patient_id, p.full_name, p.phone,
            s.service_name, a.appointment_date
     FROM queue_entries q
     JOIN appointments a ON a.appointment_id=q.appointment_id
     JOIN patients p ON p.patient_id=a.patient_id
     JOIN services s ON s.service_id=a.service_id
     WHERE q.status='served' AND DATE(q.served_at)=?
     ORDER BY q.served_at, q.queue_number"
);
$st->execute([$date]);
$servedPatients = $st->fetchAll();

$title = 'Daily served patients report';
header('Cache-Control: private, no-store');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> - <?= e($date) ?></title>
  <link href="<?= BASE_URL ?>/styles.css" rel="stylesheet">
</head>
<body class="clinic-app patient-report-page">
  <main class="patient-report">
    <div class="report-actions">
      <form method="get" class="d-flex align-items-center gap-2">
        <label class="form-label mb-0" for="report-date">Report date</label>
        <input class="form-control" id="report-date" type="date" name="date" value="<?= e($date) ?>" required>
        <button class="btn btn-outline-success" type="submit">View</button>
      </form>
      <button class="btn btn-success" type="button" onclick="window.print()">Print A4 report</button>
      <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/staff/dashboard.php">Back to dashboard</a>
    </div>

    <header class="report-header">
      <div>
        <p class="report-kicker">Clinic Queue</p>
        <h1>Daily Served Patients Report</h1>
        <p class="report-subtitle">Patients served on <?= e($date) ?></p>
      </div>
      <div class="report-meta">
        <strong>Generated</strong>
        <span><?= e(date('Y-m-d H:i')) ?></span>
        <strong>Total served</strong>
        <span><?= count($servedPatients) ?></span>
      </div>
    </header>

    <section class="report-section">
      <?php if ($servedPatients): ?>
        <table class="report-table">
          <thead>
            <tr>
              <th>#</th>
              <th>Queue no.</th>
              <th>Patient</th>
              <th>Phone</th>
              <th>Service</th>
              <th>Served at</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($servedPatients as $index => $patient): ?>
              <tr>
                <td><?= $index + 1 ?></td>
                <td>#<?= (int)$patient['queue_number'] ?></td>
                <td><?= e($patient['full_name']) ?></td>
                <td><?= e($patient['phone']) ?></td>
                <td><?= e($patient['service_name']) ?></td>
                <td><?= e($patient['served_at']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p class="report-empty">No patients were marked as served on this date.</p>
      <?php endif; ?>
    </section>

    <footer class="report-footer">
      Confidential patient information. Share and store this report securely.
    </footer>
  </main>
</body>
</html>