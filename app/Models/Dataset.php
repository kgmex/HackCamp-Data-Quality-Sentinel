<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class Dataset
{
    public static function forUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, name, original_filename, row_count, created_at
             FROM datasets
             WHERE user_id = ?
             ORDER BY id DESC'
        );

        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    public static function findForUser(
        int $datasetId,
        int $userId
    ): ?array {
        $stmt = Database::connection()->prepare(
            'SELECT *
             FROM datasets
             WHERE id = ? AND user_id = ?'
        );

        $stmt->execute([$datasetId, $userId]);

        return $stmt->fetch() ?: null;
    }

    public static function columns(int $datasetId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.position, c.name,
                    p.non_empty_count, p.null_count,
                    p.distinct_count, p.min_value,
                    p.max_value, p.inferred_type
             FROM dataset_columns c
             JOIN column_profiles p
               ON p.dataset_id = c.dataset_id
              AND p.position = c.position
             WHERE c.dataset_id = ?
             ORDER BY c.position'
        );

        $stmt->execute([$datasetId]);

        return $stmt->fetchAll();
    }

    public static function preview(
        int $datasetId,
        int $limit = 10
    ): array {
        $stmt = Database::connection()->prepare(
            'SELECT row_number, row_json
             FROM dataset_rows
             WHERE dataset_id = ?
             ORDER BY row_number
             LIMIT ?'
        );

        $stmt->bindValue(1, $datasetId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = [];

        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                'number' => $row['row_number'],
                'values' => json_decode($row['row_json'], true)
            ];
        }

        return $rows;
    }
}