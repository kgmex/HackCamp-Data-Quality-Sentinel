<?php
declare(strict_types=1);

namespace App\Services;

final class CsvUploadGuard
{
    public const MAX_BYTES = 10 * 1024 * 1024;
    public const MAX_ROWS = 50000;

    public static function validate(array $file): string
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error !== UPLOAD_ERR_OK) {
            throw new CsvUploadException(in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'CSV files must be 10 MB or smaller.' : 'Please select a CSV file to upload.');
        }
        $name = $file['name'] ?? null;
        $path = $file['tmp_name'] ?? null;
        if (!is_string($name) || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'csv') {
            throw new CsvUploadException('The selected file must be a CSV.');
        }
        if (!is_string($path) || !is_uploaded_file($path)) {
            throw new CsvUploadException('The upload could not be verified. Please try again.');
        }
        $size = filesize($path);
        if ($size === false || $size < 1 || $size > self::MAX_BYTES) {
            throw new CsvUploadException('CSV files must be between 1 byte and 10 MB.');
        }
        $content = file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if ($content === false || !self::isText($content)) {
            throw new CsvUploadException('The selected file must be a valid UTF-8 text CSV.');
        }
        return $path;
    }

    public static function isText(string $content): bool
    {
        // CSV has no reliable magic signature; check all bytes and let the importer validate structure.
        return $content !== '' && strlen($content) <= self::MAX_BYTES && preg_match('//u', $content) === 1
            && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $content) === 0;
    }

    public static function checkRowCount(int $count): void
    {
        if ($count > self::MAX_ROWS) throw new CsvUploadException('CSV files must contain 50,000 data rows or fewer.');
    }
}
