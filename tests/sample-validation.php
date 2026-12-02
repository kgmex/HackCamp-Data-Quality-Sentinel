<?php
declare(strict_types=1);

use App\Services\ValidationService;

require dirname(__DIR__) . '/app/Services/ValidationService.php';

if ($argc !== 3) {
    exit("Usage: php tests/sample-validation.php /path/to/customers.csv /path/to/orders.csv\n");
}

function csvRows(string $path): Generator
{
    $handle = fopen($path, 'rb');
    if (!$handle) {
        throw new RuntimeException('Could not open sample CSV.');
    }
    try {
        fgetcsv($handle, 0, ',', '"', '');
        $number = 0;
        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            if ($row !== [null]) {
                yield ['number' => ++$number, 'values' => $row];
            }
        }
    } finally {
        fclose($handle);
    }
}

function makeRule(int $id, string $type, ?int $position, string $column, array $input = []): array
{
    return ['id' => $id, 'type' => $type, 'column_position' => $position,
        'column_name' => $column, 'config' => ValidationService::config($type, $input)];
}

$customerRules = [
    makeRule(1, 'presence', 1, 'first_name'),
    makeRule(2, 'presence', 3, 'email'),
    makeRule(3, 'unique', 0, 'customer_id'),
    makeRule(4, 'range', 6, 'age', ['min' => '0', 'max' => '120']),
    makeRule(5, 'format', 3, 'email', ['format' => 'email']),
    makeRule(6, 'date', 7, 'signup_date', ['date_format' => 'Y-m-d']),
    makeRule(7, 'duplicate_row', null, 'Entire row'),
];
$orderRules = [
    makeRule(1, 'unique', 0, 'order_id'),
    makeRule(2, 'foreign_key', 1, 'customer_id', ['reference_dataset' => '1', 'reference_column' => '0']),
    makeRule(3, 'presence', 1, 'customer_id'),
    makeRule(4, 'data_type', 4, 'quantity', ['data_type' => 'integer']),
    makeRule(5, 'range', 5, 'unit_price', ['min' => '0', 'max' => '1000000']),
];
$engine = new ValidationService();
foreach ([['Customers', $argv[1], $customerRules], ['Orders', $argv[2], $orderRules]] as [$label, $path, $rules]) {
    $result = $engine->evaluate(static fn () => csvRows($path), $rules,
        static fn (int $id) => csvRows($argv[1]), static fn (array $row, array $reasons) => null);
    echo "$label: {$result['total']} rows, {$result['failed']} rejected, {$result['score']}% score\n";
    foreach ($result['rules'] as $rule) {
        echo "  {$rule['type']} / {$rule['column']}: {$rule['failed']} failed, {$rule['skipped']} skipped\n";
    }
}
