<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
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
        $username = strtolower(trim($_POST['username'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (!preg_match('/^[a-z0-9_]{3,30}$/', $username)) {
            $this->render('auth/register', [
                'pageTitle' => 'Create account',
                'error' => 'Username must be 3-30 characters.'
            ]);
            return;
        }

        if (strlen($password) < 8) {
            $this->render('auth/register', [
                'pageTitle' => 'Create account',
                'error' => 'Password must be at least 8 characters.'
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
        $username = strtolower(trim($_POST['username'] ?? ''));
        $password = $_POST['password'] ?? '';

        $user = User::findByUsername($username);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $this->render('auth/login', [
                'pageTitle' => 'Log in',
                'error' => 'Incorrect username or password.'
            ]);
            return;
        }

        Auth::login((int) $user['id']);

        redirect('/dashboard');
    }

    public function logout(): void
    {
        Auth::logout();
        redirect('/login');
    }
}
