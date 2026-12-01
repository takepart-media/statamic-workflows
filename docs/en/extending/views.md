# Custom views

🇩🇪 [Deutsch](../../de/extending/views.md)

Each workflow picks its views in the graph editor under **Settings › General** (`metadata.views` in the YAML):

| Setting | Values | Default |
| --- | --- | --- |
| Detail view (`detail`) | `default` (workflow summary), `translation` (source and target, localization workflows only), `none` or a view of your own | `default`, `translation` for localization workflows |
| Listing page (`queue`) | `default`, `none` or a listing page of your own (`true`/`false` work too) | `default` |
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

## A listing page of your own

```bash
php artisan workflows:make-view press --type=queue --label="Press list"
```

Creates `resources/js/workflows/PressWorkflowListView.vue` and `app/Workflows/Views/PressListView.php` (`Contracts\QueueView`), registers the page in `cp.js` and declares it with `'type' => 'queue'` under `views`. Pick it in the graph editor under **Listing page**. The template puts your own part above the addon's unchanged post listing (`pages.Queue` with every base prop); replace either.

The listing page's base props are those of the built-in page: `workflow`, `workflowName`, `listingHeading`, `listingUrl`, `columns`, `myColumns`, `filters`, `collections`, `creates`, `stateColors`, `stateLabels`, plus `view`. `QueueView::props(QueueViewContext $context)` adds your own data; `$context` holds `workflow`, `definition`, `props`, `request` and `user`.

`metadata.views.queue` still takes `true`/`false`: `true` is `default`, `false` is `none`.

## Dashboard widgets of your own

```bash
php artisan workflows:make-widget press_queue --label="Press"
```

Creates `app/Widgets/PressQueueWidget.php` and `resources/js/workflows/PressQueueWidget.vue` and registers the component in `cp.js`. The class extends `TakepartMedia\Workflows\Widgets\WorkflowWidget` and so gets the rows of the built-in cards for the signed-in user: `assignedToMe()`, `createdByMe()`, `watchedByMe()`. They are already filtered to the widget's `workflows` and to the workflows that show up in widgets. The card renders them with `PersonalWidgetRow` and `WidgetPagination`. Put the widget on the dashboard in `config/statamic/cp.php → widgets`:

```php
['type' => 'press_queue', 'width' => 50, 'limit' => 7, 'workflows' => ['postmanager']],
```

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
| `components.PersonalWidgetRow`, `components.WidgetPagination` | A row of the dashboard cards and its pager |
| `pages.Instance`, `pages.Queue` | The whole default summary or post listing, to embed it |
| `useClientPagination(items, perPage)` | Paging through a list: `page`, `pageItems`, `meta` |
| `useComments(options)` | State and API of the comments, as on the summary |
| `states.humanize`, `states.stateColor`, `states.registerStateColors`, `states.registerStateLabels` | Names and colours of the places |
| `applyTransition({ action, url, axios })`, `canApplyDirectly(action)` | Run a transition |

Anything not in this list is internal and may change.
