# Eigene Ansichten

🇬🇧 [English](../../en/extending/views.md)

Jeder Workflow wählt im Graph-Editor unter **Einstellungen › Allgemein**, welche Ansichten er hat (`metadata.views` in der YAML):

| Einstellung | Werte | Standard |
| --- | --- | --- |
| Detailansicht (`detail`) | `default` (Workflow-Übersicht), `translation` (Quelle und Ziel, nur Lokalisierungs-Workflows), `none` oder eine eigene Ansicht | `default`, bei Lokalisierungs-Workflows `translation` |
| Listen-Seite (`queue`) | `default`, `none` oder eine eigene Listen-Seite (`true`/`false` gehen auch) | `default` |
| In Dashboard-Widgets (`widgets`) | `true` / `false` | `true` |

Ohne Detailansicht führen alle Links aus Mails, Widgets und Listen direkt in den Eintrags-Editor. Ein Link auf einen Kommentar (`?comment=…`) öffnet dort das Kommentar-Panel bei diesem Thread. Ohne Listen-Seite leitet `/cp/workflows/<slug>` aufs Dashboard um.

## Eine eigene Detailansicht anlegen

```bash
php artisan workflows:make-view press --label="Pressemitteilung"
```

Der Befehl legt an:

| Datei | Inhalt |
| --- | --- |
| `resources/js/workflows/PressWorkflowView.vue` | Die Seite: Kopf mit Status und Transition-Buttons, Fortschritt, Inhalt, Verlauf. Ein Ausgangspunkt, den du frei umbaust. |
| `app/Workflows/Views/PressView.php` | Eine Klasse mit `props()` für zusätzliche Daten der Seite. |
| `resources/js/cp.js` | Registriert die Seite: `Statamic.$inertia.register('PressWorkflowView', …)`. Fehlt die Datei, gibt der Befehl die Zeilen aus. |
| `config/workflows.php → views` | Trägt die Ansicht ein. Ist die Config nicht veröffentlicht, gibt der Befehl den Eintrag aus. |

Mit `--workflow=postmanager` (mehrfach möglich) wird die Ansicht nur diesen Workflows angeboten. `--force` überschreibt vorhandene Dateien.

Danach die CP-Assets bauen (`npm run build`) und im Graph-Editor die Ansicht auswählen.

### CP-Skript einbinden

Statamic lädt das CP-Skript eines Projekts über Vite. Hast du noch keins, richte es ein, zum Beispiel in einem Service Provider:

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

Die Vite-Konfiguration dafür (Vue als `window.Vue`, die Aliase `@statamic/cms/ui` und `@statamic/cms/inertia`) beschreibt die Statamic-Doku unter „Control Panel → Vite“.

## Eine eigene Listen-Seite

```bash
php artisan workflows:make-view press --type=queue --label="Presseliste"
```

Legt `resources/js/workflows/PressWorkflowListView.vue` und `app/Workflows/Views/PressListView.php` (`Contracts\QueueView`) an, registriert die Seite in `cp.js` und trägt sie mit `'type' => 'queue'` unter `views` ein. Im Graph-Editor wählst du sie unter **Listen-Seite**. Die Vorlage setzt deinen eigenen Teil über die unveränderte Beitragsliste des Addons (`pages.Queue` mit allen Basis-Props); beides kannst du ersetzen.

Basis-Props der Listen-Seite sind die der eingebauten Seite: `workflow`, `workflowName`, `listingHeading`, `listingUrl`, `columns`, `myColumns`, `filters`, `collections`, `creates`, `stateColors`, `stateLabels`, dazu `view`. `QueueView::props(QueueViewContext $context)` ergänzt eigene Daten; `$context` enthält `workflow`, `definition`, `props`, `request` und `user`.

`metadata.views.queue` nimmt `true`/`false` weiterhin an: `true` ist `default`, `false` ist `none`.

## Eigene Dashboard-Widgets

```bash
php artisan workflows:make-widget press_queue --label="Presse"
```

Legt `app/Widgets/PressQueueWidget.php` und `resources/js/workflows/PressQueueWidget.vue` an und registriert die Komponente in `cp.js`. Die Klasse erweitert `TakepartMedia\Workflows\Widgets\WorkflowWidget` und bekommt damit die Zeilen der eingebauten Karten für den angemeldeten Nutzer: `assignedToMe()`, `createdByMe()`, `watchedByMe()`. Sie sind schon auf die `workflows` des Widgets und auf die Workflows gefiltert, die in Widgets erscheinen. Die Karte zeigt sie mit `PersonalWidgetRow` und `WidgetPagination`. Aufs Dashboard kommt das Widget in `config/statamic/cp.php → widgets`:

```php
['type' => 'press_queue', 'width' => 50, 'limit' => 7, 'workflows' => ['postmanager']],
```

## Die Config

```php
'views' => [
    'press' => [
        'label' => 'Pressemitteilung',                      // Text oder Sprachschlüssel
        'component' => 'PressWorkflowView',                 // Inertia-Name aus cp.js
        'class' => \App\Workflows\Views\PressView::class,  // optional
        'workflows' => ['postmanager'],                     // optional
    ],
],
```

Ein Eintrag ohne `component` wird ignoriert, ebenso ein Handle, der `default`, `translation` oder `none` überschreiben würde. Der Writer lehnt eine Detailansicht ab, die der Workflow nicht wählen darf.

## Die Daten der Seite

Jede Detailansicht bekommt dieselben **Basis-Props** wie die Workflow-Übersicht:

| Prop | Inhalt |
| --- | --- |
| `instance` | `id`, `type` (Workflow), `subject` (`title`, `site`, `cp_url`, `preview_url` …), `current_state`, `entered_at`, `assignees`, `assignee` |
| `actions`, `applyUrls` | Die möglichen Transitionen und ihre URLs. `canApplyDirectly(action)` sagt, ob ein Klick reicht oder ein Dialog nötig ist (manuelle Zuweisung, Site-Auswahl). |
| `steps`, `progressOrientation`, `places` | Fortschrittsleiste und Places |
| `content` | Die Inhaltsblöcke des Eintrags (für `ContentBlocks`) |
| `comments`, `commentUrl`, `commentReadUrl`, `comment*UrlTemplate`, `currentUser`, `mentionableUsers` | Alles für `useComments()` |
| `canViewHistory`, `history`, `historyDiffUrlTemplate` | Der Verlauf |
| `watching`, `watchUrl`, `assigneeUrl`, `assignableUsers`, `canAssign`, `canSetState`, `stateUrl`, `statusUrl` | Beobachten, Zuweisen, Status setzen |
| `stateColors`, `stateLabels` | Farben und Namen der Places |
| `view` | Der Handle der Ansicht |

Was `props()` deiner Klasse zurückgibt, kommt obendrauf:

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

`$context` enthält `subject` (Eintrag oder Model), `workflow`, `definition` (die YAML), `state`, `props` (die Basis-Props), `request` und `user`. `props()` läuft bei jedem Seitenaufruf und darf nichts schreiben.

## Bausteine

Das Addon stellt seine Bausteine unter `Statamic.$workflows` bereit, damit eine eigene Seite nichts nachbauen muss:

| Name | Was |
| --- | --- |
| `components.WorkflowProgress` | Fortschrittsleiste (`steps`, `orientation`) |
| `components.ContentBlocks` | Inhaltsblöcke (`blocks`; mit `commentable` und den Funktionen aus `useComments()` kommentierbar) |
| `components.CommentsMargin`, `components.CommentsPopover` | Kommentarspalte und Popover (`comments` = Rückgabe von `useComments()`) |
| `components.WorkflowHistory` | Verlauf (`history`, `historyDiffUrlTemplate`) |
| `components.PersonalWidgetRow`, `components.WidgetPagination` | Eine Zeile der Dashboard-Karten und ihr Seitenwechsel |
| `pages.Instance`, `pages.Queue` | Die komplette Standard-Übersicht bzw. Beitragsliste, um sie einzubetten |
| `useClientPagination(items, perPage)` | Seitenweise Anzeige einer Liste: `page`, `pageItems`, `meta` |
| `useComments(options)` | Zustand und API der Kommentare, wie auf der Übersicht |
| `states.humanize`, `states.stateColor`, `states.registerStateColors`, `states.registerStateLabels` | Namen und Farben der Places |
| `applyTransition({ action, url, axios })`, `canApplyDirectly(action)` | Eine Transition ausführen |

Was nicht in dieser Liste steht, ist intern und kann sich ändern.
