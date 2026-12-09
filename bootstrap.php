<?php
declare(strict_types=1);

define('BASE_PATH', __DIR__);

function base_path(string $path = ''): string
{
    return BASE_PATH . ($path === '' ? '' : DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path));
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

$composerAutoload = base_path('vendor/autoload.php');
if (is_file($composerAutoload)) {
    require $composerAutoload;
} else {
    // Composer is optional for this first milestone. The same PSR-4 layout works either way.
    spl_autoload_register(static function (string $class): void {
        $prefix = 'App\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $file = base_path('app/' . str_replace('\\', '/', $relative) . '.php');
        if (is_file($file)) {
            require $file;
        }
    });
}

if (PHP_SAPI !== 'cli') {
    \App\Core\Security::installErrorHandling();
    \App\Core\Security::headers();
    \App\Core\Security::startSession();
}
