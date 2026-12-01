<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\Dataset;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $user = Auth::requireLogin();

        $datasets = Dataset::forUser((int) $user['id']);

        $this->render('dashboard/index', [
            'pageTitle' => 'Dashboard',
            'user' => $user,
            'datasets' => $datasets
        ]);
    }
}