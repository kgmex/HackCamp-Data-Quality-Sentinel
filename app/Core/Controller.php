<?php
declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    protected function render(string $view, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require base_path('app/Views/' . $view . '.php');
        $content = ob_get_clean();
        require base_path('app/Views/layouts/main.php');
    }
}
