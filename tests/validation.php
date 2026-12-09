<?php
declare(strict_types=1);

use App\Services\ValidationService;

require dirname(__DIR__) . '/app/Services/ValidationService.php';

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function rule(int $id, string $type, ?int $position, array $config = []): array
{
    return ['id' => $id, 'type' => $type, 'column_position' => $position,
        'column_name' => $position === null ? 'Entire row' : 'Column ' . $position, 'config' => $config];
}

function records(array $values): array
{
    return array_map(static fn (int $i, array $row): array => ['number' => $i + 1, 'values' => $row], array_keys($values), $values);
}

$cases = [
    ['presence', [], ['', '  ', '0', 'Alice'], [1, 2], 0],
    ['unique', [], ['a', 'a', 'A', ''], [1, 2], 1],
    ['range', ['min' => '0', 'max' => '120'], ['0', '120', '-5', '999', 'abc', ''], [3, 4, 5], 1],
    ['format', ['format' => 'email'], ['a@example.com', 'broken@', ''], [2], 1],
    ['format', ['format' => 'uk_phone'], ['07123456789', '7123456789', '07123 456789'], [2, 3], 0],
    ['foreign_key', ['reference_dataset' => '2', 'reference_column' => '0'], ['C1', 'C2', 'C9', '', 'c1'], [3, 5], 1],
    ['data_type', ['data_type' => 'integer'], ['+12', '-3', '1.5', 'cat', ''], [3, 4], 1],
    ['data_type', ['data_type' => 'decimal'], ['1.5', '1e2', '1e999', 'abc'], [3, 4], 0],
    ['data_type', ['data_type' => 'boolean'], ['true', 'FALSE', '1', '0', 'yes'], [5], 0],
    ['data_type', ['data_type' => 'text'], ['Alice', '42', 'false'], [2, 3], 0],
    ['length', ['min' => '2', 'max' => '3'], ['éé', 'a', 'abcd', 'abc', ''], [2, 3], 1],
    ['allowed', ['allowed_values' => "Pending\nCompleted\nCancelled"], ['Pending', 'Completed', 'pending', 'Other', ''], [3, 4], 1],
    ['date', ['date_format' => 'Y-m-d'], ['2024-02-29', '2023-02-29', '2024-2-09', '31/12/2024', ''], [2, 3, 4], 1],
    ['date', ['date_format' => 'd/m/Y'], ['29/02/2024', '31/04/2024', '01/12/2024'], [2], 0],
];
$engine = new ValidationService();
$refs = static fn (int $id): array => records([['C1'], ['C2'], ['']]);
foreach ($cases as $i => [$type, $input, $values, $expected, $skipped]) {
    $rows = records(array_map(static fn ($value) => [$value], $values));
    $rejected = [];
    $result = $engine->evaluate(static fn () => $rows, [rule(1, $type, 0, ValidationService::config($type, $input))], $refs,
        static function (array $row, array $reasons) use (&$rejected): void { $rejected[] = $row['number']; });
    expect($rejected === $expected, 'Wrong rejected rows in case ' . $i . ': ' . $type);
    expect($result['rules'][0]['skipped'] === $skipped, 'Wrong skipped count for ' . $type);
    expect($result['rules'][0]['passed'] + $result['rules'][0]['failed'] + $skipped === count($values), 'Incorrect totals');
}
$rows = records([['A', ''], ['A', ''], ['A', 'ok'], ['B', 'ok']]);
$rejected = [];
$result = $engine->evaluate(static fn () => $rows, [rule(1, 'duplicate_row', null), rule(2, 'unique', 0), rule(3, 'presence', 1)], $refs,
    static function (array $row, array $reasons) use (&$rejected): void { $rejected[$row['number']] = $reasons; });
expect(array_keys($rejected) === [1, 2, 3], 'Duplicate row or uniqueness incorrect');
expect(count($rejected[1]) === 3 && $result['failed'] === 3 && $result['score'] === 25.0, 'Multi-rule score incorrect');
foreach ([['range', ['min'=>'5','max'=>'1']], ['length', ['min'=>'-1','max'=>'5']], ['date', ['date_format'=>'invalid']], ['allowed', ['allowed_values'=>' ']]] as [$type, $input]) {
    try {
        ValidationService::config($type, $input);
        throw new RuntimeException('Invalid rule settings accepted: ' . $type);
    } catch (InvalidArgumentException) {
        // Expected.
    }
}
try {
    $engine->evaluate(static fn () => [], [], $refs, static fn () => null);
    throw new RuntimeException('Run without rules accepted');
} catch (InvalidArgumentException) {
    // Expected.
}
echo "PASS: 14 rule cases, duplicate rows, overlapping failures, score, skipped values and invalid settings.\n";
