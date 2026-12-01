<?php

namespace TakepartMedia\Workflows\Contracts;

use TakepartMedia\Workflows\Workflow\Views\InstanceViewContext;

/**
 * Extra data for a project's own detail view (config/workflows.php → views).
 *
 * The page always gets the base props of the summary — instance, actions,
 * comments, history, places, steps … (documented in docs/en/extending/views.md);
 * whatever props() returns is merged on top. Keep it cheap: it runs on every
 * page load. It may not write anything.
 */
interface InstanceView
{
    /**
     * @return array<string, mixed>
     */
    public function props(InstanceViewContext $context): array;
}
