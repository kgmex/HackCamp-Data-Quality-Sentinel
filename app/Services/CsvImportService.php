<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use RuntimeException;
use Throwable;

final class CsvImportService
{
    public function import(
        array $file,
        string $name,
        int $userId
    ): int {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException(
                'Please select a CSV file to upload.'
            );
        }

        $filename = basename((string) ($file['name'] ?? ''));

        if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'csv') {
            throw new RuntimeException(
                'The selected file must be a CSV.'
            );
        }

        if (
            ($file['size'] ?? 0) <= 0 ||
            $file['size'] > 10 * 1024 * 1024
        ) {
            throw new RuntimeException(
                'CSV files must be between 1 byte and 10 MB.'
            );
        }

        $handle = fopen((string) $file['tmp_name'], 'rb');

        if ($handle === false) {
            throw new RuntimeException('Could not open CSV file.');
        }

        $pdo = null;

        try {
            // Read the CSV headers.
            $headers = fgetcsv($handle, 0, ',', '"', '');

            if ($headers === false || $headers === [null]) {
                throw new RuntimeException(
                    'The CSV must contain column headers.'
                );
            }

            // Remove UTF-8 BOM if present.
            $headers[0] = preg_replace(
                '/^\xEF\xBB\xBF/',
                '',
                (string) $headers[0]
            );

            $headers = array_map(
                static fn ($header): string => trim((string) $header),
                $headers
            );

            if (
                count($headers) > 100 ||
                in_array('', $headers, true)
            ) {
                throw new RuntimeException(
                    'The CSV must have 1–100 named columns.'
                );
            }

            if (
                count(array_unique(array_map('strtolower', $headers)))
                !== count($headers)
            ) {
                throw new RuntimeException(
                    'CSV column names must be unique.'
                );
            }

            // Use the filename when no dataset name was given.
            $datasetName = $name !== ''
                ? $name
                : pathinfo($filename, PATHINFO_FILENAME);

            if (strlen($datasetName) > 120) {
                throw new RuntimeException(
                    'Dataset names must be 120 characters or fewer.'
                );
            }

            $pdo = Database::connection();
            $pdo->beginTransaction();

            // Create the dataset.
            $stmt = $pdo->prepare(
                'INSERT INTO datasets
                 (user_id, name, original_filename)
                 VALUES (?, ?, ?)'
            );

            $stmt->execute([
                $userId,
                $datasetName,
                $filename
            ]);

            $datasetId = (int) $pdo->lastInsertId();

            // Save column names.
            $insertColumn = $pdo->prepare(
                'INSERT INTO dataset_columns
                 (dataset_id, position, name)
                 VALUES (?, ?, ?)'
            );

            $profiles = [];

            foreach ($headers as $position => $header) {
                $insertColumn->execute([
                    $datasetId,
                    $position,
                    $header
                ]);

                $profiles[$position] = [
                    'non_empty' => 0,
                    'nulls' => 0,
                    'distinct' => [],
                    'min' => null,
                    'max' => null,
                    'numeric_only' => true,
                    'numeric_min' => null,
                    'numeric_max' => null,
                    'numeric_min_text' => null,
                    'numeric_max_text' => null
                ];
            }

            // Prepare a statement to save rows.
            $insertRow = $pdo->prepare(
                'INSERT INTO dataset_rows
                 (dataset_id, row_number, row_json)
                 VALUES (?, ?, ?)'
            );

            $rowCount = 0;

            // Read each CSV row.
            while (
                ($values = fgetcsv($handle, 0, ',', '"', '')) !== false
            ) {
                // Skip blank lines.
                if ($values === [null]) {
                    continue;
                }

                if (count($values) !== count($headers)) {
                    throw new RuntimeException(
                        'Incorrect number of fields on row ' .
                        ($rowCount + 1)
                    );
                }

                $rowCount++;

                // Store the row as JSON.
                $insertRow->execute([
                    $datasetId,
                    $rowCount,
                    json_encode(
                        $values,
                        JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
                    )
                ]);

                // Update statistics for each column.
                foreach ($values as $position => $value) {
                    $text = (string) $value;

                    $profile = &$profiles[$position];

                    if (trim($text) === '') {
                        $profile['nulls']++;
                        unset($profile);
                        continue;
                    }

                    $profile['non_empty']++;

                    $profile['distinct'][hash('sha256', $text)] = true;

                    if (
                        $profile['min'] === null ||
                        strcmp($text, $profile['min']) < 0
                    ) {
                        $profile['min'] = $text;
                    }

                    if (
                        $profile['max'] === null ||
                        strcmp($text, $profile['max']) > 0
                    ) {
                        $profile['max'] = $text;
                    }

                    if (is_numeric($text) && is_finite((float) $text)) {
                        $number = (float) $text;

                        if (
                            $profile['numeric_min'] === null ||
                            $number < $profile['numeric_min']
                        ) {
                            $profile['numeric_min'] = $number;
                            $profile['numeric_min_text'] = $text;
                        }

                        if (
                            $profile['numeric_max'] === null ||
                            $number > $profile['numeric_max']
                        ) {
                            $profile['numeric_max'] = $number;
                            $profile['numeric_max_text'] = $text;
                        }

                    } else {
                        $profile['numeric_only'] = false;
                    }

                    unset($profile);
                }
            }

            if ($rowCount === 0) {
                throw new RuntimeException(
                    'The CSV must contain at least one data row.'
                );
            }

            // Save the calculated column statistics.
            $insertProfile = $pdo->prepare(
                'INSERT INTO column_profiles
                 (dataset_id, position, non_empty_count,
                  null_count, distinct_count, min_value,
                  max_value, inferred_type)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );

            foreach ($profiles as $position => $profile) {
                $isNumeric =
                    $profile['non_empty'] > 0 &&
                    $profile['numeric_only'];

                $insertProfile->execute([
                    $datasetId,
                    $position,
                    $profile['non_empty'],
                    $profile['nulls'],
                    count($profile['distinct']),
                    $isNumeric
                        ? $profile['numeric_min_text']
                        : $profile['min'],
                    $isNumeric
                        ? $profile['numeric_max_text']
                        : $profile['max'],
                    $profile['non_empty'] === 0
                        ? 'Empty'
                        : ($isNumeric ? 'Number' : 'Text')
                ]);
            }

            // Save the total row count.
            $update = $pdo->prepare(
                'UPDATE datasets
                 SET row_count = ?
                 WHERE id = ?'
            );

            $update->execute([$rowCount, $datasetId]);

            $pdo->commit();

            return $datasetId;

        } catch (Throwable $exception) {
            if ($pdo !== null && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if (
                $exception instanceof RuntimeException &&
                !$exception instanceof \PDOException
            ) {
                throw $exception;
            }

            throw new RuntimeException(
                'Could not import this CSV file.',
                0,
                $exception
            );

        } finally {
            fclose($handle);
        }
    }
}