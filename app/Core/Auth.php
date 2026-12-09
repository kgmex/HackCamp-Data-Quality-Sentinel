<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\User;

final class Auth
{
    public static function user(): ?array
    {
        $id = $_SESSION['user_id'] ?? null;
        return is_int($id) ? User::findById($id) : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function requireLogin(): array
    {
        $user = self::user();
        if ($user === null) {
            Security::audit('authentication_required');
            redirect('/login');
        }
        return $user;
    }

    public static function login(int $userId): void
    {
        $_SESSION = [];
        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('Session renewal failed.');
        }
        $_SESSION['user_id'] = $userId;
        $_SESSION['last_activity'] = time();
        Security::csrfToken();
    }

    public static function logout(): void
    {
        Security::audit('logout');
        $_SESSION = [];
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600, 'path' => $params['path'],
            'domain' => $params['domain'], 'secure' => $params['secure'],
            'httponly' => $params['httponly'], 'samesite' => $params['samesite'],
        ]);
        session_destroy();
    }
}
