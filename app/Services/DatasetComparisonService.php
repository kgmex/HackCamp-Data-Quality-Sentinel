<?php
declare(strict_types=1);

namespace App\Services;

/** Compare immutable CSV snapshots without relying on their row order. */
final class DatasetComparisonService
{
    private const TYPES = ['added', 'removed', 'changed'];

    public function compare(
        array $older,
        array $newer,
        array $oldColumns,
        array $newColumns,
        iterable $oldRows,
        iterable $newRows,
        string $type = 'changed',
        int $page = 1,
        int $pageSize = 25
    ): array {
        $type = in_array($type, self::TYPES, true) ? $type : 'changed';
        $page = max(1, $page);
        $pageSize = max(1, min(100, $pageSize));
        $oldMap = $this->columnMap($oldColumns);
        $newMap = $this->columnMap($newColumns);
        $common = array_intersect_key($oldMap, $newMap);
        $shared = array_values(array_map(static fn (array $c): string => $c['name'], $common));
        $result = [
            'key' => null, 'shared' => $shared,
            'added_columns' => array_values(array_column(array_diff_key($newMap, $oldMap), 'name')),
            'removed_columns' => array_values(array_column(array_diff_key($oldMap, $newMap), 'name')),
            'counts' => ['added' => 0, 'removed' => 0, 'changed' => 0, 'unchanged' => 0],
            'ambiguous_groups' => 0, 'missing_keys' => 0,
            'type' => $type, 'page' => $page, 'page_size' => $pageSize, 'items' => [],
            'old_missing' => array_sum(array_column($oldColumns, 'null_count')),
            'new_missing' => array_sum(array_column($newColumns, 'null_count')),
            'profiles' => [],
        ];
        foreach ($common as $name => $column) {
            $result['profiles'][] = [
                'name' => $column['name'],
                'old_missing' => (int) $column['null_count'],
                'new_missing' => (int) $newMap[$name]['null_count'],
                'old_distinct' => (int) $column['distinct_count'],
                'new_distinct' => (int) $newMap[$name]['distinct_count'],
            ];
        }
        if (!$common) {
            return $result;
        }

        $key = $this->chooseKey($older, $newer, $common, $newMap);
        $result['key'] = $key === null ? null : $oldMap[$key]['name'];
        $oldPositions = array_map(static fn (array $c): int => (int) $c['position'], $common);
        $newPositions = [];
        foreach ($common as $name => $_) {
            $newPositions[$name] = (int) $newMap[$name]['position'];
        }
        $oldGroups = $this->group($oldRows, $oldPositions, $key, $result['missing_keys']);
        $newGroups = $this->group($newRows, $newPositions, $key, $result['missing_keys']);
        $oldNames = array_column($oldColumns, 'name', 'position');
        $newNames = array_column($newColumns, 'name', 'position');

        $record = static function (string $kind, ?array $before, ?array $after) use (&$result, $type, $page, $pageSize, $oldNames, $newNames, $shared): void {
            $index = $result['counts'][$kind]++;
            if ($kind !== $type || $index < ($page - 1) * $pageSize || $index >= $page * $pageSize) {
                return;
            }
            $decode = static function (?array $row, array $names): ?array {
                if ($row === null) {
                    return null;
                }
                $values = json_decode($row[1], true, 512, JSON_THROW_ON_ERROR);
                $cells = [];
                foreach ($names as $position => $name) {
                    $cells[$name] = $values[$position] ?? null;
                }
                return ['number' => $row[0], 'cells' => $cells];
            };
            $old = $decode($before, $oldNames);
            $new = $decode($after, $newNames);
            $changes = [];
            if ($kind === 'changed') {
                foreach ($shared as $name) {
                    if ($old['cells'][$name] !== $new['cells'][$name]) {
                        $changes[] = ['column' => $name, 'before' => $old['cells'][$name], 'after' => $new['cells'][$name]];
                    }
                }
            }
            $result['items'][] = ['before' => $old, 'after' => $new, 'changes' => $changes];
        };

        foreach ($oldGroups as $groupKey => $before) {
            $after = $newGroups[$groupKey] ?? [];
            unset($newGroups[$groupKey]);
            $afterCount = count($after);
            // A nonblank ID present exactly once on both sides can identify an edit.
            if (str_starts_with($groupKey, 'id:') && count($before) === 1 && count($after) === 1) {
                $result['counts']['unchanged'] += (int) ($before[0][2] === $after[0][2]);
                if ($before[0][2] !== $after[0][2]) {
                    $record('changed', $before[0], $after[0]);
                }
                continue;
            }
            // For duplicate IDs (or no key), cancel identical shared values one-for-one.
            // Never guess which remaining duplicate was edited.
            $matches = [];
            foreach ($after as $i => $row) {
                $matches[$row[2]][] = $i;
            }
            $unmatched = false;
            foreach ($before as $row) {
                if (!empty($matches[$row[2]])) {
                    $i = array_pop($matches[$row[2]]);
                    unset($after[$i]);
                    $result['counts']['unchanged']++;
                } else {
                    $record('removed', $row, null);
                    $unmatched = true;
                }
            }
            foreach ($after as $row) {
                $record('added', null, $row);
                $unmatched = true;
            }
            if ($unmatched && $afterCount > 0 && str_starts_with($groupKey, 'id:') && (count($before) > 1 || $afterCount > 1)) {
                $result['ambiguous_groups']++;
            }
        }
        foreach ($newGroups as $rows) {
            foreach ($rows as $row) {
                $record('added', null, $row);
            }
        }
        return $result;
    }

    private function columnMap(array $columns): array
    {
        $map = [];
        foreach ($columns as $column) {
            // Prefix avoids PHP converting numeric column names to integer keys.
            $map['c:' . $column['name']] = $column;
        }
        return $map;
    }

    private function normalise(string $name): string
    {
        $name = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name);
        return trim(strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '_', $name)), '_');
    }

    private function chooseKey(array $older, array $newer, array $common, array $newMap): ?string
    {
        $candidates = [];
        foreach ($common as $name => $old) {
            $normal = $this->normalise($old['name']);
            if ($normal !== 'id' && !str_ends_with($normal, '_id')) {
                continue;
            }
            $new = $newMap[$name];
            $coverage = min(
                (int) $old['distinct_count'] / max(1, (int) $older['row_count']),
                (int) $new['distinct_count'] / max(1, (int) $newer['row_count'])
            );
            if ($coverage < 0.90) {
                continue;
            }
            $entity = substr($normal, 0, -3);
            $preferred = $normal === 'id';
            if ($entity !== '') {
                $pattern = '/(?:^|_)' . preg_quote($entity, '/') . 's?(?:_|$)/';
                $preferred = $preferred || (
                    preg_match($pattern, $this->normalise(pathinfo($older['original_filename'], PATHINFO_FILENAME))) &&
                    preg_match($pattern, $this->normalise(pathinfo($newer['original_filename'], PATHINFO_FILENAME)))
                );
            }
            $candidates[] = ['name' => $name, 'coverage' => $coverage, 'preferred' => $preferred];
        }
        usort($candidates, static fn (array $a, array $b): int => ($b['preferred'] <=> $a['preferred']) ?: ($b['coverage'] <=> $a['coverage']));
        if (!$candidates) {
            return null;
        }
        if (isset($candidates[1]) && $candidates[0]['preferred'] === $candidates[1]['preferred'] && abs($candidates[0]['coverage'] - $candidates[1]['coverage']) < 0.05) {
            return null; // Multiple plausible IDs: do not silently pick one.
        }
        return $candidates[0]['name'];
    }

    private function group(iterable $rows, array $positions, ?string $key, int &$missingKeys): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $values = $row['values'];
            $shared = [];
            foreach ($positions as $position) {
                $shared[] = $values[$position] ?? null;
            }
            $signature = hash('sha256', json_encode($shared, JSON_THROW_ON_ERROR));
            $id = $key === null ? '' : (string) ($values[$positions[$key]] ?? '');
            if ($key !== null && trim($id) === '') {
                $missingKeys++;
            }
            $group = trim($id) === '' ? 'row:' . $signature : 'id:' . $id;
            $groups[$group][] = [(int) $row['number'], json_encode($values, JSON_THROW_ON_ERROR), $signature];
        }
        return $groups;
    }
}
