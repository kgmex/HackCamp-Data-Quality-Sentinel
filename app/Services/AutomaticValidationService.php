<?php
declare(strict_types=1);

namespace App\Services;

/** Infer conservative checks from column names and the observed data. */
final class AutomaticValidationService
{
    public const VERSION = 1;

    private static function normalise(string $name): string
    {
        $name = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name);
        return trim(strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '_', $name)), '_');
    }

    private static function entity(array $dataset): string
    {
        return rtrim(self::normalise(pathinfo($dataset['original_filename'], PATHINFO_FILENAME)), 's');
    }

    private static function primary(string $name, array $dataset): bool
    {
        return $name === 'id' || $name === self::entity($dataset) . '_id';
    }

    private static function dominant(array $counts, int $total, float $threshold = 0.95): string|int|null
    {
        if ($total < 5 || !$counts) {
            return null;
        }
        arsort($counts);
        return reset($counts) / $total >= $threshold ? key($counts) : null;
    }

    /** Reference candidates contain only datasets owned by the current user. */
    public function plan(array $dataset, array $columns, callable $rows, array $references): array
    {
        $rules = [];
        $stats = [];
        foreach ($columns as $column) {
            $stats[(int) $column['position']] = [
                'n' => 0, 'types' => [], 'lengths' => [], 'dates' => [],
                'phones' => [], 'formats' => [], 'categories' => [], 'categoryOverflow' => false,
            ];
        }
        foreach ($rows() as $row) {
            foreach ($stats as $position => &$stat) {
                $value = (string) ($row['values'][$position] ?? '');
                if (trim($value) === '') {
                    continue;
                }
                $stat['n']++;
                $type = preg_match('/^[+-]?\d+$/D', $value) ? 'integer'
                    : (is_numeric($value) && is_finite((float) $value) ? 'decimal' : 'text');
                $stat['types'][$type] = ($stat['types'][$type] ?? 0) + 1;
                $length = preg_match_all('/./us', $value);
                if ($length !== false) {
                    $stat['lengths'][$length] = ($stat['lengths'][$length] ?? 0) + 1;
                }
                if (preg_match('/^[\p{L}\p{N}]+$/uD', $value)) {
                    $stat['formats']['alphanumeric'] = ($stat['formats']['alphanumeric'] ?? 0) + 1;
                }
                foreach (['Y-m-d' => '/^\d{4}-\d{2}-\d{2}$/D', 'd/m/Y' => '/^\d{2}\/\d{2}\/\d{4}$/D'] as $format => $pattern) {
                    if (preg_match($pattern, $value)) {
                        $stat['dates'][$format] = ($stat['dates'][$format] ?? 0) + 1;
                    }
                }
                foreach (['uk_phone' => '/^0\d{10}$/D', 'international_phone' => '/^\+[1-9]\d{7,14}$/D'] as $format => $pattern) {
                    if (preg_match($pattern, $value)) {
                        $stat['phones'][$format] = ($stat['phones'][$format] ?? 0) + 1;
                    }
                }
                if (!$stat['categoryOverflow']) {
                    $key = 'v:' . $value;
                    $stat['categories'][$key] = ($stat['categories'][$key] ?? 0) + 1;
                    if (count($stat['categories']) > 100) {
                        $stat['categoryOverflow'] = true;
                        $stat['categories'] = [];
                    }
                }
            }
            unset($stat);
        }
        $add = static function (string $type, ?array $column, array $config = []) use (&$rules): void {
            $rules[] = ['id' => count($rules) + 1, 'type' => $type,
                'column_position' => $column === null ? null : (int) $column['position'],
                'column_name' => $column['name'] ?? 'Entire row', 'config' => $config];
        };
        $notes = [];
        $add('duplicate_row', null);
        foreach ($columns as $column) {
            $position = (int) $column['position'];
            $name = self::normalise($column['name']);
            $stat = $stats[$position];
            $n = $stat['n'];
            $add('presence', $column);
            $isId = $name === 'id' || str_ends_with($name, '_id');
            $phone = (bool) preg_match('/(^|_)(phone|mobile|telephone)(_|$)/', $name);
            $email = (bool) preg_match('/(^|_)email(_|$)/', $name);
            $date = (bool) preg_match('/(^|_)date(_|$)/', $name);
            $matches = [];
            if ($isId && !self::primary($name, $dataset)) {
                foreach ($references as $reference) {
                    foreach ($reference['columns'] as $target) {
                        $targetName = self::normalise($target['name']);
                        if ($targetName === $name && self::primary($targetName, $reference['dataset'])
                            && (int) $target['non_empty_count'] > 0
                            && $target['distinct_count'] / $target['non_empty_count'] >= 0.9) {
                            $matches[] = [$reference['dataset'], $target];
                        }
                    }
                }
                if (count($matches) === 1) {
                    [$ref, $target] = $matches[0];
                    $add('foreign_key', $column, ['reference_dataset' => (int) $ref['id'],
                        'reference_column' => (int) $target['position'], 'reference_name' => $ref['name'],
                        'reference_column_name' => $target['name']]);
                } elseif (count($matches) > 1) {
                    $notes[] = $column['name'] . ': several possible reference datasets; relationship not checked.';
                } elseif ($n > 0 && $column['distinct_count'] / $n < 0.9) {
                    $notes[] = $column['name'] . ': no matching reference dataset found.';
                }
            }
            if ($isId && (self::primary($name, $dataset) || (!$matches && $n > 0 && $column['distinct_count'] / $n >= 0.9))) {
                $add('unique', $column);
            }
            if ($email) {
                $add('format', $column, ['format' => 'email']);
            } elseif ($phone) {
                $format = self::dominant($stat['phones'], $n);
                if ($format !== null) {
                    $add('format', $column, ['format' => $format]);
                }
            } elseif ($isId && self::dominant($stat['formats'], $n) === 'alphanumeric') {
                $add('format', $column, ['format' => 'alphanumeric']);
            } elseif (preg_match('/(^|_)(url|website)(_|$)/', $name)) {
                $add('format', $column, ['format' => 'url']);
            }
            if ($phone || $isId) {
                $length = self::dominant($stat['lengths'], $n);
                if ($length !== null) {
                    $add('length', $column, ['min' => (int) $length, 'max' => (int) $length]);
                }
            }
            if ($date) {
                // ISO by default; slash dates are interpreted as day/month only if that is clearly prevalent.
                $format = self::dominant($stat['dates'], $n, 0.8);
                if ($format === 'Y-m-d' || $format === null) {
                    $add('date', $column, ['date_format' => 'Y-m-d']);
                } else {
                    $notes[] = $column['name'] . ': slash date order is ambiguous; date format not inferred.';
                }
            } elseif (self::dominant($stat['dates'], $n) === 'Y-m-d') {
                $add('date', $column, ['date_format' => 'Y-m-d']);
            }
            if (!$isId && !$phone && !$email && !$date) {
                $integer = in_array($name, ['age', 'quantity', 'count'], true);
                $money = (bool) preg_match('/(^|_)(price|cost|amount)(_|$)/', $name);
                $numericCount = ($stat['types']['integer'] ?? 0) + ($stat['types']['decimal'] ?? 0);
                if ($integer || $money || ($n >= 5 && $numericCount / $n >= 0.95)) {
                    $add('data_type', $column, ['data_type' => $integer || self::dominant($stat['types'], $n) === 'integer' ? 'integer' : 'decimal']);
                }
                if ($name === 'age') {
                    $add('range', $column, ['min' => 0, 'max' => 120]);
                } elseif ($money || in_array($name, ['quantity', 'count'], true)) {
                    $add('range', $column, ['min' => 0, 'max' => null]);
                }
            }
            if (preg_match('/(^|_)(status|country|category|state)(_|$)/', $name) && $n >= 30 && !$stat['categoryOverflow']) {
                $common = array_filter($stat['categories'], static fn (int $count): bool => $count >= max(3, ceil($n * 0.02)));
                if (count($common) >= 2 && count($common) <= 20 && array_sum($common) / $n >= 0.95) {
                    $values = array_map(static fn (string $key): string => substr($key, 2), array_keys($common));
                    sort($values, SORT_STRING);
                    $add('allowed', $column, ['values' => $values]);
                }
            }
        }
        return ['rules' => $rules, 'notes' => $notes];
    }
}
