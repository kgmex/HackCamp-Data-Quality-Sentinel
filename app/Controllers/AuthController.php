<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\LoginThrottle;
use App\Core\Security;
use App\Models\User;

final class AuthController extends Controller
{
    public function registerForm(): void
    {
        if (Auth::check()) {
            redirect('/dashboard');
        }
        $this->render('auth/register', ['pageTitle' => 'Create account']);
    }

    public function register(): void
    {
        $username = is_string($_POST['username'] ?? null) ? strtolower(trim($_POST['username'])) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

        if (!preg_match('/^[a-z0-9_]{3,30}$/D', $username)) {
            $this->render('auth/register', [
                'pageTitle' => 'Create account',
                'error' => 'Username must be 3-30 characters.'
            ]);
            return;
        }

        if (strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
            $this->render('auth/register', [
                'pageTitle' => 'Create account',
                'error' => 'Password must be 8–72 bytes and must not contain null characters.'
            ]);
            return;
        }

        if ($password !== $confirmPassword) {
            $this->render('auth/register', [
                'pageTitle' => 'Create account',
                'error' => 'Passwords do not match.'
            ]);
            return;
        }

        if (User::findByUsername($username)) {
            $this->render('auth/register', [
                'pageTitle' => 'Create account',
                'error' => 'Username already exists.'
            ]);
            return;
        }

        $userId = User::create($username, $password);

        Auth::login($userId);
        Security::audit('account_created', $userId);

        redirect('/dashboard');
    }

    public function loginForm(): void
    {
        if (Auth::check()) {
            redirect('/dashboard');
        }
        $this->render('auth/login', ['pageTitle' => 'Log in']);
    }

    public function login(): void
    {
        $username = is_string($_POST['username'] ?? null) ? strtolower(trim($_POST['username'])) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $throttle = new LoginThrottle(base_path('storage/login-throttle.json'));
        $validUsername = preg_match('/^[a-z0-9_]{3,30}$/D', $username) === 1;
        $key = $validUsername ? $username : '';
        $wait = $throttle->reserve($key, $ip);
        if ($wait > 0) {
            Security::audit('login_throttled');
            http_response_code(429);
            header('Retry-After: ' . $wait);
            $minutes = max(1, (int) ceil($wait / 60));
            $this->render('auth/login', [
                'pageTitle' => 'Log in',
                'error' => 'Too many login attempts. Please try again in ' . $minutes . ($minutes === 1 ? ' minute.' : ' minutes.'),
            ]);
            return;
        }
        $user = $validUsername ? User::findByUsername($username) : null;
        // Verify a dummy hash for unknown usernames to reduce timing differences.
        $hash = $user['password_hash'] ?? '$2y$12$443YC/9bJMRDj8yN4BKmVOhSv96DgH3OLRO4tP/WFIcvHQmdXDezi';
        $verified = strlen($password) <= 4096 && !str_contains($password, "\0") && password_verify($password, $hash);
        if (!$user || !$verified) {
            Security::audit('login_failed');
            $this->render('auth/login', [
                'pageTitle' => 'Log in',
                'error' => 'Incorrect username or password.'
            ]);
            return;
        }

        $throttle->success($key, $ip);
        Auth::login((int) $user['id']);
        Security::audit('login_succeeded', (int) $user['id']);

        redirect('/dashboard');
    }

    public function logout(): void
    {
        Auth::logout();
        redirect('/login');
    }
}
