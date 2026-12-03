<?php
// public/api/progress.php - Save reading progress (AJAX)
require __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');
auth()->requireAuth();

$bookId = filter_input(INPUT_GET, 'book', FILTER_VALIDATE_INT);
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$total = filter_input(INPUT_GET, 'total', FILTER_VALIDATE_INT);

if (!$bookId) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing book id']);
    return;
}

$percent = 0;
if ($page && $total) {
    $percent = round(($page / $total) * 100, 2);
}

badge()->updateProgress(auth()->userId(), $bookId, 0, $page, $percent);
badge()->check(auth()->userId());

echo json_encode(['ok' => true, 'percent' => $percent]);
