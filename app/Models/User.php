<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class User
{
    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, username FROM users WHERE id = ?'
        );

        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public static function findByUsername(string $username): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM users WHERE username = ?'
        );

        $stmt->execute([$username]);

        return $stmt->fetch() ?: null;
    }

    public static function create(
        string $username,
        string $password
    ): int {
        $stmt = Database::connection()->prepare(
            'INSERT INTO users (username, password_hash) VALUES (?, ?)'
        );

        $stmt->execute([
            $username,
            password_hash($password, PASSWORD_DEFAULT)
        ]);

        return (int) Database::connection()->lastInsertId();
    }
}