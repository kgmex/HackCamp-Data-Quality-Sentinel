<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\Dataset;
use App\Services\CsvImportService;
use RuntimeException;

final class DatasetController extends Controller
{
    public function uploadForm(): void
    {
        Auth::requireLogin();

        $this->render('datasets/upload', [
            'pageTitle' => 'Upload CSV'
        ]);
    }

    public function upload(): void
    {
        $user = Auth::requireLogin();

        $name = trim((string) ($_POST['name'] ?? ''));

        try {
            $datasetId = (new CsvImportService())->import(
                $_FILES['csv'] ?? [],
                $name,
                (int) $user['id']
            );

            redirect('/datasets/' . $datasetId);

        } catch (RuntimeException $exception) {
            $this->render('datasets/upload', [
                'pageTitle' => 'Upload CSV',
                'error' => $exception->getMessage(),
                'oldName' => $name
            ]);
        }
    }

    public function show(string $id): void
    {
        $user = Auth::requireLogin();

        $dataset = ctype_digit($id)
            ? Dataset::findForUser(
                (int) $id,
                (int) $user['id']
            )
            : null;

        if ($dataset === null) {
            http_response_code(404);
            echo '<h1>Dataset not found</h1>';
            return;
        }

        $this->render('datasets/show', [
            'pageTitle' => $dataset['name'],
            'dataset' => $dataset,
            'columns' => Dataset::columns((int) $dataset['id']),
            'preview' => Dataset::preview((int) $dataset['id'])
        ]);
    }
}