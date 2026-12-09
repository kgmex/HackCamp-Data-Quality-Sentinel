<?php
use App\Services\ValidationService;
/** @var array $dataset */
/** @var array $columns */
/** @var array|null $run */
/** @var array $rejected */
/** @var array $history */
/** @var string|null $scanError */
/** @var int $page */
/** @var int $pages */
/** @var bool $historical */
$base = '/datasets/' . (int) $dataset['id'];
?>
<section id="results" class="workspace-section section-gap" aria-labelledby="automatic-heading">
    <div class="workspace-heading">
        <div>
            <h2 id="automatic-heading">Detected issues</h2>
            <p class="muted">Your dataset is checked automatically. Review any flagged records below.</p>
        </div>
        <?php if ($historical): ?>
            <a class="btn" href="<?= e($base) ?>#results">Latest scan</a>
        <?php endif; ?>
    </div>
    <?php if ($scanError || !$run): ?>
        <div class="alert alert-error" role="alert"><?= e($scanError ?? 'Scan unavailable.') ?></div>
    <?php else: ?>
        <?php
        $groups = [];
        foreach (ValidationService::TYPES as $type => $label) {
            $groups[$type] = ['label' => $label, 'checks' => [], 'failed' => 0, 'evaluated' => 0];
        }
        foreach ($run['rules'] as $rule) {
            $groups[$rule['type']]['checks'][] = $rule;
            $groups[$rule['type']]['failed'] += (int) $rule['failed'];
            $groups[$rule['type']]['evaluated'] += (int) $rule['passed'] + (int) $rule['failed'];
        }
        $issueCount = array_sum(array_column($groups, 'failed'));
        $reportUrl = $base . '?run=' . (int) $run['id'];
        ?>
        <?php if ($historical): ?><div class="alert alert-warning">You are viewing an earlier scan.</div><?php endif; ?>
        <div class="metric-grid">
            <article class="metric-card"><span>Quality score</span><strong><?= $run['quality_score'] === null ? '—' : number_format((float) $run['quality_score'], 2) . '%' ?></strong><small>Rows clear of detected issues</small></article>
            <article class="metric-card"><span>Flagged rows</span><strong class="danger-text"><?= number_format((int) $run['failed_rows']) ?></strong><small>Rows needing review</small></article>
            <article class="metric-card"><span>Issues found</span><strong><?= number_format($issueCount) ?></strong><small>A row can have multiple issues</small></article>
        </div>
        <section class="panel">
            <div class="panel-heading"><div><h2>Check summary</h2><p class="muted">Automatic checks · <?= e($run['created_at']) ?> UTC</p></div></div>
            <div class="table-scroll" tabindex="0" role="region" aria-label="Check summary">
                <table><thead><tr><th scope="col">Check</th><th scope="col">Issues</th><th scope="col">Result</th></tr></thead><tbody>
                <?php foreach ($groups as $group): ?>
                    <tr><td class="strong"><?= e($group['label']) ?></td><td><?= number_format($group['failed']) ?></td><td>
                        <?php if (!$group['evaluated']): ?><span class="result-pill">Not assessed</span>
                        <?php elseif ($group['failed']): ?><span class="result-pill result-fail">Review</span>
                        <?php else: ?><span class="result-pill result-pass">No issues found</span><?php endif; ?>
                    </td></tr>
                <?php endforeach; ?>
                </tbody></table>
            </div>
            <details class="scan-details"><summary>Check details and assumptions</summary>
                <p>Blank cells, repeated records and inferred patterns are flagged for review. Not every field is required or unique. A rare category or unusual value may be valid. A check marked Not assessed could not be reliably inferred.</p>
                <?php foreach ($run['notes'] as $note): ?><p><?= e($note) ?></p><?php endforeach; ?>
                <div class="table-scroll" tabindex="0" role="region" aria-label="Detailed check requirements"><table><thead><tr><th>Check</th><th>Column</th><th>Expected value</th><th>Issues</th></tr></thead><tbody>
                    <?php foreach ($run['rules'] as $rule): ?>
                        <tr><td><?= e(ValidationService::TYPES[$rule['type']]) ?></td><td><?= e($rule['column']) ?></td><td><?= e($rule['description']) ?></td><td><?= (int) $rule['failed'] ?></td></tr>
                    <?php endforeach; ?>
                </tbody></table></div>
            </details>
        </section>
        <section class="panel section-gap workspace-section" id="flagged-rows" aria-labelledby="flagged-heading">
            <div class="panel-heading"><div><h2 id="flagged-heading">Flagged records</h2><p class="muted">Row numbers refer to data records, excluding the header.</p></div></div>
            <?php if (!$rejected): ?><p class="table-placeholder">No issues found by the applicable checks.</p><?php else: ?>
                <div class="table-scroll" tabindex="0" role="region" aria-label="Flagged records"><table class="rejected-table">
                    <thead><tr><th scope="col">Row</th><th scope="col">Column</th><th scope="col">Value</th><th scope="col">Issue</th></tr></thead>
                    <tbody>
                    <?php foreach ($rejected as $row): ?>
                        <?php foreach ($row['reasons'] as $reason): ?>
                            <?php $value = null; foreach ($columns as $column) { if ($column['name'] === $reason['column']) { $value = $row['values'][(int) $column['position']] ?? ''; break; } } ?>
                            <tr>
                                <td><?= (int) $row['row_number'] ?></td>
                                <td><?= e($reason['column']) ?></td>
                                <td class="failed-cell"><?= $value === null ? 'Entire record' : (trim((string) $value) === '' ? 'Empty' : e($value)) ?></td>
                                <td class="failure-reasons"><strong><?= e($reason['rule']) ?></strong><br><?= e(match ($reason['rule']) { ValidationService::TYPES['presence'] => 'Blank or missing value.', ValidationService::TYPES['allowed'] => 'Unusual category compared with common values.', ValidationService::TYPES['unique'] => 'Repeated value in a likely identifier column.', default => $reason['reason'] }) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <?php if ($pages > 1): ?>
                    <div class="report-pagination">
                        <?php if ($page > 1): ?><a class="btn btn-sm" href="<?= e($reportUrl) ?>&amp;page=<?= $page - 1 ?>#flagged-rows">Previous</a><?php endif; ?>
                        <span>Page <?= $page ?> of <?= $pages ?></span>
                        <?php if ($page < $pages): ?><a class="btn btn-sm" href="<?= e($reportUrl) ?>&amp;page=<?= $page + 1 ?>#flagged-rows">Next</a><?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <details class="panel section-gap scan-details"><summary>Scan history (<?= count($history) ?>)</summary>
            <div class="table-scroll" tabindex="0" role="region" aria-label="Scan history"><table><thead><tr><th>Date</th><th>Flagged rows</th><th>Quality score</th><th>Report</th></tr></thead><tbody>
            <?php foreach ($history as $past): ?><tr><td><?= e($past['created_at']) ?></td><td><?= (int) $past['failed_rows'] ?></td><td><?= $past['quality_score'] === null ? '—' : number_format((float) $past['quality_score'], 2) . '%' ?></td><td><a href="<?= e($base) ?>?run=<?= (int) $past['id'] ?>#results">View scan</a></td></tr><?php endforeach; ?>
            </tbody></table></div>
        </details>
    <?php endif; ?>
</section>
