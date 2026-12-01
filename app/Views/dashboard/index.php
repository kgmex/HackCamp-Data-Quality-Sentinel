<?php
/** @var array $user */
/** @var array $datasets */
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

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Your datasets</h2>

            <p class="muted">
                View and manage your uploaded files.
            </p>
        </div>
    </div>

    <div class="table-scroll">
        <table>
            <thead>
            <tr>
                <th>Dataset</th>
                <th>Rows</th>
                <th>Uploaded</th>
                <th>Status</th>
            </tr>
            </thead>

            <tbody>
            <?php if (!$datasets): ?>
                <tr>
                    <td colspan="4" class="table-placeholder">
                        No datasets to display.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($datasets as $dataset): ?>
                    <tr>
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