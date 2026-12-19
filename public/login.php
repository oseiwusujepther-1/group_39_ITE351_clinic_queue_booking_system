<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../src/bootstrap.php';

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Clean phone number - remove spaces
    $phone = preg_replace('/\s+/', '', $_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';

    // Ghana phone fix: user may type 054... but DB has 23354... or +23354...
    // So we try all 3 formats
    $phone_variants = [$phone];
    if (str_starts_with($phone, '0')) {
        $phone_variants[] = '233' . substr($phone, 1);
        $phone_variants[] = '+233' . substr($phone, 1);
    }
    if (str_starts_with($phone, '233')) {
        $phone_variants[] = '0' . substr($phone, 3);
        $phone_variants[] = '+' . $phone;
    }
    if (str_starts_with($phone, '+233')) {
        $phone_variants[] = substr($phone, 1);
        $phone_variants[] = '0' . substr($phone, 4);
    }
    $phone_variants = array_unique($phone_variants);

    // Build query for all variants
    $placeholders = implode(',', array_fill(0, count($phone_variants), '?'));
    $st = $db->prepare("SELECT * FROM patients WHERE phone IN ($placeholders) AND is_active=1");
    $st->execute($phone_variants);
    $p = $st->fetch();

    if ($p && password_verify($password, $p['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['patient_id'] = (int)$p['patient_id'];
        $_SESSION['patient_name'] = $p['full_name'];
        redirect('/dashboard.php');
    }
    $error = 'Wrong phone number or password.';
}
$title = 'Patient login';
require __DIR__ . '/partials/header.php';
?>
<div class="row justify-content-center"><div class="col-md-5">
  <h3>Patient login</h3>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="card card-body">
    <?= csrf_field() ?>
    <label class="form-label">Phone</label>
    <input class="form-control mb-3" name="phone" required>
    <label class="form-label">Password</label>
    <input class="form-control mb-3" type="password" name="password" required>
    <button class="btn btn-success">Login</button>
  </form>
</div></div>
<?php require __DIR__ . '/partials/footer.php'; ?>