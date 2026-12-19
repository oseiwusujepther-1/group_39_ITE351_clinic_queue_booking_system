<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
echo "STEP 1 - PHP works<br>";
require __DIR__ . '/../../src/bootstrap.php';
echo "STEP 2 - bootstrap loaded<br>";
var_dump($db);
echo "<br>STEP 3 - DB connected<br>";
require __DIR__ . '/../partials/header.php';
echo "STEP 4 - header loaded<br>";