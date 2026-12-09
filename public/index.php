<?php
declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\DatasetController;
use App\Controllers\ComparisonController;
use App\Controllers\ValidationController;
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

// Compare two uploaded versions (before the dynamic dataset route)
$router->get('/datasets/compare', [ComparisonController::class, 'compare']);

// Dataset profile
$router->get('/datasets/{id}', [DatasetController::class, 'show']);

// Validation rules and reports
$router->get('/datasets/{id}/rules', [ValidationController::class, 'legacyRules']);
$router->post('/datasets/{id}/rules', [ValidationController::class, 'add']);
$router->post('/datasets/{id}/rules/{ruleId}/delete', [ValidationController::class, 'remove']);
$router->post('/datasets/{id}/validate', [ValidationController::class, 'run']);
$router->get('/datasets/{id}/reports/{runId}', [ValidationController::class, 'report']);

// Dispatch request
$router->dispatch(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $_SERVER['REQUEST_URI'] ?? '/'
);