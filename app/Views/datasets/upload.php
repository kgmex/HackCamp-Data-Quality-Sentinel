<?php
/** @var string|null $error */
/** @var string|null $oldName */
?>

<div class="page-heading">
    <div>
        <div class="eyebrow">DATA IMPORT</div>

        <h1>Upload a CSV</h1>

        <p class="muted">
            Import your CSV data into the workspace.
        </p>
    </div>

    <a href="/dashboard" class="btn btn-ghost">
        Back to dashboard
    </a>
</div>

<div class="upload-layout">
    <section class="panel padded-panel">
        <h2>New dataset</h2>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form
                method="post"
                action="/datasets/upload"
                enctype="multipart/form-data"
                class="form-stack"
        >
            <input type="hidden" name="csrf" value="<?= e(\App\Core\Security::csrfToken()) ?>">
            <label for="name">
                Dataset name
                <span class="optional">(optional)</span>
            </label>

            <input
                    type="text"
                    id="name"
                    name="name"
                    maxlength="120"
                    value="<?= e($oldName ?? '') ?>"
                    placeholder="e.g. Customers"
            >

            <label for="csv">CSV file</label>

            <div class="file-zone">
                <div class="file-zone-icon">↑</div>

                <strong>Choose your CSV file</strong>

                <p>
                    Select a CSV containing column headers
                    and data rows.
                </p>

                <input
                        type="file"
                        id="csv"
                        name="csv"
                        accept=".csv,text/csv"
                        required
                >
            </div>

            <button
                    type="submit"
                    class="btn btn-primary btn-block"
            >
                Import CSV
            </button>
        </form>
    </section>

    <aside class="panel padded-panel tips-panel">
        <div class="eyebrow">FILE REQUIREMENTS</div>

        <h2>CSV Upload Guidelines</h2>

        <ol class="steps">
            <li>
                <strong>CSV Format</strong>
                <span>
                Upload a file in .csv format.
            </span>
            </li>

            <li>
                <strong>Column Headers</strong>
                <span>
                The first row should contain column names.
            </span>
            </li>

            <li>
                <strong>File Size</strong>
                <span>
                Maximum file size: 10 MB; up to 50,000 data rows. UTF-8 text only.
            </span>
            </li>

            <li>
                <strong>Consistent Columns</strong>
                <span>
                Each row should contain the same number of columns.
            </span>
            </li>
        </ol>
    </aside>
</div>