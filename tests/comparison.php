<?php
declare(strict_types=1);

use App\Services\DatasetComparisonService;

require dirname(__DIR__) . '/app/Services/DatasetComparisonService.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function snapshot(array $headers, array $data, string $filename = 'customers.csv'): array
{
    $columns = [];
    foreach ($headers as $position => $name) {
        $values = array_column($data, $position);
        $present = array_filter($values, static fn ($value) => trim((string) $value) !== '');
        $columns[] = ['name' => $name, 'position' => $position, 'null_count' => count($values) - count($present),
            'distinct_count' => count(array_unique($present))];
    }
    $rows = [];
    foreach ($data as $i => $row) {
        $rows[] = ['number' => $i + 1, 'values' => $row];
    }
    return [['row_count' => count($data), 'original_filename' => $filename], $columns, $rows];
}

function compareSnapshots(array $old, array $new, string $type = 'changed', int $page = 1, int $pageSize = 25): array
{
    return (new DatasetComparisonService())->compare($old[0], $new[0], $old[1], $new[1], $old[2], $new[2], $type, $page, $pageSize);
}

$old = snapshot(['customer_id', 'name', 'age'], [['01', 'Ada', '21'], ['02', 'Ben', ''], ['03', 'Cam', '30']]);
$new = snapshot(['age', 'customer_id', 'name', 'city'], [['30', '03', 'Cam', 'Leeds'], ['22', '01', 'Ada', 'York'], ['35', '04', 'Drew', 'Bath']]);
$result = compareSnapshots($old, $new);
check($result['key'] === 'customer_id', 'ID matching');
check($result['counts'] === ['added' => 1, 'removed' => 1, 'changed' => 1, 'unchanged' => 1], 'Counts with column and row reordering');
check($result['added_columns'] === ['city'], 'Added column');
check($result['items'][0]['changes'] === [['column' => 'age', 'before' => '21', 'after' => '22']], 'Old and new values');
check($result['old_missing'] === 1 && $result['new_missing'] === 0, 'Missing cell difference');
check(compareSnapshots($old, $new, 'added')['items'][0]['after']['cells']['customer_id'] === '04', 'Added record');
check(compareSnapshots($old, $new, 'removed')['items'][0]['before']['cells']['customer_id'] === '02', 'Removed record');
check(compareSnapshots($new, $old)['removed_columns'] === ['city'], 'Removed column');
check(compareSnapshots($old, $old)['counts']['unchanged'] === 3, 'Identical versions');

$old = snapshot(['name'], [['A'], ['A'], ['B']]);
$new = snapshot(['name'], [['B'], ['A'], ['C']]);
$result = compareSnapshots($old, $new);
check($result['key'] === null && $result['counts'] === ['added' => 1, 'removed' => 1, 'changed' => 0, 'unchanged' => 2], 'Multiset fallback');
check(compareSnapshots($old, snapshot(['other'], [['A']]))['shared'] === [], 'No common columns');

$base = array_map(static fn ($i) => [(string) $i, 'same'], range(1, 20));
$old = snapshot(['id', 'value'], [...$base, ['1', 'duplicate'], ['', 'blank']]);
$new = snapshot(['id', 'value'], [...$base, ['1', 'edited'], ['', 'blank changed']]);
$result = compareSnapshots($old, $new);
check($result['key'] === 'id' && $result['ambiguous_groups'] === 1 && $result['missing_keys'] === 2, 'Ambiguous duplicates and blank keys');
check($result['counts'] === ['added' => 2, 'removed' => 2, 'changed' => 0, 'unchanged' => 20], 'Do not guess duplicate edits');

$old = snapshot(['id', 'value'], [['01', 'a'], ['1', 'b'], ['2', 'c']]);
$new = snapshot(['id', 'value'], [['01', 'A'], ['1', 'B'], ['2', 'C']]);
$result = compareSnapshots($old, $new, 'changed', 2, 1);
check($result['counts']['changed'] === 3 && count($result['items']) === 1, 'Pagination');
check($result['items'][0]['after']['cells']['id'] === '1', 'Preserve numeric-looking IDs');

$old = snapshot(['first_id', 'second_id', 'value'], [['1', 'a', 'A'], ['2', 'b', 'B']]);
$new = snapshot(['first_id', 'second_id', 'value'], [['1', 'a', 'X'], ['2', 'b', 'Y']]);
check(compareSnapshots($old, $new)['key'] === null, 'Multiple plausible keys');

echo "All comparison tests passed.\n";
