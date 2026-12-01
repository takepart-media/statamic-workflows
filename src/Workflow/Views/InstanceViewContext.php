<?php

namespace TakepartMedia\Workflows\Workflow\Views;

use Illuminate\Http\Request;

/**
 * What a project's InstanceView gets to build its props from.
 */
final class InstanceViewContext
{
    /**
     * @param  mixed  $subject  the Statamic entry, or an EloquentSubject
     * @param  array<string, mixed>  $definition  the workflow's raw YAML
     * @param  array<string, mixed>  $props  the base props the page already gets
     * @param  \Statamic\Contracts\Auth\User|null  $user
     */
    public function __construct(
        public readonly mixed $subject,
        public readonly string $workflow,
        public readonly array $definition,
        public readonly ?string $state,
        public readonly array $props,
        public readonly Request $request,
        public readonly mixed $user,
    ) {}
}
