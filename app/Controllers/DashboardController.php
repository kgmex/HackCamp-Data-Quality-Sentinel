<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $user = Auth::requireLogin();
        $this->render('dashboard/index', [
            'pageTitle' => 'Dashboard',
            'user' => $user,
        ]);
    }

    public function uploadForm(): void
    {
        Auth::requireLogin();
        $this->render('datasets/upload', ['pageTitle' => 'Upload CSV']);
    }
}
