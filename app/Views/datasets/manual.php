<?php
/** @var array $dataset */
/** @var array $columns */
/** @var array $preview */
/** @var array $rules */
/** @var array|null $run */
/** @var array|null $notice */

$missingCells = array_sum(
    array_map(
        static fn (array $column): int => (int) $column['null_count'],
        $columns
    )
);
?>

<div class="page-heading">
    <div>
        <div class="eyebrow">DATASET</div>

        <h1><?= e($dataset['name']) ?></h1>

        <p class="muted">
            Imported from <?= e($dataset['original_filename']) ?>
        </p>
    </div>

    <div class="validation-actions">
        <a href="/dashboard" class="btn">Back to dashboard</a>
    </div>
</div>

<div class="metric-grid">
    <article class="metric-card">
        <span>Total rows</span>
        <strong><?= number_format((int) $dataset['row_count']) ?></strong>
    </article>

    <article class="metric-card">
        <span>Columns</span>
        <strong><?= count($columns) ?></strong>
    </article>

    <article class="metric-card">
        <span>Missing cells</span>
        <strong><?= number_format($missingCells) ?></strong>
    </article>
</div>

<nav class="dataset-section-nav" aria-label="Dataset sections">
    <a href="#checks">Validation checks</a>
    <a href="#active-checks">Active checks</a>
    <a href="#results">Results</a>
    <a href="#profile">Column profile</a>
    <a href="#preview">Data preview</a>
</nav>

<?php require __DIR__ . '/rules.php'; ?>
<?php require __DIR__ . '/report.php'; ?>

<section class="panel section-gap workspace-section" id="profile" aria-labelledby="profile-heading">
    <div class="panel-heading">
        <h2 id="profile-heading">Column profile</h2>
    </div>

    <div class="table-scroll" tabindex="0" role="region" aria-label="Dataset table">
        <table>
            <thead>
            <tr>
                <th>Column</th>
                <th>Type</th>
                <th>Present</th>
                <th>Missing</th>
                <th>Distinct</th>
                <th>Minimum</th>
                <th>Maximum</th>
            </tr>
            </thead>

            <tbody>
            <?php foreach ($columns as $column): ?>
                <tr>
                    <td><?= e($column['name']) ?></td>

                    <td><?= e($column['inferred_type']) ?></td>

                    <td><?= number_format((int) $column['non_empty_count']) ?></td>

                    <td><?= number_format((int) $column['null_count']) ?></td>

                    <td><?= number_format((int) $column['distinct_count']) ?></td>

                    <td><?= e($column['min_value'] ?? '—') ?></td>

                    <td><?= e($column['max_value'] ?? '—') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel section-gap workspace-section" id="preview" aria-labelledby="preview-heading">
    <div class="panel-heading">
        <h2 id="preview-heading">Data preview</h2>
    </div>

    <div class="table-scroll" tabindex="0" role="region" aria-label="Dataset table">
        <table>
            <thead>
            <tr>
                <th>#</th>

                <?php foreach ($columns as $column): ?>
                    <th><?= e($column['name']) ?></th>
                <?php endforeach; ?>
            </tr>
            </thead>

            <tbody>
            <?php foreach ($preview as $row): ?>
                <tr>
                    <td><?= (int) $row['number'] ?></td>

                    <?php foreach ($row['values'] as $value): ?>
                        <td>
                            <?= trim((string) $value) === ''
                                ? '—'
                                : e($value) ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
