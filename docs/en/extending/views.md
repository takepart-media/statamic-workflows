# Custom views

🇩🇪 [Deutsch](../../de/extending/views.md)

Each workflow picks its views in the graph editor under **Settings › General** (`metadata.views` in the YAML):

| Setting | Values | Default |
| --- | --- | --- |
| Detail view (`detail`) | `default` (workflow summary), `translation` (source and target, localization workflows only), `none` or a view of your own | `default`, `translation` for localization workflows |
| Listing page (`queue`) | `true` / `false` | `true` |
| In dashboard widgets (`widgets`) | `true` / `false` | `true` |

Without a detail view, every link from mails, widgets and listings goes straight to the entry editor. A link to a comment (`?comment=…`) opens the comment panel there at that thread. Without a listing page, `/cp/workflows/<slug>` redirects to the dashboard.

## Create a detail view of your own

```bash
php artisan workflows:make-view press --label="Press release"
```

The command creates:

| File | Content |
| --- | --- |
| `resources/js/workflows/PressWorkflowView.vue` | The page: header with state and transition buttons, progress, content, history. A starting point to rebuild as you like. |
| `app/Workflows/Views/PressView.php` | A class with `props()` for extra data on the page. |
| `resources/js/cp.js` | Registers the page: `Statamic.$inertia.register('PressWorkflowView', …)`. Without the file, the command prints the lines. |
| `config/workflows.php → views` | Declares the view. Without a published config, the command prints the entry. |

`--workflow=postmanager` (repeatable) offers the view to those workflows only. `--force` overwrites existing files.

Then build the CP assets (`npm run build`) and pick the view in the graph editor.

### Load the CP script

Statamic loads a project's CP script through Vite. If you have none yet, set it up, for example in a service provider:

```php
use Statamic\Statamic;

public function boot(): void
{
    Statamic::vite('app', [
        'input' => ['resources/js/cp.js'],
        'publicDirectory' => 'public',
    ]);
}
```

The Vite config for it (Vue as `window.Vue`, the `@statamic/cms/ui` and `@statamic/cms/inertia` aliases) is described in the Statamic docs under "Control Panel → Vite".

## The config

```php
'views' => [
    'press' => [
        'label' => 'Press release',                         // text or a translation key
        'component' => 'PressWorkflowView',                 // Inertia name from cp.js
        'class' => \App\Workflows\Views\PressView::class,  // optional
        'workflows' => ['postmanager'],                     // optional
    ],
],
```

An entry without `component` is ignored, as is a handle that would shadow `default`, `translation` or `none`. The writer rejects a detail view the workflow may not pick.

## The page's data

Every detail view gets the same **base props** as the workflow summary:

| Prop | Content |
| --- | --- |
| `instance` | `id`, `type` (workflow), `subject` (`title`, `site`, `cp_url`, `preview_url` …), `current_state`, `entered_at`, `assignees`, `assignee` |
| `actions`, `applyUrls` | The possible transitions and their URLs. `canApplyDirectly(action)` says whether a click is enough or a dialog is needed (manual assignment, site pick). |
| `steps`, `progressOrientation`, `places` | Progress bar and places |
| `content` | The entry's content blocks (for `ContentBlocks`) |
| `comments`, `commentUrl`, `commentReadUrl`, `comment*UrlTemplate`, `currentUser`, `mentionableUsers` | Everything `useComments()` needs |
| `canViewHistory`, `history`, `historyDiffUrlTemplate` | The history |
| `watching`, `watchUrl`, `assigneeUrl`, `assignableUsers`, `canAssign`, `canSetState`, `stateUrl`, `statusUrl` | Watching, assigning, setting the state |
| `stateColors`, `stateLabels` | Colours and names of the places |
| `view` | The view's handle |

Whatever your class's `props()` returns is added on top:

```php
class PressView implements InstanceView
{
    public function props(InstanceViewContext $context): array
    {
        return [
            'channel' => $context->subject->value('channel'),
        ];
    }
}
```

`$context` holds `subject` (entry or model), `workflow`, `definition` (the YAML), `state`, `props` (the base props), `request` and `user`. `props()` runs on every page load and may not write anything.

## Building blocks

The addon provides its building blocks under `Statamic.$workflows`, so a page of your own needs to rebuild nothing:

| Name | What |
| --- | --- |
| `components.WorkflowProgress` | Progress bar (`steps`, `orientation`) |
| `components.ContentBlocks` | Content blocks (`blocks`; commentable with `commentable` and the functions from `useComments()`) |
| `components.CommentsMargin`, `components.CommentsPopover` | Comment margin and popover (`comments` = what `useComments()` returns) |
| `components.WorkflowHistory` | History (`history`, `historyDiffUrlTemplate`) |
| `pages.Instance` | The whole default summary, to embed it |
| `useComments(options)` | State and API of the comments, as on the summary |
| `states.humanize`, `states.stateColor`, `states.registerStateColors`, `states.registerStateLabels` | Names and colours of the places |
| `applyTransition({ action, url, axios })`, `canApplyDirectly(action)` | Run a transition |

Anything not in this list is internal and may change.
