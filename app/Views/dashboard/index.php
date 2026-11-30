<?php
/** @var array $user */
?>

<div class="page-heading">
    <div>
        <div class="eyebrow">DASHBOARD</div>
        <h1>Welcome, <?= e($user['username']) ?></h1>
        <p class="muted">An overview of your datasets.</p>
    </div>
    <a href="/datasets/upload" class="btn btn-primary">+ Upload CSV</a>
</div>

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Your datasets</h2>
            <p class="muted">View and manage your uploaded files.</p>
        </div>
    </div>
    <div class="table-scroll">
        <table>
            <thead>
                <tr><th>Dataset</th><th>Rows</th><th>Uploaded</th><th>Status</th></tr>
            </thead>
            <tbody>
                <tr><td colspan="4" class="table-placeholder">No datasets to display.</td></tr>
            </tbody>
        </table>
    </div>
</section>
