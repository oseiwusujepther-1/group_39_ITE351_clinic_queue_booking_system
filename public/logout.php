<?php
require __DIR__ . '/../src/bootstrap.php';

$_SESSION = [];
session_regenerate_id(true);
flash('You have been logged out.', 'success');
redirect('/');