<?php
// src/Badge.php - Badge / achievement engine for Nook

declare(strict_types=1);

namespace Nook;

class Badge
{
    private Database $db;
    private Auth $auth;

    // Slug => [name, description, condition_type, condition_value, icon]
    private const CATALOG = [
        'first_upload' => [
            'First Upload',
            'Uploaded your first book to Nook.',
            'uploads',
            1,
            '📤',
        ],
        'collector' => [
            'Collector',
            'Uploaded 5 books.',
            'uploads',
            5,
            '📚',
        ],
        'patron' => [
            'Patron',
            'Uploaded 10 books.',
            'uploads',
            10,
            '🏛️',
        ],
        'first_read' => [
            'First Read',
            'Started reading your first book.',
            'reads',
            1,
            '📖',
        ],
        'finisher' => [
            'Finisher',
            'Finished reading a book 100%.',
            'finishes',
            1,
            '🏁',
        ],
        'voracious' => [
            'Voracious Reader',
            'Finished 5 books.',
            'finishes',
            5,
            '⚡',
        ],
        'bookworm' => [
            'Bookworm',
            'Finished 10 books.',
            'finishes',
            10,
            '🐛',
        ],
    ];

    public function __construct(Database $db, Auth $auth)
    {
        $this->db = $db;
        $this->auth = $auth;
    }

    private static ?bool $catalogSeeded = null;

    public function seedCatalog(): void
    {
        if (self::$catalogSeeded) {
            return;
        }
        // Single query to find missing badges (was one query per badge on every request).
        $existing = array_column($this->db->fetchAll('SELECT slug FROM badges'), 'slug');
        $missing = array_diff(array_keys(self::CATALOG), $existing);
        if (!$missing) {
            self::$catalogSeeded = true;
            return;
        }
        foreach ($missing as $slug) {
            [$name, $description, $type, $value, $icon] = self::CATALOG[$slug];
            $this->db->insert('badges', [
                'slug' => $slug,
                'name' => $name,
                'description' => $description,
                'icon' => $icon,
                'condition_type' => $type,
                'condition_value' => $value,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        self::$catalogSeeded = true;
    }

    // Check and award any newly earned badges for a user.
    public function check(int $userId): array
    {
        $earned = [];
        $stats = $this->stats($userId);
        $badges = $this->db->fetchAll('SELECT * FROM badges');
        $owned = $this->db->fetchAll(
            'SELECT badge_id FROM user_badges WHERE user_id = ?',
            [$userId]
        );
        $ownedIds = array_column($owned ?? [], 'badge_id');

        foreach ($badges as $badge) {
            if (in_array((int) $badge['id'], $ownedIds, true)) {
                continue;
            }
            $met = false;
            switch ($badge['condition_type']) {
                case 'uploads':
                    $met = $stats['uploads'] >= (int) $badge['condition_value'];
                    break;
                case 'reads':
                    $met = $stats['reads'] >= (int) $badge['condition_value'];
                    break;
                case 'finishes':
                    $met = $stats['finishes'] >= (int) $badge['condition_value'];
                    break;
            }
            if ($met) {
                $this->db->insert('user_badges', [
                    'user_id' => $userId,
                    'badge_id' => (int) $badge['id'],
                    'earned_at' => date('Y-m-d H:i:s'),
                ]);
                $earned[] = $badge;
            }
        }
        return $earned;
    }

    public function userBadges(int $userId): array
    {
        return $this->db->fetchAll(
            'SELECT b.*, ub.earned_at
             FROM user_badges ub
             JOIN badges b ON b.id = ub.badge_id
             WHERE ub.user_id = ?
             ORDER BY ub.earned_at DESC',
            [$userId]
        );
    }

    public function allBadges(): array
    {
        return $this->db->fetchAll('SELECT * FROM badges ORDER BY id');
    }

    public function stats(int $userId): array
    {
        $uploads = (int) $this->db->fetch(
            'SELECT COUNT(*) AS c FROM books WHERE uploader_id = ?',
            [$userId]
        )['c'];

        $finishes = (int) $this->db->fetch(
            'SELECT COUNT(*) AS c FROM reading_progress WHERE user_id = ? AND percent >= 100',
            [$userId]
        )['c'];

        $reads = (int) $this->db->fetch(
            'SELECT COUNT(DISTINCT book_id) AS c FROM reading_progress WHERE user_id = ?',
            [$userId]
        )['c'];

        return [
            'uploads' => $uploads,
            'reads' => $reads,
            'finishes' => $finishes,
        ];
    }

    public function leaderboard(int $limit = 20): array
    {
        return $this->db->fetchAll(
            'SELECT u.id, u.username, u.avatar,
                    COUNT(rp.book_id) AS books_read,
                    SUM(CASE WHEN rp.percent >= 100 THEN 1 ELSE 0 END) AS finishes,
                    (SELECT COUNT(*) FROM user_badges ub WHERE ub.user_id = u.id) AS badge_count
             FROM users u
             LEFT JOIN reading_progress rp ON rp.user_id = u.id
             WHERE u.role = \'reader\'
             GROUP BY u.id
             ORDER BY finishes DESC, books_read DESC
             LIMIT ?',
            [$limit]
        );
    }

    public function recordRead(int $userId, int $bookId): void
    {
        $exists = $this->db->fetch(
            'SELECT id FROM reading_progress WHERE user_id = ? AND book_id = ?',
            [$userId, $bookId]
        );
        if (!$exists) {
            $this->db->insert('reading_progress', [
                'user_id' => $userId,
                'book_id' => $bookId,
                'format' => 'pdf',
                'chapter_index' => 0,
                'position' => 0,
                'percent' => 0,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    public function updateProgress(int $userId, int $bookId, int $chapterIndex, int $position, float $percent): void
    {
        $exists = $this->db->fetch(
            'SELECT id FROM reading_progress WHERE user_id = ? AND book_id = ?',
            [$userId, $bookId]
        );
        $data = [
            'chapter_index' => $chapterIndex,
            'position' => $position,
            'percent' => $percent,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($exists) {
            $this->db->update('reading_progress', $data, 'user_id = ? AND book_id = ?', [$userId, $bookId]);
        } else {
            $this->db->insert('reading_progress', array_merge([
                'user_id' => $userId,
                'book_id' => $bookId,
                'format' => 'pdf',
            ], $data));
        }
    }

    public function progress(int $userId, int $bookId): ?array
    {
        return $this->db->fetch(
            'SELECT * FROM reading_progress WHERE user_id = ? AND book_id = ?',
            [$userId, $bookId]
        );
    }
}
