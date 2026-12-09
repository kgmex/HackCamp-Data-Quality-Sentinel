<?php
/** @var array $older */
/** @var array $newer */
/** @var array $result */

$counts = $result['counts'];
$labels = ['changed' => 'Changed', 'added' => 'Added', 'removed' => 'Removed'];
$lastPage = max(1, (int) ceil($counts[$result['type']] / $result['page_size']));
$url = static fn (string $type, int $page = 1): string => '/datasets/compare?' . http_build_query([
    'datasets' => [(int) $older['id'], (int) $newer['id']], 'type' => $type, 'page' => $page,
]) . '#differences';
$delta = static fn (int $value): string => ($value > 0 ? '+' : '') . number_format($value);
$display = static fn (mixed $value): string => $value === null || $value === '' ? '(empty)' : (string) $value;
?>

<div class="page-heading">
    <div>
        <div class="eyebrow">DATASET COMPARISON</div>
        <h1>Compare datasets</h1>
        <p class="muted">See what changed between two uploaded versions.</p>
    </div>
    <a href="/dashboard" class="btn">Back to dashboard</a>
</div>

<div class="compare-versions">
    <?php foreach (['Older version' => $older, 'Newer version' => $newer] as $label => $dataset): ?>
        <section class="panel compare-version">
            <div class="eyebrow"><?= e($label) ?></div>
            <h2><a href="/datasets/<?= (int) $dataset['id'] ?>"><?= e($dataset['name']) ?></a></h2>
            <p class="muted"><?= e($dataset['original_filename']) ?></p>
            <p>Uploaded <?= e($dataset['created_at']) ?> · <?= number_format((int) $dataset['row_count']) ?> rows</p>
        </section>
    <?php endforeach; ?>
</div>

<?php if ($result['shared']): ?>
    <div class="compare-metrics">
        <?php foreach (['added' => 'Added rows', 'removed' => 'Removed rows', 'changed' => 'Changed rows', 'unchanged' => 'Matched, unchanged'] as $kind => $label): ?>
            <article class="metric-card compare-metric compare-<?= e($kind) ?>">
                <span><?= e($label) ?></span>
                <strong><?= $kind === 'changed' && $result['key'] === null ? '—' : number_format($counts[$kind]) ?></strong>
                <?php if ($kind === 'changed' && $result['key'] === null): ?>
                    <small>No reliable ID column</small>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
    <div class="compare-note">
        <?php if ($result['key'] !== null): ?>
            Matching records by <strong><?= e($result['key']) ?></strong>. Row order does not affect the comparison.
        <?php else: ?>
            No reliable shared ID column was found. Matching identical records across shared columns instead; edited records appear as a removal and an addition.
        <?php endif; ?>
        <?php if ($result['ambiguous_groups'] > 0): ?>
            <p><?= number_format($result['ambiguous_groups']) ?> duplicate ID groups could not be matched unambiguously. Unmatched records are listed as added or removed, not guessed as edits.</p>
        <?php endif; ?>
        <?php if ($result['missing_keys'] > 0): ?>
            <p><?= number_format($result['missing_keys']) ?> records across both versions have missing IDs and are matched by their shared values only.</p>
        <?php endif; ?>
        <?php if ($result['added_columns'] || $result['removed_columns']): ?>
            <p>Row changes are measured using shared columns only. Column additions and removals are shown separately below.</p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="alert alert-warning" role="status">These datasets have no matching column names. Record-level comparison is not possible.</div>
<?php endif; ?>

<section class="panel section-gap">
    <div class="panel-heading"><div><h2>Dataset changes</h2><p class="muted">How the newer version differs from the older version.</p></div></div>
    <div class="table-scroll" tabindex="0" aria-label="Dataset changes">
        <table>
            <thead><tr><th>Metric</th><th>Older</th><th>Newer</th><th>Change</th></tr></thead>
            <tbody>
            <?php foreach ([
                ['Rows', (int) $older['row_count'], (int) $newer['row_count']],
                ['Columns', count($result['shared']) + count($result['removed_columns']), count($result['shared']) + count($result['added_columns'])],
                ['Missing cells', $result['old_missing'], $result['new_missing']],
            ] as [$label, $before, $after]): ?>
                <tr><th scope="row"><?= e($label) ?></th><td><?= number_format($before) ?></td><td><?= number_format($after) ?></td><td><?= e($delta($after - $before)) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="compare-column-changes">
        <p><strong>Added columns:</strong> <?= $result['added_columns'] ? e(implode(', ', $result['added_columns'])) : 'None' ?></p>
        <p><strong>Removed columns:</strong> <?= $result['removed_columns'] ? e(implode(', ', $result['removed_columns'])) : 'None' ?></p>
    </div>
</section>

<?php if ($result['shared']): ?>
<section class="panel section-gap workspace-section" id="differences">
    <div class="panel-heading"><div><h2>Record differences</h2><p class="muted">Inspect the records that differ between versions.</p></div></div>
    <nav class="compare-tabs" aria-label="Record differences">
        <?php foreach ($labels as $kind => $label): ?>
            <?php if ($kind === 'changed' && $result['key'] === null) continue; ?>
            <a href="<?= e($url($kind)) ?>" class="btn btn-sm <?= $result['type'] === $kind ? 'btn-primary' : '' ?>" <?= $result['type'] === $kind ? 'aria-current="page"' : '' ?>><?= e($label) ?> (<?= number_format($counts[$kind]) ?>)</a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$result['items']): ?>
        <p class="table-placeholder">No <?= e(strtolower($labels[$result['type']])) ?> records to display.</p>
    <?php elseif ($result['type'] === 'changed'): ?>
        <div class="table-scroll" tabindex="0" aria-label="Changed record values">
            <table class="compare-differences">
                <thead><tr><th><?= e($result['key'] ?? 'Record') ?></th><th>Older row</th><th>Newer row</th><th>Column</th><th>Previous value</th><th>New value</th></tr></thead>
                <tbody>
                <?php foreach ($result['items'] as $item): ?>
                    <?php foreach ($item['changes'] as $change): ?>
                        <tr>
                            <td class="strong"><?= e($item['after']['cells'][$result['key']] ?? '') ?></td>
                            <td><?= number_format($item['before']['number']) ?></td>
                            <td><?= number_format($item['after']['number']) ?></td>
                            <td><?= e($change['column']) ?></td>
                            <td class="compare-before"><?= e($display($change['before'])) ?></td>
                            <td class="compare-after"><?= e($display($change['after'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <?php $side = $result['type'] === 'added' ? 'after' : 'before'; ?>
        <div class="table-scroll" tabindex="0" aria-label="<?= e($labels[$result['type']]) ?> records">
            <table class="compare-differences">
                <thead><tr><th>Row</th><?php foreach (array_keys($result['items'][0][$side]['cells']) as $name): ?><th><?= e($name) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php foreach ($result['items'] as $item): ?>
                    <tr><td class="strong"><?= number_format($item[$side]['number']) ?></td><?php foreach ($item[$side]['cells'] as $value): ?><td><?= e($display($value)) ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if ($counts[$result['type']] > 0): ?>
        <div class="compare-pagination">
            <span>Page <?= $result['page'] ?> of <?= $lastPage ?> · <?= number_format($counts[$result['type']]) ?> records</span>
            <div>
                <?php if ($result['page'] > 1): ?><a class="btn btn-sm" href="<?= e($url($result['type'], $result['page'] - 1)) ?>">Previous</a><?php endif; ?>
                <?php if ($result['page'] < $lastPage): ?><a class="btn btn-sm" href="<?= e($url($result['type'], $result['page'] + 1)) ?>">Next</a><?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>

<section class="panel section-gap">
    <div class="panel-heading"><div><h2>Column quality changes</h2><p class="muted">Missing and distinct values in each shared column.</p></div></div>
    <div class="table-scroll" tabindex="0" aria-label="Column quality changes">
        <table>
            <thead><tr><th>Column</th><th>Missing (older)</th><th>Missing (newer)</th><th>Missing change</th><th>Distinct (older)</th><th>Distinct (newer)</th></tr></thead>
            <tbody>
            <?php foreach ($result['profiles'] as $profile): ?>
                <tr><td class="strong"><?= e($profile['name']) ?></td><td><?= number_format($profile['old_missing']) ?></td><td><?= number_format($profile['new_missing']) ?></td><td><?= e($delta($profile['new_missing'] - $profile['old_missing'])) ?></td><td><?= number_format($profile['old_distinct']) ?></td><td><?= number_format($profile['new_distinct']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
