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

// Resolve stored basename to an absolute path (CWD-independent).
$real = \Nook\Book::resolveFilePath($book['file_path']);
if (!file_exists($real)) {
    http_response_code(404);
    exit('File not found.');
}

// Security: ensure the resolved path is under the uploads directory.
$allowed = \Nook\Book::uploadDir();
$realNorm = str_replace('\\', '/', $real);
$allowedNorm = rtrim(str_replace('\\', '/', $allowed), '/');
if (!str_starts_with($realNorm, $allowedNorm . '/')) {
    http_response_code(403);
    exit('Forbidden file.');
}

$mime = match (strtolower($book['file_type'])) {
    'pdf' => 'application/pdf',
    'epub' => 'application/epub+zip',
    'txt' => 'text/plain; charset=utf-8',
    default => 'application/octet-stream',
};

// Release the session lock before streaming so other requests aren't blocked.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$size = filesize($real);
$mtime = filemtime($real);
$etag = '"' . md5($real . '|' . $size . '|' . $mtime) . '"';

header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');
header('Cache-Control: ' . ($isPublic ? 'private, max-age=86400' : 'private, no-store'));
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
header('Content-Disposition: inline; filename="' . basename($real) . '"');
header('X-Content-Type-Options: nosniff');

// Conditional GET support
if ((isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag)
    || (isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) && strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) >= $mtime)) {
    http_response_code(304);
    exit;
}

// HTTP Range support (PDF.js requests byte ranges instead of the whole file).
$start = 0;
$end = $size - 1;
if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
    if ($m[1] !== '') {
        $start = (int) $m[1];
    }
    if ($m[2] !== '') {
        $end = min((int) $m[2], $size - 1);
    }
    if ($start > $end || $start >= $size) {
        header('Content-Range: bytes */' . $size);
        http_response_code(416);
        exit;
    }
    http_response_code(206);
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}

header('Content-Length: ' . ($end - $start + 1));
$fh = fopen($real, 'rb');
fseek($fh, $start);
$remaining = $end - $start + 1;
while ($remaining > 0 && !feof($fh)) {
    $chunk = fread($fh, min(65536, $remaining));
    if ($chunk === false) {
        break;
    }
    echo $chunk;
    $remaining -= strlen($chunk);
}
fclose($fh);

// Count only a complete GET as a download (not every range chunk).
if ($start === 0 && $end === $size - 1) {
    book()->incrementDownloads((int) $book['id']);
}
exit;
