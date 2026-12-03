<?php
// src/Database.php - SQLite PDO wrapper for Nook

declare(strict_types=1);

namespace Nook;

use PDO;
use PDOException;

class Database
{
    private ?PDO $pdo = null;

    public function connect(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        $dbPath = Config::get('DB_PATH', 'data/nook.sqlite3');
        // Resolve relative paths from the project root (parent of public/).
        if (!str_contains($dbPath, ':') && !str_starts_with($dbPath, '/') && !str_starts_with($dbPath, '\\')) {
            $dbPath = __DIR__ . '/../../' . $dbPath;
        }
        $dir = dirname($dbPath);
        if ($dir !== '' && $dir !== '.' && !is_dir($dir)) {
            if (!mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new \RuntimeException("Cannot create data directory: $dir");
            }
        }

        $dsn = 'sqlite:' . $dbPath;
        try {
            $pdo = new PDO($dsn, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            error_log('Nook DB connection failed: ' . $e->getMessage());
            throw new \RuntimeException('Unable to open database.', 0, $e);
        }

        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA synchronous = NORMAL');

        $this->pdo = $pdo;
        return $pdo;
    }

    public function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->connect()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function fetch(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    public function insert(string $table, array $data): int
    {
        $columns = implode(', ', array_map(fn($c) => $c, array_keys($data)));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $sql = "INSERT INTO $table ($columns) VALUES ($placeholders)";
        $this->query($sql, array_values($data));
        return (int) $this->connect()->lastInsertId();
    }

    public function update(string $table, array $data, string $where, array $whereParams): int
    {
        $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($data)));
        $sql = "UPDATE $table SET $set WHERE $where";
        $params = array_merge(array_values($data), $whereParams);
        $stmt = $this->query($sql, $params);
        return (int) $stmt->rowCount();
    }

    public function delete(string $table, string $where, array $params = []): int
    {
        $sql = "DELETE FROM $table WHERE $where";
        $stmt = $this->query($sql, $params);
        return (int) $stmt->rowCount();
    }

    public function lastInsertId(): int
    {
        return (int) $this->connect()->lastInsertId();
    }
}
