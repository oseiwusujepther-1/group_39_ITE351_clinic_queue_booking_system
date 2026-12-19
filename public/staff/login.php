<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../src/bootstrap.php';
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $st = $db->prepare("SELECT * FROM staff WHERE username=? AND is_active=1");
    $st->execute([trim($_POST['username'] ?? '')]);
    $s = $st->fetch();
    if ($s && password_verify($_POST['password'] ?? '', $s['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['staff_id'] = (int)$s['staff_id'];
        $_SESSION['staff_name'] = $s['full_name'];
        $_SESSION['staff_role'] = $s['role'];
        redirect('/staff/dashboard.php');
    }
    $error = 'Wrong username or password.';
}
$title = 'Staff login';
require __DIR__ . '/../partials/header.php';
?>
<div class="row justify-content-center"><div class="col-md-5">
  <h3>Staff login</h3>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="card card-body">
    <?= csrf_field() ?>
    <label class="form-label">Username</label>
    <input class="form-control mb-3" name="username" required>
    <label class="form-label">Password</label>
    <input class="form-control mb-3" type="password" name="password" required>
    <button class="btn btn-success">Login</button>
  </form>
</div></div>
<?php require __DIR__ . '/../partials/footer.php'; ?>