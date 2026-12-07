<?php
/** @var array $user */
/** @var array $datasets */
/** @var string|null $comparisonError */
?>

<div class="page-heading">
    <div>
        <div class="eyebrow">DASHBOARD</div>

        <h1>Welcome, <?= e($user['username']) ?></h1>

        <p class="muted">
            An overview of your datasets.
        </p>
    </div>

    <a href="/datasets/upload" class="btn btn-primary">
        + Upload CSV
    </a>
</div>

<?php if (!empty($comparisonError)): ?>
    <div class="alert alert-error" role="alert"><?= e($comparisonError) ?></div>
<?php endif; ?>

<form method="get" action="/datasets/compare" id="dataset-comparison">
    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Your datasets</h2>

                <p class="muted">
                    View and manage your uploaded files.
                </p>
            </div>
            <div class="compare-actions">
                <span id="compare-selection" class="muted" aria-live="polite">Select two datasets to compare.</span>
                <button type="submit" id="compare-button" class="btn btn-primary" <?= count($datasets) < 2 ? 'disabled' : '' ?>>Compare</button>
            </div>
        </div>

        <div class="table-scroll">
            <table>
                <thead>
                <tr>
                    <th scope="col"><span class="visually-hidden">Select dataset</span></th>
                    <th>Dataset</th>
                    <th>Rows</th>
                    <th>Uploaded</th>
                    <th>Status</th>
                </tr>
                </thead>

                <tbody>
                <?php if (!$datasets): ?>
                    <tr>
                        <td colspan="5" class="table-placeholder">
                            No datasets to display.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($datasets as $dataset): ?>
                        <tr>
                            <td class="compare-select-cell">
                                <input type="checkbox" name="datasets[]" value="<?= (int) $dataset['id'] ?>"
                                       aria-label="Select <?= e($dataset['name']) ?> uploaded <?= e($dataset['created_at']) ?>"
                                       class="compare-checkbox">
                            </td>
                            <td>
                                <a href="/datasets/<?= (int) $dataset['id'] ?>">
                                    <?= e($dataset['name']) ?>
                                </a>
                            </td>

                            <td>
                                <?= number_format((int) $dataset['row_count']) ?>
                            </td>

                            <td>
                                <?= e($dataset['created_at']) ?>
                            </td>

                            <td>Imported</td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</form>
<script src="/assets/js/compare.js" defer></script>
