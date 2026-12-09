<?php
use App\Core\Auth;

/** @var string $content */

$currentUser = Auth::user();
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? 'Home') ?> | Data Quality Sentinel</title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<header class="site-header">
    <div class="nav-shell">
        <a href="<?= $currentUser ? '/dashboard' : '/login' ?>" class="brand" aria-label="Data Quality Sentinel home">
            <span class="brand-icon">D<span>Q</span></span>
            <span>Data Quality <strong>Sentinel</strong></span>
        </a>
        <?php if ($currentUser): ?>
            <nav class="nav-links" aria-label="Main navigation">
                <a href="/dashboard" class="<?= $currentPath === '/dashboard' ? 'active' : '' ?>">Dashboard</a>
                <a href="/datasets/upload" class="<?= $currentPath === '/datasets/upload' ? 'active' : '' ?>">Upload CSV</a>
            </nav>
            <div class="nav-actions">
                <span class="user-name"><?= e($currentUser['username']) ?></span>

                <form method="post" action="/logout">
                    <input type="hidden" name="csrf" value="<?= e(\App\Core\Security::csrfToken()) ?>">
                    <button class="btn btn-ghost btn-sm" type="submit">
                        Log out
                    </button>
                </form>

            </div>
        <?php else: ?>
            <nav class="nav-actions" aria-label="Account navigation">
                <a class="btn btn-ghost btn-sm" href="/login">Log in</a>
                <a class="btn btn-primary btn-sm" href="/register">Create account</a>
            </nav>
        <?php endif; ?>
    </div>
</header>

<main class="page-shell <?= $currentUser ? '' : 'auth-shell' ?>">
    <?= $content ?>
</main>

<footer class="site-footer">
    <span>Data Quality Sentinel</span>
</footer>

</body>
</html>
