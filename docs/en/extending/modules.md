# Custom modules

🇩🇪 [Deutsch](../../de/extending/modules.md)

A module bundles a project's own logic into one feature, the way localization and plain language sit on top of the addon's core. It can bring:

- **actions** for transitions and places, with handler, guard and fields
- **mail types** and **detail views**
- **workflow settings** with a section of their own in the graph editor
- **checks** that run whenever a workflow is saved
- anything else it needs from Laravel (listeners, routes, schedules), in `boot()`

Nothing in the addon changes for it. Every project can have modules of its own this way.

## Create one

```bash
php artisan workflows:make-module press --label="Press office"
```

| File | Content |
| --- | --- |
| `app/Workflows/Modules/PressModule.php` | The module, with an example action, an editor section and a check |
| `app/Workflows/Modules/PressAction.php` | The example action's handler |
| `resources/js/workflows/PressSettings.vue` | Its section in the workflow settings |
| `resources/js/cp.js` | Registers the section: `Statamic.component('PressSettings', …)` |
| `config/workflows.php → modules` | `'press' => \App\Workflows\Modules\PressModule::class` |

Whatever the command cannot write (no `cp.js`, no published config) it prints. Then build the CP assets. How to load the CP script is described under [Custom views](views.md#load-the-cp-script).

## Structure

A module extends `TakepartMedia\Workflows\Modules\Module`. The base class answers every method with "nothing"; override only what your module brings:

| Method | Returns |
| --- | --- |
| `label()` | Name in the editor |
| `boot()` | Runs once when the addon boots: `Event::listen(...)`, `Statamic::pushCpRoutes(...)`, schedules |
| `actions()` | Actions in the shape of `config/workflows.php → actions` (see [Custom action types](actions.md)) |
| `mailTypes()` | Mail types in the shape of `mail_types` (see [Custom mail types](mail-types.md)) |
| `views()` | Detail views in the shape of `views` (see [Custom views](views.md)) |
| `metadataKeys()` | The workflow metadata keys the module owns. Problems at them show in its section. |
| `editorSection()` | `['component' => 'PressSettings', 'icon' => 'puzzle']` or `null` |
| `validate(array $definition)` | Problems as `['metadata.press' => 'message']`, empty when all is well |

When the project config declares the same handle as a module, the config wins.

## The editor section

The Vue component gets from the graph editor:

| Prop | Content |
| --- | --- |
| `metadata` | The workflow's metadata |
| `setMeta(key, value)` | Changes a key. `null` removes it. |
| `places` | The place handles |
| `workflow` | The workflow's handle |

A module is best off keeping everything under **one** key (`metadata.press`) and checking it in `validate()`. It is saved with the workflow in its YAML.

## The logic at runtime

- **On a transition:** the action's handler (`Contracts\WorkflowAction::handle(ActionContext)`) runs after the step is written.
- **Before a transition:** a guard (`Contracts\TransitionGuard::check(ActionContext)`) can block it with a reason. The button then shows the reason as a tooltip.
- **In the transaction:** the `TransitionApplying` and `TransitionApplied` events (see [Eloquent models as subjects](eloquent-subjects.md)).
- **The module's settings** are read with `app(DefinitionLoader::class)->raw($workflow)['metadata']['press'] ?? []`.
