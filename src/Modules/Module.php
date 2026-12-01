<?php

namespace TakepartMedia\Workflows\Modules;

use Illuminate\Support\Str;
use TakepartMedia\Workflows\Contracts\WorkflowModule;

/**
 * The base of a project module (Contracts\WorkflowModule): every method answers
 * "nothing", so a module overrides only what it brings.
 */
abstract class Module implements WorkflowModule
{
    public function label(): string
    {
        return (string) Str::headline(Str::beforeLast(class_basename(static::class), 'Module') ?: class_basename(static::class));
    }

    public function boot(): void {}

    public function actions(): array
    {
        return [];
    }

    public function mailTypes(): array
    {
        return [];
    }

    public function views(): array
    {
        return [];
    }

    public function metadataKeys(): array
    {
        return [];
    }

    public function editorSection(): ?array
    {
        return null;
    }

    public function validate(array $definition): array
    {
        return [];
    }
}
