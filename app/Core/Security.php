<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;
use RuntimeException;

final class Security
{
    public const IDLE_TIMEOUT = 1800;

    public static function isHttps(): bool
    {
        return in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true);
    }

    public static function headers(): void
    {
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header_remove('X-Powered-By');
        if (self::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', (string) self::IDLE_TIMEOUT);
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => self::isHttps(),
            'httponly' => true, 'samesite' => 'Lax',
        ]);
        if (!session_start()) {
            throw new RuntimeException('Session unavailable.');
        }
        if (isset($_SESSION['user_id'])) {
            $now = time();
            if (self::expired($_SESSION['last_activity'] ?? null, $now)) {
                self::audit('session_expired');
                $_SESSION = [];
                if (!session_regenerate_id(true)) {
                    throw new RuntimeException('Session renewal failed.');
                }
            } else {
                $_SESSION['last_activity'] = $now;
            }
        }
    }

    public static function expired(mixed $lastActivity, int $now): bool
    {
        return !is_int($lastActivity) || $lastActivity > $now || $now - $lastActivity >= self::IDLE_TIMEOUT;
    }

    public static function csrfToken(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function validCsrf(mixed $token): bool
    {
        return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
    }

    public static function requireCsrf(): void
    {
        if (!self::validCsrf($_POST['csrf'] ?? null)) {
            self::audit('csrf_rejected');
            self::errorPage(403, 'Request could not be verified', 'Refresh the page and try again.');
            exit;
        }
    }

    // Only pass fixed event names and internal identifiers; never log submitted data.
    public static function audit(string $event, ?int $userId = null, ?string $code = null): void
    {
        $record = [
            'time' => gmdate('c'), 'event' => $event,
            'user_id' => $userId ?? (is_int($_SESSION['user_id'] ?? null) ? $_SESSION['user_id'] : null),
        ];
        if ($code !== null) $record['code'] = $code;
        $line = json_encode($record, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES) . "\n";
        // Suppression is intentional: a failed audit write must not expose paths or recurse.
        if (@file_put_contents(base_path('storage/security.log'), $line, FILE_APPEND | LOCK_EX) === false) {
            @error_log('Data Quality Sentinel: security audit write failed');
        }
    }

    public static function reportException(Throwable $error): void
    {
        self::audit('application_error', null, get_class($error) . ':' . basename($error->getFile()) . ':' . $error->getLine());
    }

    public static function errorPage(int $status, string $title, string $message): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . e($title) . ' | Data Quality Sentinel</title><link rel="stylesheet" href="/assets/css/app.css">'
            . '<main class="page-shell auth-shell"><section class="auth-card"><h1>' . e($title) . '</h1><p>' . e($message)
            . '</p><a class="btn btn-primary" href="/">Return to the app</a></section></main></html>';
    }

    public static function installErrorHandling(): void
    {
        ini_set('display_errors', '0');
        ini_set('display_startup_errors', '0');
        ini_set('zend.exception_ignore_args', '1');
        // Prevent raw diagnostics (which may include request data) entering the PHP log.
        // Runtime warnings and exceptions are recorded below using safe metadata instead.
        ini_set('log_errors', '0');
        // Private files are owner-only on Unix; on Windows use folder ACLs.
        umask(0077);
        $level = ob_get_level();
        ob_start();
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) return true;
            self::audit('php_warning', null, $severity . ':' . basename($file) . ':' . $line);
            if (in_array($severity, [E_USER_ERROR, E_RECOVERABLE_ERROR], true)) {
                throw new RuntimeException('Application error.');
            }
            return true;
        });
        set_exception_handler(static function (Throwable $error) use ($level): void {
            self::reportException($error);
            while (ob_get_level() > $level) ob_end_clean();
            self::errorPage(500, 'Something went wrong', 'Please try again later.');
        });
        register_shutdown_function(static function () use ($level): void {
            $last = error_get_last();
            if ($last && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                self::audit('fatal_error', null, $last['type'] . ':' . basename($last['file']) . ':' . $last['line']);
                while (ob_get_level() > $level) ob_end_clean();
                if (!headers_sent()) self::errorPage(500, 'Something went wrong', 'Please try again later.');
            }
        });
    }
}
