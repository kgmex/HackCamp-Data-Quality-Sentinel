<?php
declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\DatasetController;
use App\Core\Auth;
use App\Core\Router;

require dirname(__DIR__) . '/bootstrap.php';

$router = new Router();

// Home
$router->get('/', static function (): void {
    redirect(Auth::check() ? '/dashboard' : '/login');
});

// Authentication
$router->get('/register', [AuthController::class, 'registerForm']);
$router->post('/register', [AuthController::class, 'register']);

$router->get('/login', [AuthController::class, 'loginForm']);
$router->post('/login', [AuthController::class, 'login']);

$router->post('/logout', [AuthController::class, 'logout']);

// Dashboard
$router->get('/dashboard', [DashboardController::class, 'index']);

// CSV upload
$router->get('/datasets/upload', [DatasetController::class, 'uploadForm']);
$router->post('/datasets/upload', [DatasetController::class, 'upload']);

// Dataset profile
$router->get('/datasets/{id}', [DatasetController::class, 'show']);

// Dispatch request
$router->dispatch(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $_SERVER['REQUEST_URI'] ?? '/'
);