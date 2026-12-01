<?php

namespace TakepartMedia\Workflows\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Makes a project's own Eloquent model a workflow subject — without Runway.
 * Registered in config/workflows.php → subjects as `'<handle>' => SomeProvider::class`;
 * a workflow governs it by listing the handle under `models:` in its YAML.
 *
 * Extend Subjects\ModelProvider rather than implementing this from scratch:
 * it answers everything from modelClass() and sensible defaults. See
 * docs/en/extending/eloquent-subjects.md.
 */
interface SubjectProvider
{
    /** The model class this provider serves. */
    public function modelClass(): string;

    /** The model behind a key, or null when it does not exist (any more). */
    public function find(string $key): ?Model;

    /** The name shown in listings, mails and on the detail page. */
    public function title(Model $model): string;

    /** Where the model is edited in the CP, or null for nowhere. */
    public function editUrl(Model $model): ?string;

    /** Whether the user may see the model (listings, detail page, comments). */
    public function canView($user, Model $model): bool;

    /** Whether the user may work on it (transitions, assignees, comments). */
    public function canEdit($user, Model $model): bool;
}
