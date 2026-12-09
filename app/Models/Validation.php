<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\ValidationService;
use Generator;
use PDO;
use Throwable;

final class Validation
{
    public static function rules(int $datasetId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT r.*, c.name AS column_name FROM validation_rules r
             LEFT JOIN dataset_columns c ON c.dataset_id = r.dataset_id AND c.position = r.column_position
             WHERE r.dataset_id = ? ORDER BY r.id'
        );
        $stmt->execute([$datasetId]);
        $rules = $stmt->fetchAll();
        foreach ($rules as &$rule) {
            $rule['type'] = $rule['rule_type'];
            $rule['config'] = json_decode($rule['config_json'], true, 512, JSON_THROW_ON_ERROR);
            $rule['column_name'] = $rule['column_name'] ?? 'Entire row';
        }
        unset($rule);
        return $rules;
    }

    public static function addRule(int $datasetId, ?int $position, string $type, array $config): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO validation_rules (dataset_id, column_position, rule_type, config_json) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$datasetId, $position, $type, json_encode($config, JSON_THROW_ON_ERROR)]);
    }

    public static function removeRule(int $datasetId, int $ruleId): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM validation_rules WHERE dataset_id = ? AND id = ?');
        $stmt->execute([$datasetId, $ruleId]);
    }

    public static function rows(int $datasetId): Generator
    {
        $stmt = Database::connection()->prepare(
            'SELECT row_number, row_json FROM dataset_rows WHERE dataset_id = ? ORDER BY row_number'
        );
        $stmt->execute([$datasetId]);
        while ($row = $stmt->fetch()) {
            yield ['number' => (int) $row['row_number'],
                'values' => json_decode($row['row_json'], true, 512, JSON_THROW_ON_ERROR)];
        }
    }

    public static function run(int $datasetId, array $rules, ?string $fingerprint = null, array $notes = []): int
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('INSERT INTO validation_runs (dataset_id) VALUES (?)');
            $stmt->execute([$datasetId]);
            $runId = (int) $pdo->lastInsertId();
            $insert = $pdo->prepare(
                'INSERT INTO rejected_rows (run_id, row_number, row_json, reasons_json) VALUES (?, ?, ?, ?)'
            );
            $result = (new ValidationService())->evaluate(
                static fn () => self::rows($datasetId),
                $rules,
                static fn (int $referenceId) => self::rows($referenceId),
                static function (array $row, array $reasons) use ($insert, $runId): void {
                    $insert->execute([$runId, $row['number'],
                        json_encode($row['values'], JSON_THROW_ON_ERROR),
                        json_encode($reasons, JSON_THROW_ON_ERROR)]);
                }
            );
            $stmt = $pdo->prepare(
                'UPDATE validation_runs SET total_rows = ?, passed_rows = ?, failed_rows = ?, quality_score = ?, rule_results_json = ? WHERE id = ?'
            );
            $stmt->execute([$result['total'], $result['passed'], $result['failed'], $result['score'],
                json_encode($result['rules'], JSON_THROW_ON_ERROR), $runId]);
            if ($fingerprint !== null) {
                $stmt = $pdo->prepare('INSERT INTO automatic_scan_runs (run_id, dataset_id, fingerprint, notes_json) VALUES (?, ?, ?, ?)');
                $stmt->execute([$runId, $datasetId, $fingerprint, json_encode($notes, JSON_THROW_ON_ERROR)]);
            }
            $pdo->commit();
            return $runId;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function automaticRun(int $datasetId, string $fingerprint, ?int $runId = null): ?array
    {
        $sql = 'SELECT a.run_id, a.notes_json FROM automatic_scan_runs a
                WHERE a.dataset_id = ? AND ' . ($runId === null ? 'a.fingerprint = ?' : 'a.run_id = ?') .
                ' ORDER BY a.run_id DESC LIMIT 1';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute([$datasetId, $runId ?? $fingerprint]);
        $record = $stmt->fetch();
        if (!$record) {
            return null;
        }
        $run = self::findRun($datasetId, (int) $record['run_id']);
        if ($run !== null) {
            $run['notes'] = json_decode($record['notes_json'], true, 512, JSON_THROW_ON_ERROR);
        }
        return $run;
    }

    public static function automaticHistory(int $datasetId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT r.id, r.created_at, r.quality_score, r.failed_rows FROM validation_runs r
             JOIN automatic_scan_runs a ON a.run_id = r.id WHERE a.dataset_id = ? ORDER BY r.id DESC LIMIT 20'
        );
        $stmt->execute([$datasetId]);
        return $stmt->fetchAll();
    }

    public static function runs(int $datasetId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, total_rows, passed_rows, failed_rows, quality_score, created_at
             FROM validation_runs WHERE dataset_id = ?
             AND NOT EXISTS (SELECT 1 FROM automatic_scan_runs a WHERE a.run_id = validation_runs.id)
             ORDER BY id DESC LIMIT 20'
        );
        $stmt->execute([$datasetId]);
        return $stmt->fetchAll();
    }

    public static function findRun(int $datasetId, int $runId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM validation_runs WHERE dataset_id = ? AND id = ?');
        $stmt->execute([$datasetId, $runId]);
        $run = $stmt->fetch();
        if (!$run) {
            return null;
        }
        $run['rules'] = json_decode($run['rule_results_json'], true, 512, JSON_THROW_ON_ERROR);
        return $run;
    }

    public static function rejected(int $runId, int $page, int $pageSize): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT row_number, row_json, reasons_json FROM rejected_rows WHERE run_id = ? ORDER BY row_number LIMIT ? OFFSET ?'
        );
        $stmt->bindValue(1, $runId, PDO::PARAM_INT);
        $stmt->bindValue(2, $pageSize, PDO::PARAM_INT);
        $stmt->bindValue(3, ($page - 1) * $pageSize, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['values'] = json_decode($row['row_json'], true, 512, JSON_THROW_ON_ERROR);
            $row['reasons'] = json_decode($row['reasons_json'], true, 512, JSON_THROW_ON_ERROR);
        }
        unset($row);
        return $rows;
    }
}
