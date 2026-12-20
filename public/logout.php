<?php
require __DIR__ . '/../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
csrf_check();

$_SESSION = [];
session_regenerate_id(true);
flash('You have been logged out.', 'success');
redirect('/');