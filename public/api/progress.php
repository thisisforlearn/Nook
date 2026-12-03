<?php
// public/api/progress.php - Save reading progress (AJAX)
require __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
auth()->requireAuth();

// Accept POST with CSRF token (state-changing endpoint).
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    return;
}
$token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
if (!csrfCheck($token)) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid request']);
    return;
}

$bookId = filter_input(INPUT_POST, 'book', FILTER_VALIDATE_INT) ?: 0;
$page = filter_input(INPUT_POST, 'page', FILTER_VALIDATE_INT);
$total = filter_input(INPUT_POST, 'total', FILTER_VALIDATE_INT);
$page = $page !== false && $page !== null ? max(0, min(1000000, $page)) : 0;
$total = $total !== false && $total !== null ? max(0, min(1000000, $total)) : 0;

if (!$bookId) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing book id']);
    return;
}

$book = db()->fetch('SELECT id, is_public, uploader_id FROM books WHERE id = ?', [$bookId]);
if (!$book) {
    http_response_code(404);
    echo json_encode(['error' => 'Book not found']);
    return;
}
// Access control
$isPublic = (int) $book['is_public'] === 1;
$isOwner = (int) $book['uploader_id'] === auth()->userId();
$isAdmin = auth()->isAdmin();
if (!$isPublic && !$isOwner && !$isAdmin) {
    http_response_code(403);
    echo json_encode(['error' => 'Access denied']);
    return;
}

$percent = ($page > 0 && $total > 0) ? round(min(100, $page / $total * 100), 2) : 0.0;
badge()->updateProgress(auth()->userId(), $bookId, 0, $page, $percent);
badge()->check(auth()->userId());

echo json_encode(['ok' => true, 'percent' => $percent]);
