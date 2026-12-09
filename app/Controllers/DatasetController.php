<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Security;
use App\Services\CsvUploadException;
use App\Services\CsvImportService;
use App\Services\AutomaticValidationService;
use App\Models\Dataset;
use App\Models\Validation;
use Throwable;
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

        $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';

        try {
            $datasetId = (new CsvImportService())->import(
                is_array($_FILES['csv'] ?? null) ? $_FILES['csv'] : [],
                $name,
                (int) $user['id']
            );

            Security::audit('csv_uploaded');
            redirect('/datasets/' . $datasetId);

        } catch (CsvUploadException $exception) {
            Security::audit('csv_rejected');
            $this->render('datasets/upload', [
                'pageTitle' => 'Upload CSV',
                'error' => $exception->getMessage(),
                'oldName' => $name
            ]);
        }
    }

    public function show(string $id): void
    {
        $userId = (int) Auth::requireLogin()['id'];
        $dataset = ctype_digit($id) ? Dataset::findForUser((int) $id, $userId) : null;
        if (!$dataset) {
            Security::audit('dataset_access_denied');
            http_response_code(404);
            echo '<h1>Dataset not found</h1><p><a href="/dashboard">Back to dashboard</a></p>';
            return;
        }
        $datasetId = (int) $dataset['id'];
        $columns = Dataset::columns($datasetId);
        $owned = Dataset::forUser($userId);
        // Imported datasets are immutable. New imports invalidate the cached scan.
        $fingerprint = hash('sha256', json_encode([AutomaticValidationService::VERSION, $datasetId, $owned], JSON_THROW_ON_ERROR));
        $run = null;
        $scanError = null;
        $history = [];
        $rejected = [];
        $page = 1;
        $pages = 1;
        $historical = false;
        try {
            $run = Validation::automaticRun($datasetId, $fingerprint);
            if ($run === null) {
                $references = [];
                foreach ($owned as $candidate) {
                    if ((int) $candidate['id'] !== $datasetId) {
                        $references[] = ['dataset' => $candidate, 'columns' => Dataset::columns((int) $candidate['id'])];
                    }
                }
                $plan = (new AutomaticValidationService())->plan($dataset, $columns,
                    static fn () => Validation::rows($datasetId), $references);
                Validation::run($datasetId, $plan['rules'], $fingerprint, $plan['notes']);
                $run = Validation::automaticRun($datasetId, $fingerprint);
            }
            $requested = $_GET['run'] ?? null;
            if (is_string($requested) && ctype_digit($requested)) {
                $old = Validation::automaticRun($datasetId, $fingerprint, (int) $requested);
                if ($old !== null) {
                    $historical = (int) $old['id'] !== (int) $run['id'];
                    $run = $old;
                }
            }
            if ($run === null) {
                throw new RuntimeException('No scan result was saved.');
            }
            $pages = max(1, (int) ceil($run['failed_rows'] / 25));
            $rawPage = $_GET['page'] ?? '1';
            $page = is_string($rawPage) && ctype_digit($rawPage) ? max(1, min($pages, (int) $rawPage)) : 1;
            $rejected = Validation::rejected((int) $run['id'], $page, 25);
            $history = Validation::automaticHistory($datasetId);
        } catch (Throwable $exception) {
            Security::reportException($exception);
            $scanError = 'The automatic scan could not be completed. Refresh the page to try again.';
            $run = null;
        }
        $this->render('datasets/show', [
            'pageTitle' => $dataset['name'], 'dataset' => $dataset,
            'columns' => $columns, 'preview' => Dataset::preview($datasetId),
            'run' => $run, 'scanError' => $scanError, 'rejected' => $rejected,
            'page' => $page, 'pages' => $pages, 'history' => $history, 'historical' => $historical,
        ]);
    }
}
