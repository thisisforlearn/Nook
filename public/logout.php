<?php
// public/logout.php - Log out (POST only, CSRF protected)
require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

$csrf = $_POST['csrf_token'] ?? '';
if (!csrfCheck($csrf)) {
    http_response_code(403);
    exit('Invalid request.');
}

auth()->logout();
header('Location: ' . BASE_URL . '/login.php');
exit;
