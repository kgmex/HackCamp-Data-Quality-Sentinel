<div class="page-heading">
    <div>
        <div class="eyebrow">DATA IMPORT</div>
        <h1>Upload a CSV</h1>
        <p class="muted">Preview the upload screen. CSV importing will be added in a later commit.</p>
    </div>
    <a class="btn btn-ghost" href="/dashboard">← Back to dashboard</a>
</div>

<div class="upload-layout">
    <section class="panel padded-panel">
        <h2>New dataset</h2>
        <div class="form-stack">
            <label for="name">Dataset name <span class="optional">(optional)</span></label>
            <input type="text" id="name" name="name" maxlength="120" placeholder="e.g. Customers">
            <span class="hint">Later, we'll use your filename if this is blank.</span>

            <label for="csv">CSV file</label>
            <div class="file-zone">
                <div class="file-zone-icon">↑</div>
                <strong>Choose your .csv file</strong>
                <p>CSV files will be supported in the next milestone.</p>
                <input id="csv" name="csv" type="file" accept=".csv,text/csv">
            </div>

            <button class="btn btn-primary btn-block" type="button" disabled>Upload coming soon</button>
            <p class="muted">This screen does not upload, save, or process files yet.</p>
        </div>
    </section>
    <aside class="panel padded-panel tips-panel">
        <div class="eyebrow">NEXT MILESTONE</div>
        <h2>CSV importing</h2>
        <ol class="steps">
            <li><strong>Read the headers</strong><span>Identify the column names.</span></li>
            <li><strong>Import each row</strong><span>Save CSV data in SQLite.</span></li>
            <li><strong>Calculate statistics</strong><span>Explore missing and distinct values.</span></li>
        </ol>
        <div class="info-box">For now, you can sign in, explore the dashboard, and view this upload page.</div>
    </aside>
</div>
