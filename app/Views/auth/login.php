<section class="auth-card">
    <div class="eyebrow">WELCOME BACK</div>
    <h1>Log in</h1>
    <p class="muted">Sign in to your Data Quality Sentinel account.</p>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/login" class="form-stack">
        <input type="hidden" name="csrf" value="<?= e(\App\Core\Security::csrfToken()) ?>">
        <label for="username">Username</label>
        <input id="username" name="username" type="text" placeholder="Enter username" autocomplete="username" required>

        <label for="password">Password</label>
        <input id="password" name="password" type="password" placeholder="Enter password" autocomplete="current-password" required>

        <button type="submit" class="btn btn-primary btn-block">Log in</button>
    </form>

    <p class="auth-switch">Don't have an account? <a href="/register">Create account</a></p>
</section>
