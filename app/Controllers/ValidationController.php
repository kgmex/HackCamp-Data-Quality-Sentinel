<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\Dataset;
use App\Models\Validation;
use App\Services\ValidationService;
use InvalidArgumentException;
use Throwable;

final class ValidationController extends Controller
{
    private function dataset(string $id, int $userId): array
    {
        $dataset = ctype_digit($id) ? Dataset::findForUser((int) $id, $userId) : null;
        if (!$dataset) {
            http_response_code(404);
            echo '<h1>Dataset not found</h1><p><a href="/dashboard">Back to dashboard</a></p>';
            exit;
        }
        return $dataset;
    }

    private function csrf(): string
    {
        return $_SESSION['validation_csrf'] ??= bin2hex(random_bytes(32));
    }

    private function verifyCsrf(): void
    {
        $token = $_POST['csrf'] ?? null;
        if (!is_string($token) || !hash_equals($this->csrf(), $token)) {
            http_response_code(403);
            exit('The request could not be verified. Return to the dataset and try again.');
        }
    }

    private function column(array $columns, int $position): ?array
    {
        foreach ($columns as $column) {
            if ((int) $column['position'] === $position) {
                return $column;
            }
        }
        return null;
    }

    private function workspaceUrl(int $datasetId, string $anchor = 'checks'): string
    {
        return '/datasets/' . $datasetId . '/rules#' . $anchor;
    }

    private function flash(int $datasetId, string $message, bool $error = false): void
    {
        $_SESSION['validation_notice'] = [
            'dataset_id' => $datasetId, 'message' => $message, 'error' => $error,
        ];
    }

    public function index(string $id): void
    {
        $userId = (int) Auth::requireLogin()['id'];
        $dataset = $this->dataset($id, $userId);
        $datasetId = (int) $dataset['id'];
        $columns = Dataset::columns($datasetId);
        $references = [];
        foreach (Dataset::forUser($userId) as $candidate) {
            if ((int) $candidate['id'] !== $datasetId) {
                $references[] = ['dataset' => $candidate, 'columns' => Dataset::columns((int) $candidate['id'])];
            }
        }
        $rules = Validation::rules($datasetId);
        $runs = Validation::runs($datasetId);
        $requestedRun = $_GET['run'] ?? null;
        $run = null;
        if ($requestedRun !== null) {
            $run = is_string($requestedRun) && ctype_digit($requestedRun)
                ? Validation::findRun($datasetId, (int) $requestedRun) : null;
            if (!$run) {
                $this->flash($datasetId, 'That validation report is unavailable.', true);
                redirect($this->workspaceUrl($datasetId));
            }
        } elseif ($runs) {
            $run = Validation::findRun($datasetId, (int) $runs[0]['id']);
        }
        $pages = $run ? max(1, (int) ceil($run['failed_rows'] / 25)) : 1;
        $rawPage = $_GET['page'] ?? '1';
        $page = is_string($rawPage) && ctype_digit($rawPage)
            ? max(1, min($pages, (int) $rawPage)) : 1;
        $ruleIds = array_map(static fn (array $rule): int => (int) $rule['id'], $rules);
        $runRuleIds = $run ? array_map(static fn (array $rule): int => (int) $rule['rule_id'], $run['rules']) : [];
        sort($ruleIds);
        sort($runRuleIds);
        $notice = $_SESSION['validation_notice'] ?? null;
        unset($_SESSION['validation_notice']);
        if (($notice['dataset_id'] ?? null) !== $datasetId) {
            $notice = null;
        }
        $this->render('datasets/manual', [
            'pageTitle' => $dataset['name'], 'dataset' => $dataset,
            'columns' => $columns, 'preview' => Dataset::preview($datasetId),
            'rules' => $rules, 'runs' => $runs, 'references' => $references,
            'csrf' => $this->csrf(), 'notice' => $notice,
            'run' => $run, 'stale' => $run !== null && $ruleIds !== $runRuleIds,
            'rejected' => $run ? Validation::rejected((int) $run['id'], $page, 25) : [],
            'page' => $page, 'pages' => $pages,
        ]);
    }

    public function legacyRules(string $id): void
    {
        $this->index($id);
    }

    public function add(string $id): void
    {
        $userId = (int) Auth::requireLogin()['id'];
        $dataset = $this->dataset($id, $userId);
        $this->verifyCsrf();
        $datasetId = (int) $dataset['id'];
        try {
            $type = $_POST['type'] ?? '';
            if (!is_string($type) || !isset(ValidationService::TYPES[$type])) {
                throw new InvalidArgumentException('Select a rule type.');
            }
            $position = null;
            if ($type !== 'duplicate_row') {
                $raw = $_POST['column_position'] ?? '';
                if (!is_string($raw) || !ctype_digit($raw) || !$this->column(Dataset::columns($datasetId), (int) $raw)) {
                    throw new InvalidArgumentException('Select a column in this dataset.');
                }
                $position = (int) $raw;
            }
            $input = $_POST;
            if ($type === 'foreign_key') {
                $reference = $_POST['reference'] ?? '';
                if (!is_string($reference) || !preg_match('/^([0-9]+):([0-9]+)$/D', $reference, $matches)) {
                    throw new InvalidArgumentException('Select a reference dataset and column.');
                }
                $input['reference_dataset'] = $matches[1];
                $input['reference_column'] = $matches[2];
            }
            $config = ValidationService::config($type, $input);
            if ($type === 'foreign_key') {
                $config = $this->verifyReference($datasetId, $userId, $config);
            }
            $rules = Validation::rules($datasetId);
            if (count($rules) >= 30) {
                throw new InvalidArgumentException('A dataset can have up to 30 validation rules.');
            }
            foreach ($rules as $rule) {
                if ($rule['type'] === $type && ($rule['column_position'] === null ? null : (int) $rule['column_position']) === $position
                    && json_encode($rule['config']) === json_encode($config)) {
                    throw new InvalidArgumentException('This rule already exists.');
                }
            }
            Validation::addRule($datasetId, $position, $type, $config);
            if (($_POST['action'] ?? '') === 'add_and_run') {
                $this->run($id);
                return;
            }
            $this->flash($datasetId, 'Check added. Run all checks to update the results.');
            redirect($this->workspaceUrl($datasetId));
        } catch (InvalidArgumentException $exception) {
            $this->flash($datasetId, $exception->getMessage(), true);
            redirect($this->workspaceUrl($datasetId));
        }
    }

    private function verifyReference(int $datasetId, int $userId, array $config): array
    {
        $referenceId = (int) $config['reference_dataset'];
        $reference = $referenceId !== $datasetId ? Dataset::findForUser($referenceId, $userId) : null;
        $column = $reference ? $this->column(Dataset::columns($referenceId), (int) $config['reference_column']) : null;
        if (!$reference || !$column) {
            throw new InvalidArgumentException('A referenced dataset or column is unavailable. Remove or replace that rule.');
        }
        $config['reference_name'] = $reference['name'];
        $config['reference_column_name'] = $column['name'];
        return $config;
    }

    public function remove(string $id, string $ruleId): void
    {
        $userId = (int) Auth::requireLogin()['id'];
        $dataset = $this->dataset($id, $userId);
        $this->verifyCsrf();
        if (ctype_digit($ruleId)) {
            Validation::removeRule((int) $dataset['id'], (int) $ruleId);
        }
        $this->flash((int) $dataset['id'], 'Check removed. Run the remaining checks to update the results.');
        redirect($this->workspaceUrl((int) $dataset['id']));
    }

    public function run(string $id): void
    {
        $userId = (int) Auth::requireLogin()['id'];
        $dataset = $this->dataset($id, $userId);
        $this->verifyCsrf();
        $datasetId = (int) $dataset['id'];
        try {
            $rules = Validation::rules($datasetId);
            foreach ($rules as &$rule) {
                if ($rule['type'] === 'foreign_key') {
                    $rule['config'] = $this->verifyReference($datasetId, $userId, $rule['config']);
                }
            }
            unset($rule);
            $runId = Validation::run($datasetId, $rules);
            redirect('/datasets/' . $datasetId . '/rules?run=' . $runId . '#results');
        } catch (InvalidArgumentException $exception) {
            $this->flash($datasetId, $exception->getMessage(), true);
            redirect($this->workspaceUrl($datasetId));
        } catch (Throwable $exception) {
            $this->flash($datasetId, 'Validation could not be completed. Please try again.', true);
            redirect($this->workspaceUrl($datasetId));
        }
    }

    public function report(string $id, string $runId): void
    {
        $userId = (int) Auth::requireLogin()['id'];
        $dataset = $this->dataset($id, $userId);
        $run = ctype_digit($runId) ? Validation::findRun((int) $dataset['id'], (int) $runId) : null;
        if (!$run) {
            http_response_code(404);
            echo '<h1>Report not found</h1>';
            return;
        }
        $page = $_GET['page'] ?? '1';
        $page = is_string($page) && ctype_digit($page) ? max(1, (int) $page) : 1;
        redirect('/datasets/' . (int) $dataset['id'] . '/rules?run=' . (int) $run['id'] . '&page=' . $page . '#results');
    }
}
