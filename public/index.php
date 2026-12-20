<?php
$config = require __DIR__ . '/../config/config.php';
if (!defined('BASE_URL')) {
    define('BASE_URL', $config['base_url'] ?? '/clinic_queue/public');
}
require_once __DIR__ . '/../src/helpers.php';
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$title = 'Clinic Appointment Queue';
require_once __DIR__ . '/partials/header.php';
?>
<div class="hero-panel p-5 bg-white rounded shadow-sm text-center">
  <h1>Skip the long wait</h1>
  <p class="lead">Book a slot, check in when you arrive, and get an SMS when your turn is near.</p>
  <a class="btn btn-success btn-lg" href="<?= BASE_URL ?>/register.php">Register</a>
  <a class="btn btn-outline-success btn-lg" href="<?= BASE_URL ?>/login.php">Login</a>
  <a class="btn btn-outline-secondary btn-lg" href="<?= BASE_URL ?>/queue.php">See live queue</a>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>