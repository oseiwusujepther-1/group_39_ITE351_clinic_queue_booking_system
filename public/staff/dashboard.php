<?php
require __DIR__ . '/../../src/bootstrap.php';
require_staff_role($db, ['receptionist', 'nurse', 'admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $qid = (int)($_POST['queue_id'] ?? 0);
    switch ($_POST['action'] ?? '') {
        case 'call_next':
            $n = $queue->callNext((int)$_SESSION['staff_id']);
            $n ? flash("Called queue no. {$n['queue_number']}.", 'success') : flash('Nobody is waiting.', 'info');
            break;
        case 'served':
            $reportSent = $queue->markServed($qid);
            if ($reportSent === null) {
                flash('This queue entry is no longer active.', 'warning');
                break;
            }
            flash($reportSent
                ? 'Marked as served. The patient report link is queued for SMS delivery.'
                : 'Marked as served, but the report link SMS could not be queued.', $reportSent ? 'success' : 'warning');
            break;
        case 'no_show':
            flash($queue->markNoShow($qid) ? 'Marked as no-show.' : 'This queue entry is no longer active.', 'warning');
            break;
        case 'emergency':
            flash($queue->setEmergency($qid, true) ? 'Moved to priority.' : 'This queue entry is no longer waiting or is already priority.', 'warning');
            break;
    }
    redirect('/staff/dashboard.php');
}

$q = $queue->todayQueue();
$title = 'Staff dashboard';
$refresh = 20;
require __DIR__ . '/../partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h3>Today's queue</h3>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/staff/daily_report.php">Today's served report</a>
    <a class="btn btn-outline-success" href="<?= BASE_URL ?>/staff/manage.php">Manage records</a>
    <form method="post"><?= csrf_field() ?>
      <button name="action" value="call_next" class="btn btn-success btn-lg">Call next patient</button>
    </form>
  </div>
</div>

<h5>Currently with staff</h5>
<div class="table-responsive mb-4"><table class="table bg-white align-middle">
  <?php foreach ($q['called'] as $c): ?>
  <tr>
    <td>#<?= (int)$c['queue_number'] ?></td><td><?= e($c['full_name']) ?></td><td><?= e($c['service_name']) ?></td>
    <td class="text-end"><form method="post" class="d-inline"><?= csrf_field() ?>
      <input type="hidden" name="queue_id" value="<?= (int)$c['queue_id'] ?>">
      <button name="action" value="served" class="btn btn-sm btn-success">Served</button>
      <button name="action" value="no_show" class="btn btn-sm btn-outline-secondary">No-show</button>
    </form></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$q['called']): ?><tr><td class="text-muted">Nobody called yet.</td></tr><?php endif; ?>
</table></div>

<h5>Waiting (<?= count($q['waiting']) ?>)</h5>
<div class="table-responsive"><table class="table bg-white align-middle">
  <?php foreach ($q['waiting'] as $w): ?>
  <tr class="<?= $w['is_emergency'] ? 'table-danger' : '' ?>">
    <td>#<?= (int)$w['queue_number'] ?></td><td><?= e($w['full_name']) ?></td><td><?= e($w['service_name']) ?></td>
    <td class="text-end"><form method="post" class="d-inline"><?= csrf_field() ?>
      <input type="hidden" name="queue_id" value="<?= (int)$w['queue_id'] ?>">
      <?php if (!$w['is_emergency']): ?>
        <button name="action" value="emergency" class="btn btn-sm btn-outline-danger">Priority</button>
      <?php endif; ?>
      <button name="action" value="no_show" class="btn btn-sm btn-outline-secondary">No-show</button>
    </form></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$q['waiting']): ?><tr><td class="text-muted">Nobody waiting.</td></tr><?php endif; ?>
</table></div>
<?php require __DIR__ . '/../partials/footer.php'; ?>