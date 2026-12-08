<section class="auth-card">
    <div class="eyebrow">GET STARTED</div>
    <h1>Create account</h1>
    <p class="muted">Choose a username and password to get started.</p>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

<form method="post" action="/register" class="form-stack">
    <input type="hidden" name="csrf" value="<?= e(\App\Core\Security::csrfToken()) ?>">

    <label for="username">Username</label>
    <input
            type="text"
            id="username"
            name="username"
            placeholder="Enter username"
            minlength="3"
            maxlength="30"
            required
    >

    <label for="password">Password</label>
    <input
            type="password"
            id="password"
            name="password"
            placeholder="Enter password"
            minlength="8"
            required
    >

    <label for="confirm_password">Confirm Password</label>
    <input
            type="password"
            id="confirm_password"
            name="confirm_password"
            placeholder="Confirm password"
            minlength="8"
            required
    >

    <button type="submit" class="btn btn-primary btn-block">
        Create Account
    </button>

</form>
    <p class="auth-switch">Already have an account? <a href="/login">Log in</a></p>
</section>
