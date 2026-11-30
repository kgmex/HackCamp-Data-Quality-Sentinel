<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $folder = base_path('storage');
        if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
            throw new RuntimeException('Could not create the SQLite storage folder.');
        }

        $pdo = new PDO('sqlite:' . base_path('storage/app.sqlite'));
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');

        // The schema is idempotent, so a fresh clone sets itself up on first use.
        $schema = file_get_contents(base_path('database/schema.sql'));
        if ($schema === false) {
            throw new RuntimeException('Database schema is missing.');
        }
        $pdo->exec($schema);

        return self::$connection = $pdo;
    }
}
