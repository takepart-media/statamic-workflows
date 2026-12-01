<?php

namespace TakepartMedia\Workflows\Contracts;

/**
 * A feature a project plugs into the addon as a whole — the way localization
 * and plain language sit on top of the core. Registered in
 * config/workflows.php → modules as `'<handle>' => SomeModule::class`.
 *
 * Extend Modules\Module rather than implementing this from scratch: it answers
 * every method with "nothing", so a module only overrides what it brings.
 * `php artisan workflows:make-module` scaffolds one. See
 * docs/en/extending/modules.md.
 */
interface WorkflowModule
{
    /** Shown in the settings (editor section title). */
    public function label(): string;

    /**
     * Runs once when the addon boots: listeners, routes (Statamic::pushCpRoutes),
     * schedules, view namespaces — anything the module needs from Laravel.
     */
    public function boot(): void;

    /**
     * Transition and place actions, in the shape of config/workflows.php →
     * actions (label, scope, handler, guard, fields, workflows). The project
     * config wins on a handle both declare.
     *
     * @return array<string, array<string, mixed>>
     */
    public function actions(): array;

    /**
     * Mail types, in the shape of config/workflows.php → mail_types.
     *
     * @return array<string, array<string, mixed>>
     */
    public function mailTypes(): array;

    /**
     * Detail views, in the shape of config/workflows.php → views.
     *
     * @return array<string, array<string, mixed>>
     */
    public function views(): array;

    /**
     * The workflow-level metadata keys the module owns. They get a section of
     * their own in the graph editor's settings (see editorSection()), and
     * validation problems at them are shown there.
     *
     * @return array<int, string>
     */
    public function metadataKeys(): array;

    /**
     * The settings section in the graph editor: the name of a Vue component
     * the project registers with Statamic.component(), plus an icon. Null for
     * no section. The component gets the props `metadata`, `setMeta(key,
     * value)`, `places` and `workflow`.
     *
     * @return array{component: string, icon?: string}|null
     */
    public function editorSection(): ?array;

    /**
     * Problems with the module's part of a definition, checked on every save:
     * `['metadata.<key>' => 'message', …]`. Empty when all is well.
     *
     * @param  array<string, mixed>  $definition  the whole workflow YAML
     * @return array<string, string>
     */
    public function validate(array $definition): array;
}
