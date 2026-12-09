<?php
use App\Services\ValidationService;

/** @var array $dataset */
/** @var array|null $run */
/** @var bool $stale */
/** @var array $runs */
/** @var array $columns */
/** @var array $rejected */
/** @var int $page */
/** @var int $pages */
$base = '/datasets/' . (int) $dataset['id'] . '/rules';
$reportUrl = $base . '?run=' . (int) ($run['id'] ?? 0);
?>

<section class="workspace-section section-gap" id="results" aria-labelledby="results-heading">
    <div class="workspace-heading">
        <div>
            <h2 id="results-heading">Validation results</h2>
            <?php if ($run): ?>
                <p class="muted">Run #<?= (int) $run['id'] ?> · <?= e($run['created_at']) ?> UTC</p>
            <?php else: ?>
                <p class="muted">Find and review records that fail your checks.</p>
            <?php endif; ?>
        </div>
        <?php if ($run && $runs && (int) $runs[0]['id'] !== (int) $run['id']): ?>
            <a href="<?= e($base) ?>#results" class="btn">Latest results</a>
        <?php endif; ?>
    </div>
    <?php if (!$run): ?>
        <div class="panel table-placeholder">No results yet. <a href="#checks">Add checks and run validation.</a></div>
    <?php else: ?>
        <?php if ($stale): ?>
            <div class="alert alert-warning" role="status">These results use an earlier set of checks. Run your current checks to update the results.</div>
        <?php elseif ($runs && (int) $runs[0]['id'] !== (int) $run['id']): ?>
            <div class="alert alert-warning" role="status">You are viewing a previous validation run.</div>
        <?php endif; ?>
        <div class="metric-grid report-metrics">
            <article class="metric-card">
                <span>Quality score</span>
                <strong><?= $run['quality_score'] === null ? '—' : number_format((float) $run['quality_score'], 2) . '%' ?></strong>
                <small>Rows with no failed rules</small>
            </article>
            <article class="metric-card">
                <span>Total rows</span><strong><?= number_format((int) $run['total_rows']) ?></strong>
            </article>
            <article class="metric-card">
                <span>Passed rows</span><strong class="success-text"><?= number_format((int) $run['passed_rows']) ?></strong>
            </article>
            <article class="metric-card">
                <span>Rejected rows</span><strong class="danger-text"><?= number_format((int) $run['failed_rows']) ?></strong>
            </article>
        </div>

        <section class="panel">
            <div class="panel-heading"><h2>Check results</h2></div>
            <div class="table-scroll" tabindex="0" role="region" aria-label="Validation table">
                <table class="rule-results">
                    <thead><tr><th>Rule</th><th>Column</th><th>Requirement</th><th>Passed</th><th>Failed</th><th>Skipped</th><th>Result</th></tr></thead>
                    <tbody>
                    <?php foreach ($run['rules'] as $rule): ?>
                        <tr>
                            <td><?= e(ValidationService::TYPES[$rule['type']] ?? $rule['type']) ?></td>
                            <td><?= e($rule['column']) ?></td>
                            <td><?= e($rule['description']) ?></td>
                            <td><?= number_format((int) $rule['passed']) ?></td>
                            <td><?= number_format((int) $rule['failed']) ?></td>
                            <td><?= number_format((int) $rule['skipped']) ?></td>
                            <td>
                                <?php if ($rule['failed'] > 0): ?>
                                    <span class="result-pill result-fail">Fail</span>
                                <?php elseif ($rule['passed'] > 0): ?>
                                    <span class="result-pill result-pass">Pass</span>
                                <?php else: ?>
                                    <span class="result-pill">Not evaluated</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="rule-note muted">Skipped values do not fail a check. Each rejected row counts only once towards the quality score.</p>
        </section>

        <section class="panel section-gap workspace-section" id="rejected-rows" aria-labelledby="rejected-heading">
            <div class="panel-heading">
                <div><h2 id="rejected-heading">Rejected rows</h2><p class="muted"><?= number_format((int) $run['failed_rows']) ?> records with failed checks. Row numbers exclude the CSV header.</p></div>
            </div>
            <div class="table-scroll" tabindex="0" role="region" aria-label="Validation table">
                <table class="rejected-table">
                    <thead>
                    <tr><th>Row #</th><th>Failure reasons</th>
                        <?php foreach ($columns as $column): ?>
                            <th><?= e($column['name']) ?></th>
                        <?php endforeach; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (!$rejected): ?>
                        <tr><td colspan="<?= count($columns) + 2 ?>" class="table-placeholder">No rejected rows.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rejected as $row): ?>
                        <?php
                        $failedColumns = [];
                        foreach ($row['reasons'] as $reason) {
                            if ($reason['rule'] !== ValidationService::TYPES['duplicate_row']) {
                                $failedColumns[] = $reason['column'];
                            }
                        }
                        ?>
                        <tr>
                            <td class="danger-text"><strong><?= (int) $row['row_number'] ?></strong></td>
                            <td class="failure-reasons">
                                <ul>
                                    <?php foreach ($row['reasons'] as $reason): ?>
                                        <li><strong><?= e($reason['rule']) ?> · <?= e($reason['column']) ?></strong><br><?= e($reason['reason']) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </td>
                            <?php foreach ($row['values'] as $position => $value): ?>
                                <?php $failedCell = in_array($columns[$position]['name'] ?? null, $failedColumns, true); ?>
                                <td<?= $failedCell ? ' class="failed-cell"' : '' ?>>
                                    <?= trim((string) $value) === '' ? '—' : e($value) ?>
                                    <?php if ($failedCell): ?><span class="visually-hidden"> (failed check)</span><?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pages > 1): ?>
                <div class="report-pagination">
                    <?php if ($page > 1): ?><a href="<?= e($reportUrl) ?>&amp;page=<?= $page - 1 ?>#rejected-rows" class="btn btn-sm">Previous</a><?php endif; ?>
                    <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
                    <?php if ($page < $pages): ?><a href="<?= e($reportUrl) ?>&amp;page=<?= $page + 1 ?>#rejected-rows" class="btn btn-sm">Next</a><?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

    <?php endif; ?>
</section>

<details class="panel section-gap run-history">
    <summary>Previous validation runs (<?= count($runs) ?>)</summary>
    <div class="table-scroll" tabindex="0" role="region" aria-label="Validation table">
        <table>
            <thead><tr><th>Run</th><th>Date</th><th>Passed</th><th>Failed</th><th>Quality score</th><th></th></tr></thead>
            <tbody>
            <?php if (!$runs): ?>
                <tr><td colspan="6" class="table-placeholder">No validation runs yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($runs as $pastRun): ?>
                <tr>
                    <td>#<?= (int) $pastRun['id'] ?></td>
                    <td><?= e($pastRun['created_at']) ?></td>
                    <td><?= number_format((int) $pastRun['passed_rows']) ?></td>
                    <td><?= number_format((int) $pastRun['failed_rows']) ?></td>
                    <td><?= $pastRun['quality_score'] === null ? '—' : number_format((float) $pastRun['quality_score'], 2) . '%' ?></td>
                    <td><a href="<?= e($base) ?>?run=<?= (int) $pastRun['id'] ?>#results">View report</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</details>
