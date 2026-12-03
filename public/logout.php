<?php
// public/logout.php
require __DIR__ . '/bootstrap.php';
auth()->logout();
header('Location: ' . BASE_URL . '/login.php');
exit;
