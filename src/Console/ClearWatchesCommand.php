<?php

namespace TakepartMedia\Workflows\Console;

use Illuminate\Console\Command;
use TakepartMedia\Workflows\Workflow\DefinitionLoader;
use TakepartMedia\Workflows\Workflow\WorkflowWatchStore;

/**
 * Empties the watchlists of ALL users — in one workflow, or in every workflow
 * including the watches a deleted workflow left behind. The CLI counterpart of
 * "Clear watchlists" in Settings > Workflows. Irreversible, so it asks first
 * unless `--force` is given.
 */
class ClearWatchesCommand extends Command
{
    protected $signature = 'workflows:clear-watches
        {--workflow= : Clear only this workflow (defaults to all)}
        {--force : Skip the confirmation prompt}';

    protected $description = "Empty every user's watchlist, in one workflow or in all of them.";

    public function handle(DefinitionLoader $loader, WorkflowWatchStore $watches): int
    {
        $only = $this->option('workflow') ?: null;

        if ($only !== null && ! in_array($only, $loader->allIncludingInactive(), true)) {
            $this->error("Workflow [{$only}] not found.");

            return self::FAILURE;
        }

        $counts = $watches->countsByWorkflow();
        $count = $only !== null ? ($counts[$only] ?? 0) : array_sum($counts);

        if ($count === 0) {
            $this->info('No watches to clear.');

            return self::SUCCESS;
        }

        $scope = $only !== null ? "in workflow [{$only}]" : 'in all workflows';

        if (! $this->option('force') && ! $this->confirm("Remove {$count} watches of all users {$scope}? This cannot be undone.")) {
            $this->line('Nothing changed.');

            return self::SUCCESS;
        }

        $deleted = $watches->clear($only);
        $this->info("Removed {$deleted} watches {$scope}.");

        return self::SUCCESS;
    }
}
