<?php
// src/Book.php - Book domain logic for Nook

declare(strict_types=1);

namespace Nook;

use InvalidArgumentException;
use RuntimeException;

class Book
{
    private Database $db;
    private Badge $badge;
    private Auth $auth;

    public function __construct(Database $db, Badge $badge, Auth $auth)
    {
        $this->db = $db;
        $this->badge = $badge;
        $this->auth = $auth;
    }

    /**
     * Absolute path to the uploads directory (CWD-independent).
     */
    public static function uploadDir(): string
    {
        return dirname(__DIR__) . '/public/books/uploads';
    }

    /**
     * Absolute path to the covers directory (CWD-independent).
     */
    public static function coverDir(): string
    {
        return dirname(__DIR__) . '/public/books/covers';
    }

    /**
     * Resolve a stored file_path to an absolute filesystem path.
     * Accepts both old relative paths (public/books/uploads/name.ext)
     * and new basename-only values.
     */
    public static function resolveFilePath(string $stored): string
    {
        return self::uploadDir() . '/' . basename($stored);
    }

    /**
     * Convert a filesystem cover path to a web URL path relative to public/.
     * Accepts old (public/books/covers/x.jpg) and new (books/covers/x.jpg) values.
     */
    public static function coverUrl(string $cover): string
    {
        if (str_starts_with($cover, 'public/')) {
            return substr($cover, strlen('public/'));
        }
        return $cover;
    }

    /**
     * Check whether the cover file exists on disk (CWD-independent).
     */
    public static function coverExists(string $cover): bool
    {
        $url = self::coverUrl($cover);
        if ($url === '' || str_contains($url, '://')) {
            return false;
        }
        $path = dirname(__DIR__) . '/public/' . ltrim($url, '/');
        return is_file($path);
    }

    /**
     * Check if a user can view a book.
     * Public books are open to everyone; non-public books require ownership or admin.
     */
    public function canView(int $bookId, int $userId, bool $isAdmin): bool
    {
        $book = $this->find($bookId);
        if (!$book) {
            return false;
        }
        return (int) $book['is_public'] === 1
            || $isAdmin
            || (int) $book['uploader_id'] === $userId;
    }

    public function all(?string $type = null, ?string $search = null): array
    {
        $sql = 'SELECT b.*, u.username AS uploader_name
                FROM books b
                JOIN users u ON u.id = b.uploader_id
                WHERE b.is_public = 1';
        $params = [];
        if ($type) {
            $sql .= ' AND b.file_type = ?';
            $params[] = $type;
        }
        if ($search !== null && $search !== '') {
            $sql .= ' AND (b.title LIKE ? OR b.author LIKE ? OR b.description LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $sql .= ' ORDER BY b.created_at DESC';
        return $this->db->fetchAll($sql, $params);
    }

    public function find(int $id): ?array
    {
        return $this->db->fetch(
            'SELECT b.*, u.username AS uploader_name
             FROM books b
             JOIN users u ON u.id = b.uploader_id
             WHERE b.id = ?',
            [$id]
        );
    }

    public function upload(int $uploaderId, array $fileData, array $meta): int
    {
        $allowed = ['pdf', 'epub', 'txt'];
        $coverAllowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $coverMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

        $coverTheme = $meta['cover_theme'] ?? 'default';
        $coverThemes = ['default', 'fiction', 'nonfiction', 'poetry', 'scifi', 'mystery'];
        if (!in_array($coverTheme, $coverThemes, true)) {
            $coverTheme = 'default';
        }

        // Check upload error FIRST — before reading size/name/extension.
        if ($fileData['error'] !== UPLOAD_ERR_OK) {
            $messages = [
                UPLOAD_ERR_INI_SIZE => 'File exceeds PHP upload_max_filesize.',
                UPLOAD_ERR_FORM_SIZE => 'File exceeds HTML form max size.',
                UPLOAD_ERR_PARTIAL => 'File was only partially uploaded.',
                UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder.',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
                UPLOAD_ERR_EXTENSION => 'PHP extension blocked the upload.',
            ];
            throw new InvalidArgumentException($messages[$fileData['error']] ?? 'Upload failed with error code ' . (int) $fileData['error']);
        }

        $ext = strtolower(pathinfo($fileData['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) {
            throw new InvalidArgumentException('Only PDF, EPUB and TXT files are allowed.');
        }

        // MIME-type validation using finfo (magic bytes), not just extension.
        // Gracefully skip if fileinfo extension is not available.
        $finfo = null;
        if (function_exists('finfo_file')) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($fileData['tmp_name']);
            $allowedMimes = [
                'pdf' => 'application/pdf',
                'epub' => 'application/epub+zip',
                'txt' => 'text/plain',
            ];
            if (!isset($allowedMimes[$ext]) || strpos($mime, $allowedMimes[$ext]) === false) {
                throw new InvalidArgumentException('File type does not match its extension.');
            }
        }

        $maxBytes = (int) Config::get('MAX_UPLOAD_MB', 50) * 1024 * 1024;
        $phpMax = $this->parseIniSize(ini_get('upload_max_filesize'));
        $postMax = $this->parseIniSize(ini_get('post_max_size'));
        $effectiveMax = min($maxBytes, $phpMax, $postMax);
        if ($fileData['size'] > $effectiveMax) {
            throw new InvalidArgumentException('File is too large (max ' . floor($effectiveMax / 1024 / 1024) . ' MB).');
        }

        $fileType = match ($ext) {
            'pdf' => 'pdf',
            'epub' => 'epub',
            'txt' => 'txt',
            default => 'other',
        };

        $fileName = uniqid('book_', true) . '.' . $ext;
        $uploadDir = self::uploadDir();
        $coverDir = self::coverDir();
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        if (!is_dir($coverDir)) {
            mkdir($coverDir, 0755, true);
        }
        $dest = $uploadDir . '/' . $fileName;
        if (!move_uploaded_file($fileData['tmp_name'], $dest)) {
            throw new RuntimeException('Could not store uploaded file.');
        }

        // Determine cover: uploaded cover > EPUB extraction > theme SVG > default
        $cover = null;

        // User-uploaded cover image
        $coverFile = $meta['cover_file'] ?? null;
        if ($coverFile && isset($coverFile['tmp_name']) && $coverFile['error'] === UPLOAD_ERR_OK) {
            $coverExt = strtolower(pathinfo($coverFile['name'], PATHINFO_EXTENSION));
            if (in_array($coverExt, $coverAllowed, true)) {
                $coverMimeOk = true;
                if ($finfo !== null) {
                    $coverMime = $finfo->file($coverFile['tmp_name']);
                    if (!in_array($coverMime, $coverMimes, true)) {
                        $coverMimeOk = false;
                    }
                }
                if ($coverMimeOk) {
                    $coverFileName = uniqid('cover_', true) . '.' . $coverExt;
                    $coverDest = $coverDir . '/' . $coverFileName;
                    if (move_uploaded_file($coverFile['tmp_name'], $coverDest)) {
                        // Store web-relative path (relative to public/ doc root)
                        $cover = 'books/covers/' . $coverFileName;
                    }
                }
            }
        }

        // Extract cover from EPUB if no custom cover
        if (!$cover && $ext === 'epub') {
            $epubCover = Reader::extractCover($dest);
            if ($epubCover) {
                $coverFileName = $fileName . '.jpg';
                $coverDest = $coverDir . '/' . $coverFileName;
                if (copy($epubCover, $coverDest)) {
                    $cover = 'books/covers/' . $coverFileName;
                }
                @unlink($epubCover);
            }
        }

        // Fall back to theme SVG
        if (!$cover) {
            $cover = 'assets/covers/' . $coverTheme . '.svg';
        }

        $id = $this->db->insert('books', [
            'title' => $meta['title'] ?? basename($fileData['name'], '.' . $ext),
            'author' => $meta['author'] ?? null,
            'description' => $meta['description'] ?? null,
            'cover' => $cover,
            // Store only the basename — resolution is CWD-independent via resolveFilePath()
            'file_path' => $fileName,
            'file_type' => $fileType,
            'file_size' => (int) $fileData['size'],
            'uploader_id' => $uploaderId,
            'is_public' => 1,
            'download_count' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->badge->check($uploaderId);
        return $id;
    }

    public function incrementDownloads(int $id): void
    {
        // Raw SQL: Database::update() binds values as strings, which would store
        // the literal text 'download_count + 1' instead of incrementing.
        $this->db->query('UPDATE books SET download_count = download_count + 1 WHERE id = ?', [$id]);
    }

    public function delete(int $id, int $userId, bool $isAdmin): bool
    {
        $book = $this->find($id);
        if (!$book) {
            return false;
        }
        if (!$isAdmin && (int) $book['uploader_id'] !== $userId) {
            return false;
        }

        $this->db->delete('reading_progress', 'book_id = ?', [$id]);
        $this->db->delete('books', 'id = ?', [$id]);

        $filePath = self::resolveFilePath($book['file_path']);
        if (file_exists($filePath)) {
            @unlink($filePath);
        }
        $cover = $book['cover'] ?? '';
        if (str_starts_with($cover, 'books/covers/')) {
            $coverPath = dirname(__DIR__, 2) . '/data/' . $cover;
            if (file_exists($coverPath)) {
                @unlink($coverPath);
            }
        }
        return true;
    }

    public function myBooks(int $userId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM books WHERE uploader_id = ? ORDER BY created_at DESC',
            [$userId]
        );
    }

    public function count(): int
    {
        return (int) $this->db->fetch('SELECT COUNT(*) AS c FROM books WHERE is_public = 1')->fetchColumn();
    }

    public function search(string $query): array
    {
        return $this->all(null, $query);
    }

    // Parse PHP ini size strings like "2M", "1G", "512K" into bytes.
    private function parseIniSize(string $size): int
    {
        $size = trim($size);
        $last = strtolower($size[strlen($size) - 1] ?? '');
        $val = (int) $size;
        switch ($last) {
            case 'g': $val *= 1024;
            case 'm': $val *= 1024;
            case 'k': $val *= 1024;
        }
        return $val;
    }
}
