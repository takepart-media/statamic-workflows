# Eigene Module

🇬🇧 [English](../../en/extending/modules.md)

Ein Modul bündelt die eigene Logik eines Projekts zu einem Feature, so wie Lokalisierung und Leichte Sprache auf dem Kern des Addons aufsetzen. Es kann mitbringen:

- **Aktionen** für Transitionen und Places, mit Handler, Guard und Feldern
- **Mail-Typen** und **Detailansichten**
- **Workflow-Einstellungen** mit einem eigenen Abschnitt im Graph-Editor
- **Prüfregeln**, die beim Speichern eines Workflows laufen
- alles andere, was es von Laravel braucht (Listener, Routen, Zeitpläne), in `boot()`

Am Addon änderst du dafür nichts. Jedes Projekt kann so eigene Module haben.

## Anlegen

```bash
php artisan workflows:make-module press --label="Pressestelle"
```

| Datei | Inhalt |
| --- | --- |
| `app/Workflows/Modules/PressModule.php` | Das Modul, mit einer Beispielaktion, einem Editor-Abschnitt und einer Prüfregel |
| `app/Workflows/Modules/PressAction.php` | Der Handler der Beispielaktion |
| `resources/js/workflows/PressSettings.vue` | Der Abschnitt in den Workflow-Einstellungen |
| `resources/js/cp.js` | Registriert den Abschnitt: `Statamic.component('PressSettings', …)` |
| `config/workflows.php → modules` | `'press' => \App\Workflows\Modules\PressModule::class` |

Was der Befehl nicht schreiben kann (keine `cp.js`, keine veröffentlichte Config), gibt er aus. Danach die CP-Assets bauen. Wie das CP-Skript eingebunden wird, steht unter [Eigene Ansichten](views.md#cp-skript-einbinden).

## Aufbau

Ein Modul erweitert `TakepartMedia\Workflows\Modules\Module`. Die Basisklasse beantwortet jede Methode mit „nichts“, du überschreibst nur, was dein Modul mitbringt:

| Methode | Rückgabe |
| --- | --- |
| `label()` | Name im Editor |
| `boot()` | Läuft einmal beim Start des Addons: `Event::listen(...)`, `Statamic::pushCpRoutes(...)`, Zeitpläne |
| `actions()` | Aktionen in der Form von `config/workflows.php → actions` (siehe [Eigene Action-Typen](actions.md)) |
| `mailTypes()` | Mail-Typen in der Form von `mail_types` (siehe [Eigene Mail-Typen](mail-types.md)) |
| `views()` | Detailansichten in der Form von `views` (siehe [Eigene Ansichten](views.md)) |
| `metadataKeys()` | Die Metadaten-Schlüssel des Workflows, die dem Modul gehören. Fehler daran erscheinen in seinem Abschnitt. |
| `editorSection()` | `['component' => 'PressSettings', 'icon' => 'puzzle']` oder `null` |
| `validate(array $definition)` | Probleme als `['metadata.press' => 'Meldung']`, leer wenn alles passt |

Deklariert die Projekt-Config denselben Handle wie ein Modul, gewinnt die Config.

## Der Editor-Abschnitt

Die Vue-Komponente bekommt vom Graph-Editor:

| Prop | Inhalt |
| --- | --- |
| `metadata` | Die Metadaten des Workflows |
| `setMeta(key, value)` | Ändert einen Schlüssel. `null` entfernt ihn. |
| `places` | Die Place-Handles |
| `workflow` | Der Handle des Workflows |

Am besten legt ein Modul alles unter **einem** Schlüssel ab (`metadata.press`) und prüft es in `validate()`. Gespeichert wird es mit dem Workflow in dessen YAML.

## Die eigene Logik zur Laufzeit

- **Bei einer Transition:** Der Handler der Aktion (`Contracts\WorkflowAction::handle(ActionContext)`) läuft, nachdem der Schritt geschrieben ist.
- **Vor einer Transition:** Ein Guard (`Contracts\TransitionGuard::check(ActionContext)`) kann sie mit einer Begründung sperren. Der Button zeigt die Begründung dann als Tooltip.
- **In der Transaktion:** Die Events `TransitionApplying` und `TransitionApplied` (siehe [Eloquent-Models als Subjekte](eloquent-subjects.md#in-der-transaktion-reagieren-events)).
- **Die Einstellungen des Moduls** liest du mit `app(DefinitionLoader::class)->raw($workflow)['metadata']['press'] ?? []`.
