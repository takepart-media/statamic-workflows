<?php

namespace TakepartMedia\Workflows\Contracts;

use TakepartMedia\Workflows\Workflow\Views\QueueViewContext;

/**
 * Extra data for a project's own listing page (config/workflows.php → views,
 * `'type' => 'queue'`). The page gets the base props of the addon's manager
 * page; whatever props() returns is merged on top. Cheap and read-only.
 */
interface QueueView
{
    /**
     * @return array<string, mixed>
     */
    public function props(QueueViewContext $context): array;
}
