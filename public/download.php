<?php
// public/download.php - Serve a book file for download / inline viewing
require __DIR__ . '/bootstrap.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$file = $_GET['file'] ?? '';

$book = null;
$real = null;
if ($id) {
    $book = book()->find($id);
    if ($book) {
        $real = realpath($book['file_path']);
    }
} elseif ($file) {
    $real = realpath($file);
    $allowed = realpath(__DIR__ . '/books/uploads');
    if (!$real || !$allowed || strpos($real, $allowed . DIRECTORY_SEPARATOR) !== 0) {
        http_response_code(403);
        exit('Forbidden');
    }
    $book = book()->db->fetch('SELECT * FROM books WHERE file_path = ?', [$real]);
}

if (!$book || !$real || !file_exists($real)) {
    http_response_code(404);
    exit('File not found.');
}

book()->incrementDownloads((int) $book['id']);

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
exit;
