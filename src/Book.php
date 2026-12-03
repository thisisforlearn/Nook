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
        $ext = strtolower(pathinfo($fileData['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) {
            throw new InvalidArgumentException('Only PDF, EPUB and TXT files are allowed.');
        }

        $maxBytes = (int) Config::get('MAX_UPLOAD_MB', 50) * 1024 * 1024;
        if ($fileData['size'] > $maxBytes) {
            throw new InvalidArgumentException('File is too large (max ' . Config::get('MAX_UPLOAD_MB', 50) . ' MB).');
        }
        if ($fileData['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Upload failed with error code ' . (int) $fileData['error']);
        }

        $fileType = match ($ext) {
            'pdf' => 'pdf',
            'epub' => 'epub',
            'txt' => 'txt',
            default => 'other',
        };

        $fileName = uniqid('book_', true) . '.' . $ext;
        $dest = 'public/books/uploads/' . $fileName;
        if (!move_uploaded_file($fileData['tmp_name'], $dest)) {
            throw new RuntimeException('Could not store uploaded file.');
        }

        // Extract cover if EPUB
        $cover = null;
        if ($ext === 'epub') {
            $cover = Reader::extractCover($dest);
            if ($cover && !copy($cover, 'public/books/covers/' . $fileName . '.jpg')) {
                $cover = null;
            }
            @unlink($cover);
        }
        if (!$cover) {
            $cover = 'assets/default-cover.svg';
        }

        $id = $this->db->insert('books', [
            'title' => $meta['title'] ?? basename($fileData['name'], '.' . $ext),
            'author' => $meta['author'] ?? null,
            'description' => $meta['description'] ?? null,
            'cover' => $cover,
            'file_path' => $dest,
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
        $this->db->update('books', ['download_count' => 'download_count + 1'], 'id = ?', [$id]);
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

        if ($book['file_path'] && file_exists($book['file_path'])) {
            @unlink($book['file_path']);
        }
        if ($book['cover'] && str_starts_with($book['cover'], 'public/books/covers/') && file_exists($book['cover'])) {
            @unlink($book['cover']);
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
}
