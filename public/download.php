<?php
// public/download.php - Serve a book file for download / inline viewing
// Only serves books by ID (never raw file paths). Access control:
//  - Public books: anyone can download
//  - Non-public books: only the uploader or an admin
require __DIR__ . '/bootstrap.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    exit('Missing book id.');
}

$book = db()->fetch('SELECT * FROM books WHERE id = ?', [$id]);
if (!$book) {
    http_response_code(404);
    exit('Book not found.');
}

// Authorization: public books are open; others require ownership or admin.
$isPublic = (int) $book['is_public'] === 1;
$isOwner = auth()->isLoggedIn() && (int) $book['uploader_id'] === auth()->userId();
$isAdmin = auth()->isLoggedIn() && auth()->isAdmin();
if (!$isPublic && !$isOwner && !$isAdmin) {
    http_response_code(403);
    exit('You do not have access to this book.');
}

$real = realpath($book['file_path']);
if (!$real || !file_exists($real)) {
    http_response_code(404);
    exit('File not found.');
}

// Security: ensure the resolved path is under the uploads directory.
$allowed = realpath(__DIR__ . '/books/uploads') ?: __DIR__ . '/books/uploads';
$realNorm = str_replace('\\', '/', $real);
$allowedNorm = rtrim(str_replace('\\', '/', $allowed), '/');
if (!str_starts_with($realNorm, $allowedNorm . '/') && $realNorm !== $allowedNorm) {
    http_response_code(403);
    exit('Forbidden file.');
}

$mime = match (strtolower($book['file_type'])) {
    'pdf' => 'application/pdf',
    'epub' => 'application/epub+zip',
    'txt' => 'text/plain; charset=utf-8',
    default => 'application/octet-stream',
};

$size = filesize($real);
header('Content-Type: ' . $mime);
header('Content-Length: ' . $size);
header('Content-Disposition: inline; filename="' . basename($real) . '"');
header('Accept-Ranges: bytes');
header('Cache-Control: public, max-age=31536000');
readfile($real);

// Increment download count only after the file has been streamed.
book()->incrementDownloads((int) $book['id']);
exit;
