<?php
declare(strict_types=1);
use App\Services\AutomaticValidationService;
use App\Services\ValidationService;
require dirname(__DIR__) . '/app/Services/AutomaticValidationService.php';
require dirname(__DIR__) . '/app/Services/ValidationService.php';
function fixture(string $path, int $id): array {
    $handle = fopen($path, 'rb');
    $headers = fgetcsv($handle, 0, ',', '"', '');
    $rows = [];
    while (($values = fgetcsv($handle, 0, ',', '"', '')) !== false) {
        if ($values !== [null]) $rows[] = ['number' => count($rows)+1, 'values' => $values];
    }
    fclose($handle);
    $columns = [];
    foreach ($headers as $position => $name) {
        $values = array_filter(array_map(fn($r) => $r['values'][$position], $rows), fn($v) => trim($v) !== '');
        $columns[] = ['position' => $position, 'name' => $name, 'non_empty_count' => count($values), 'distinct_count' => count(array_unique($values))];
    }
    return ['dataset' => ['id'=>$id, 'name'=>basename($path, '.csv'), 'original_filename'=>basename($path)], 'columns'=>$columns, 'rows'=>$rows];
}
function expect(bool $value, string $message): void { if (!$value) throw new RuntimeException($message); }
if ($argc !== 3) exit("Usage: php tests/automatic-validation.php customers.csv orders.csv\n");
$fixtures = [1=>fixture($argv[1], 1), 2=>fixture($argv[2], 2)];
$types = [];
foreach ($fixtures as $id=>$current) {
    $refs = array_values(array_filter($fixtures, fn($f) => $f['dataset']['id'] !== $id));
    $plan = (new AutomaticValidationService())->plan($current['dataset'], $current['columns'], fn()=>$current['rows'], $refs);
    $rejected = [];
    $result = (new ValidationService())->evaluate(fn()=>$current['rows'], $plan['rules'], fn($ref)=>$fixtures[$ref]['rows'], function($row,$reasons) use (&$rejected) {$rejected[$row['number']]=$reasons;});
    $failures = [];
    foreach ($result['rules'] as $rule) {
        $types[$rule['type']] = true;
        $failures[$rule['type'].':'.$rule['column']] = $rule['failed'];
    }
    expect($result['failed'] === count($rejected), 'Incorrect row counts');
    expect($result['total'] === count($current['rows']), 'Incorrect totals');
    echo $current['dataset']['name'].': '.json_encode(['rows'=>$result['total'],'flagged'=>$result['failed'],'score'=>$result['score'],'issues'=>array_sum($failures)]).PHP_EOL;
    foreach($failures as $key=>$count) if ($count) echo "  $key: $count\n";
    if ($id===1) {
        expect($failures['presence:first_name']===10, 'Missing first names');
        expect($failures['unique:customer_id']===40, 'Duplicate IDs');
        expect(!isset($failures['foreign_key:customer_id']), 'Parent key must not be treated as a foreign key');
    } else {
        expect($failures['foreign_key:customer_id']===80, 'Orphan customer IDs');
        expect(!isset($failures['unique:customer_id']), 'Foreign keys may repeat');
    }
}
expect(count($types)===10, 'All ten types should be assessed across sample data');
$orders = $fixtures[2];
$plan = (new AutomaticValidationService())->plan($orders['dataset'], $orders['columns'], fn()=>$orders['rows'], []);
expect(!in_array('foreign_key',array_column($plan['rules'],'type'),true), 'No reference means no foreign-key check');
expect(count($plan['notes'])>0, 'Missing reference should be explained');
echo "PASS: automatic checks and reference inference\n";
