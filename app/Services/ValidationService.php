<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use InvalidArgumentException;

final class ValidationService
{
    public const TYPES = [
        'presence' => 'Presence (not null)',
        'unique' => 'Uniqueness',
        'range' => 'Numeric range',
        'format' => 'Format',
        'foreign_key' => 'Foreign key',
        'data_type' => 'Data type',
        'length' => 'Length',
        'allowed' => 'Allowed values',
        'date' => 'Date validity',
        'duplicate_row' => 'Duplicate row',
    ];

    public const FORMATS = [
        'email' => 'Email address',
        'uk_phone' => 'UK phone (11 digits starting with 0)',
        'international_phone' => 'International phone (+ and 8–15 digits)',
        'url' => 'HTTP or HTTPS URL',
        'alphanumeric' => 'Letters and digits only',
    ];

    public const DATA_TYPES = [
        'integer' => 'Integer', 'decimal' => 'Number (integer or decimal)',
        'text' => 'Text (not numeric or boolean)', 'boolean' => 'Boolean',
    ];

    public const DATE_FORMATS = [
        'Y-m-d' => 'YYYY-MM-DD', 'd/m/Y' => 'DD/MM/YYYY', 'm/d/Y' => 'MM/DD/YYYY',
    ];

    /** Validate and normalise settings from the rule form. */
    public static function config(string $type, array $input): array
    {
        $get = static fn (string $key): string => is_string($input[$key] ?? null)
            ? trim($input[$key]) : '';

        switch ($type) {
            case 'presence':
            case 'unique':
            case 'duplicate_row':
                return [];
            case 'range':
            case 'length':
                $min = $get('min');
                $max = $get('max');
                $valid = $type === 'length'
                    ? static fn (string $v): bool => preg_match('/^\d{1,9}$/D', $v) === 1
                    : static fn (string $v): bool => is_numeric($v) && is_finite((float) $v);
                if (!$valid($min) || !$valid($max) || (float) $min > (float) $max) {
                    throw new InvalidArgumentException($type === 'length'
                        ? 'Enter non-negative whole-number lengths in ascending order.'
                        : 'Enter finite minimum and maximum numbers in ascending order.');
                }
                return ['min' => $type === 'length' ? (int) $min : (float) $min,
                    'max' => $type === 'length' ? (int) $max : (float) $max];
            case 'format':
                $format = $get('format');
                if (!isset(self::FORMATS[$format])) {
                    throw new InvalidArgumentException('Select a supported format.');
                }
                return ['format' => $format];
            case 'data_type':
                $dataType = $get('data_type');
                if (!isset(self::DATA_TYPES[$dataType])) {
                    throw new InvalidArgumentException('Select a supported data type.');
                }
                return ['data_type' => $dataType];
            case 'date':
                $format = $get('date_format');
                if (!isset(self::DATE_FORMATS[$format])) {
                    throw new InvalidArgumentException('Select a supported date format.');
                }
                return ['date_format' => $format];
            case 'allowed':
                $raw = $get('allowed_values');
                if (strlen($raw) > 20000) {
                    throw new InvalidArgumentException('The allowed values list is too long.');
                }
                $values = array_values(array_unique(array_filter(
                    array_map('trim', preg_split('/\r\n|\r|\n/', $raw)),
                    static fn (string $value): bool => $value !== ''
                )));
                if (!$values || count($values) > 500) {
                    throw new InvalidArgumentException('Enter 1–500 allowed values, one per line.');
                }
                return ['values' => $values];
            case 'foreign_key':
                $dataset = $get('reference_dataset');
                $column = $get('reference_column');
                if (!ctype_digit($dataset) || (int) $dataset < 1 || !ctype_digit($column)) {
                    throw new InvalidArgumentException('Select a reference dataset and column.');
                }
                return ['reference_dataset' => (int) $dataset, 'reference_column' => (int) $column];
            default:
                throw new InvalidArgumentException('Select a valid rule type.');
        }
    }

    public static function description(string $type, array $config): string
    {
        return match ($type) {
            'presence' => 'Must contain a value',
            'unique' => 'Non-empty values must be unique',
            'range' => $config['max'] === null ? 'At least ' . $config['min'] : 'Between ' . $config['min'] . ' and ' . $config['max'] . ' inclusive',
            'format' => self::FORMATS[$config['format']],
            'foreign_key' => 'Exists in ' . ($config['reference_name'] ?? 'reference dataset') .
                ' / ' . ($config['reference_column_name'] ?? 'reference column'),
            'data_type' => self::DATA_TYPES[$config['data_type']],
            'length' => $config['min'] . '–' . $config['max'] . ' characters',
            'allowed' => implode(', ', $config['values']),
            'date' => self::DATE_FORMATS[$config['date_format']],
            'duplicate_row' => 'Entire record must be unique',
            default => throw new InvalidArgumentException('Unknown rule type.'),
        };
    }

    private static function key(string $value): string
    {
        // Prefix prevents PHP from converting numeric strings into array integer keys.
        return 'v:' . $value;
    }

    private static function rowKey(array $values): string
    {
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    /**
     * $rows supplies a fresh iterable on each call: ['number' => int, 'values' => array].
     * $referenceRows supplies rows from a verified, user-owned reference dataset.
     * $reject receives one row and all its failure reasons. No uploaded data is modified.
     */
    public function evaluate(callable $rows, array $rules, callable $referenceRows, callable $reject): array
    {
        if (!$rules) {
            throw new InvalidArgumentException('Add at least one rule before running validation.');
        }
        $unique = [];
        $duplicateRows = false;
        $rowCounts = [];
        $references = [];
        $allowed = [];
        $results = [];
        foreach ($rules as $i => $rule) {
            $type = $rule['type'];
            $config = $rule['config'];
            if ($type === 'unique') {
                $unique[$rule['column_position']] = [];
            } elseif ($type === 'duplicate_row') {
                $duplicateRows = true;
            } elseif ($type === 'foreign_key') {
                $key = $config['reference_dataset'] . ':' . $config['reference_column'];
                if (!isset($references[$key])) {
                    $references[$key] = [];
                    foreach ($referenceRows($config['reference_dataset']) as $row) {
                        $value = (string) ($row['values'][$config['reference_column']] ?? '');
                        if (trim($value) !== '') {
                            $references[$key][self::key($value)] = true;
                        }
                    }
                }
            } elseif ($type === 'allowed') {
                $allowed[$i] = array_fill_keys(array_map(self::key(...), $config['values']), true);
            }
            $results[$i] = [
                'rule_id' => (int) $rule['id'], 'type' => $type,
                'column' => $rule['column_name'],
                'description' => self::description($type, $config),
                'passed' => 0, 'failed' => 0, 'skipped' => 0,
            ];
        }

        // Count values first so every copy of a duplicate can be flagged.
        if ($unique || $duplicateRows) {
            foreach ($rows() as $row) {
                foreach ($unique as $position => &$counts) {
                    $value = (string) ($row['values'][$position] ?? '');
                    if (trim($value) !== '') {
                        $key = self::key($value);
                        $counts[$key] = ($counts[$key] ?? 0) + 1;
                    }
                }
                unset($counts);
                if ($duplicateRows) {
                    $key = self::rowKey($row['values']);
                    $rowCounts[$key] = ($rowCounts[$key] ?? 0) + 1;
                }
            }
        }

        $total = 0;
        $failedRows = 0;
        foreach ($rows() as $row) {
            $total++;
            $reasons = [];
            foreach ($rules as $i => $rule) {
                $type = $rule['type'];
                $config = $rule['config'];
                $position = $rule['column_position'];
                $value = $position === null ? '' : (string) ($row['values'][$position] ?? '');
                if ($type !== 'presence' && $type !== 'duplicate_row' && trim($value) === '') {
                    $results[$i]['skipped']++;
                    continue;
                }
                $reason = match ($type) {
                    'presence' => trim($value) === '' ? 'Required value is missing.' : null,
                    'unique' => ($unique[$position][self::key($value)] ?? 0) > 1 ? 'Value is duplicated.' : null,
                    'duplicate_row' => $rowCounts[self::rowKey($row['values'])] > 1 ? 'Entire row is duplicated.' : null,
                    'foreign_key' => isset($references[$config['reference_dataset'] . ':' . $config['reference_column']][self::key($value)])
                        ? null : 'Value does not exist in the reference column.',
                    'allowed' => isset($allowed[$i][self::key($value)]) ? null : 'Value is not in the allowed list.',
                    default => self::checkValue($type, $value, $config),
                };
                if ($reason === null) {
                    $results[$i]['passed']++;
                } else {
                    $results[$i]['failed']++;
                    $reasons[] = ['rule_id' => (int) $rule['id'], 'rule' => self::TYPES[$type],
                        'column' => $rule['column_name'], 'reason' => $reason];
                }
            }
            if ($reasons) {
                $failedRows++;
                $reject($row, $reasons);
            }
        }
        return ['total' => $total, 'passed' => $total - $failedRows, 'failed' => $failedRows,
            'score' => $total ? round(100 * ($total - $failedRows) / $total, 2) : null,
            'rules' => $results];
    }

    private static function checkValue(string $type, string $value, array $config): ?string
    {
        switch ($type) {
            case 'range':
                if (!is_numeric($value) || !is_finite((float) $value)) {
                    return 'Value is not a finite number.';
                }
                return (float) $value >= $config['min'] && ($config['max'] === null || (float) $value <= $config['max'])
                    ? null : 'Value is outside the specified range.';
            case 'length':
                $length = preg_match_all('/./us', $value);
                return $length !== false && $length >= $config['min'] && $length <= $config['max']
                    ? null : 'Value is outside the specified character length.';
            case 'format':
                $valid = match ($config['format']) {
                    'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
                    'uk_phone' => preg_match('/^0[0-9]{10}$/D', $value) === 1,
                    'international_phone' => preg_match('/^\+[1-9][0-9]{7,14}$/D', $value) === 1,
                    'url' => filter_var($value, FILTER_VALIDATE_URL) !== false &&
                        in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true),
                    'alphanumeric' => preg_match('/^[\p{L}\p{N}]+$/uD', $value) === 1,
                    default => false,
                };
                return $valid ? null : 'Value does not match the expected format.';
            case 'data_type':
                $boolean = in_array(strtolower($value), ['true', 'false', '1', '0'], true);
                $valid = match ($config['data_type']) {
                    'integer' => preg_match('/^[+-]?[0-9]+$/D', $value) === 1,
                    'decimal' => is_numeric($value) && is_finite((float) $value),
                    'boolean' => $boolean,
                    'text' => !is_numeric($value) && !$boolean,
                    default => false,
                };
                return $valid ? null : 'Value is not of the expected data type.';
            case 'date':
                $format = $config['date_format'];
                try {
                    $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
                    $valid = $date !== false && $date->format($format) === $value && (int) $date->format('Y') > 0;
                } catch (\ValueError) {
                    $valid = false;
                }
                return $valid ? null : 'Value is not a valid date in the selected format.';
            default:
                throw new InvalidArgumentException('Unknown rule type.');
        }
    }
}
