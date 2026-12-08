<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Security;
use App\Models\Dataset;
use App\Models\Validation;
use App\Services\DatasetComparisonService;

final class ComparisonController extends Controller
{
    public function compare(): void
    {
        $user = Auth::requireLogin();
        $userId = (int) $user['id'];
        $ids = $_GET['datasets'] ?? [];
        if (!is_array($ids) || count($ids) !== 2 || !array_is_list($ids) ||
            !is_string($ids[0]) || !is_string($ids[1]) ||
            !ctype_digit($ids[0]) || !ctype_digit($ids[1]) || (int) $ids[0] === (int) $ids[1]) {
            $this->selectionError($user, 'Select two different datasets to compare.', 400);
            return;
        }
        $first = Dataset::findForUser((int) $ids[0], $userId);
        $second = Dataset::findForUser((int) $ids[1], $userId);
        if (!$first || !$second) {
            Security::audit('comparison_access_denied');
            $this->selectionError($user, 'One or both datasets could not be found.', 404);
            return;
        }
        // IDs break ties when both uploads have the same timestamp.
        [$older, $newer] = [$first, $second];
        if ([$first['created_at'], (int) $first['id']] > [$second['created_at'], (int) $second['id']]) {
            [$older, $newer] = [$second, $first];
        }
        if (max((int) $older['row_count'], (int) $newer['row_count']) > 50000) {
            $this->selectionError($user, 'Comparison supports up to 50,000 rows per dataset.', 400);
            return;
        }
        $oldId = (int) $older['id'];
        $newId = (int) $newer['id'];
        $type = $_GET['type'] ?? 'changed';
        $type = is_string($type) && in_array($type, ['changed', 'added', 'removed'], true) ? $type : 'changed';
        $page = $_GET['page'] ?? '1';
        $page = is_string($page) && ctype_digit($page) ? max(1, min(2000, (int) $page)) : 1;
        $service = new DatasetComparisonService();
        $oldColumns = Dataset::columns($oldId);
        $newColumns = Dataset::columns($newId);
        $compare = static fn (int $p) => $service->compare($older, $newer, $oldColumns, $newColumns,
            Validation::rows($oldId), Validation::rows($newId), $type, $p);
        $result = $compare($page);
        // If there are no edited rows, initially show additions or removals instead.
        if (!isset($_GET['type']) && $result['counts']['changed'] === 0) {
            $type = $result['counts']['added'] > 0 ? 'added' : ($result['counts']['removed'] > 0 ? 'removed' : ($result['key'] === null ? 'added' : 'changed'));
            if ($type !== $result['type']) {
                $result = $service->compare($older, $newer, $oldColumns, $newColumns,
                    Validation::rows($oldId), Validation::rows($newId), $type, 1);
            }
        }
        $lastPage = max(1, (int) ceil($result['counts'][$result['type']] / $result['page_size']));
        if ($result['page'] > $lastPage) {
            redirect('/datasets/compare?' . http_build_query(['datasets' => [$oldId, $newId], 'type' => $result['type'], 'page' => $lastPage]));
        }
        $this->render('datasets/compare', [
            'pageTitle' => 'Compare datasets', 'older' => $older, 'newer' => $newer, 'result' => $result,
        ]);
    }

    private function selectionError(array $user, string $message, int $status): void
    {
        http_response_code($status);
        $this->render('dashboard/index', [
            'pageTitle' => 'Dashboard', 'user' => $user,
            'datasets' => Dataset::forUser((int) $user['id']), 'comparisonError' => $message,
        ]);
    }
}
