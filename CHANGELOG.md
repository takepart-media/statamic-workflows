# Changelog

All notable changes to this addon. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.5.2] - 2026-12-11

### Added

- **Clear watchlists.** Super admins can empty every user's watchlist from
  **Settings > Workflows**: "Clear watchlists" per workflow (row action) or
  "Clear all watchlists" in the header for every workflow, including watches
  left behind by deleted workflows. Both ask for confirmation, since it cannot
  be undone. New command `workflows:clear-watches [--workflow=] [--force]`
  does the same from the CLI.
- **Assign single users.** `user_assignment` (and SLA `by: criteria`) gains
  the built-in criterion `user`: `{ field: user, operator: is|is_not, value:
  <user id> }`. Several people go under `match: any`; `is_not` leaves one out
  of a group. The editor offers a searchable user list. Unknown or empty user
  IDs are refused by the writer and flagged live in the editor.

### Changed

- **Four-eyes principle per transition.** `four_eyes` moved from the
  workflow settings to the transitions (`transitions.<handle>.metadata.four_eyes`,
  in the editor under the transition's Permission tab). Each block names its
  source steps (`source`, required): whoever last ran one of them is never
  offered by this transition's `user_assignment`. It requires a
  `user_assignment` action. An existing workflow-wide block still applies to
  every transition with a `user_assignment` (excluding whoever ran the latest
  manual transition); the editor moves it onto those transitions without a
  source, which has to be picked before saving. The writer no longer accepts
  it at workflow level.

## [1.5.1] - 2026-12-03

### Added

- **Assignment history.** Every change of a post's assignees is logged as an
  `assignees_changed` event in `workflow_events` — who was added, who was
  removed, the resulting set and who made the change (System for the SLA
  scheduler). The History shows it as its own row with "Assigned" and
  "Removed". This covers the assignee drawer, transitions, new posts,
  localizations and the SLA take-over. Changes before this release are not
  recorded.

## [1.5.0] - 2026-12-01

### Added

- **Optional modules.** `config/workflows.php → modules` switches
  `localization` and `plain_language` off for a slim setup. A workflow that
  needs a switched-off module is not loaded; the settings list it as "Module
  disabled", and the module's templates, action types, mail type, commands,
  schedule, routes and dashboard card go away. Both default to on.
- **Views per workflow.** `metadata.views` picks the detail page (`default`,
  `translation`, `none` or a project view from `config/workflows.php → views`)
  and switches the listing page (`queue`) and the dashboard widgets
  (`widgets`) per workflow; all three are in the graph editor under General.
  Without a detail page, instance links lead to the entry editor and a
  `?comment=` opens the comment panel there. A project view gets the base
  props of the summary plus whatever its `Contracts\InstanceView` adds.
- **`php artisan workflows:make-view`** scaffolds a project's own detail view:
  the Vue page, the props class, the registration in `resources/js/cp.js` and
  the declaration in `config/workflows.php`. The addon's building blocks
  (progress, content blocks, comments, history, `applyTransition`) are
  available to it under `Statamic.$workflows`. See
  `docs/en/extending/views.md`.
- **Project modules.** A class implementing `Contracts\WorkflowModule`
  (base: `Modules\Module`) in `config/workflows.php → modules` brings its own
  actions, mail types, detail views, checks on save and a settings section in
  the graph editor, and boots whatever else it needs.
  `php artisan workflows:make-module` scaffolds one. See
  `docs/en/extending/modules.md`.
- **Listing pages and widgets of your own.** `metadata.views.queue` also
  takes a project listing page (`'type' => 'queue'` under `views`,
  `Contracts\QueueView` for extra props; `workflows:make-view --type=queue`).
  `Widgets\WorkflowWidget` gives a project widget the rows of the built-in
  cards, and `workflows:make-widget` scaffolds one.
- **Models without Runway.** A `Contracts\SubjectProvider` (base:
  `Subjects\ModelProvider`) in `config/workflows.php → subjects` makes any
  Eloquent model a workflow subject; a workflow lists it under `models:`.
  Ids read `model::<handle>::<key>`, and the provider decides title, edit URL
  and who may see and edit it.

## [1.4.0] - 2026-12-01

### Added

- **Comments in the entry editor.** A comment button next to the workflow
  buttons in Statamic's entry editor shows how many comments the open threads
  hold, with a dot while some are unread, and opens them in a panel: reply,
  edit, delete, resolve and reopen with the same rights as in the summary,
  plus general comments. "View in the text" leads to the summary at the
  selected thread. Loaded from the new `GET workflows/api/instances/{id}/comments`.
- **Comment marks in Bard fields.** The editor marks which passages have open
  comments: a bar beside a text run, a frame around a set, the quoted text of
  a comment on a selection, and a counter that opens the thread. Display only,
  never saved; the marks follow the text while you write.
- **Commenting from the editor.** A "Comment" button in the Bard toolbar
  comments on the passage at the cursor or on the selected text, and a "+" on
  a set comments on the set. A hint warns when the passage has unsaved
  changes; brand-new passages can be commented on after saving.

## [1.3.0] - 2026-11-25

### Added

- **SLA assignment by criteria.** A stage's `<stage>_assign` can be
  `by: criteria`: the assignment criteria of the `user_assignment` action,
  asked for the ageing entry, with an optional `fallback` audience for an
  entry they select nobody for. In the workflow editor's SLA section as
  "By criteria".
- **`user_field: ':id'` in assignment criteria.** A criterion can compare
  the user's own ID with an entry field, which selects whoever a `users` field
  on the entry names. No field on the User blueprint is needed.
- `AssignmentCriteria::flush()` resets the cached registry and blueprint
  fields for long-running processes that change blueprints.

## [1.2.0] - 2026-11-25

### Added

- **Introduction as a workflow setting for plain language.** A plain-language
  workflow can name the content field its posts open with ("Introduction",
  `metadata.plain_language_intro_field`). That section is wrapped in
  `<div class="intro">` and the request sends `generate_intro: true`, so the
  service writes the introduction itself. It has to be one of the picked
  content fields; empty falls back to `content_fields.intro` in the config.
- **"Content updated" can be kept by hand.** New config block
  `content_timestamp`: `auto => false` stops the addon from stamping
  `content_updated_at` on approval and on publishing a working copy, and
  `permission => true` registers the permission `edit content updated date`
  so chosen roles may edit the field, not only super admins. Defaults keep the
  previous behaviour.

### Changed

- **The intro wrapper is always `<div class="intro">`.** It used to carry the
  intro field's handle as its class, which the service only recognised when the
  field happened to be called `intro`. Answers to jobs sent the old way are
  still unwrapped.

## [1.1.0] - 2026-11-24

### Added

- **Eloquent models as workflow subjects.** A workflow lists Runway resource
  handles under `runway:` next to `collections:`. The subject id is Runway's
  reference (`runway::<resource>::<key>`), so no table changes. State,
  assignees, comments, history, mails, widgets and the `workflow_actions`
  field work for models; site versions, translation, preview, revisions and
  content ageing stay entry-only. See `docs/en/extending/eloquent-subjects.md`.
- **`metadata.state_attribute`** mirrors the place into a model attribute in
  the same transaction as the state row.
- **`workflows.connection`** shares an app connection (e.g. `mysql`) instead of
  the dedicated SQLite database, so workflow rows and the project's models
  commit together.
- **Transition guards** (`actions.<handle>.guard`, `Contracts\TransitionGuard`)
  veto a step before anything is written — in the UI and in
  `WorkflowTransitioner::apply()` for every caller.
- **Events** `TransitionApplying` (before the state is written) and
  `TransitionApplied` (after it), both inside the transaction — a listener that
  throws rolls the step back — and `AssigneesChanged`.

### Changed

- A transition now writes state, assignees and history in one database
  transaction with a row lock on the state, so two simultaneous clicks cannot
  both apply.
- `workflow_comment_reads` uses shorter `workflow` and `passage_ref` columns so
  its unique index fits MySQL/InnoDB.

## [1.0.3] - 2026-11-05

### Changed

- **Account reminder opens the entry after activation.** The activation link
  in the reminder mail now carries Statamic's `redirect` parameter, so after
  setting a password the person lands on the entry's workflow page in the CP
  instead of the site's home page. Statamic's own CP invitation is unchanged.

### Fixed

- **Account reminder sent while the activation link was still valid.** With
  Statamic's file-based users the activation token lives in a YAML file, not
  in a database table, so the check never found it and every transition sent
  a new reminder (invalidating the invitation link). The check now asks the
  password broker's own token repository.

## [1.0.2] - 2026-11-04

### Changed

- **One "New post" button.** The "All posts" widget shows a single "New post"
  button instead of one per workflow. Its dialog asks for the title and then
  the workflow, as a single select limited to the workflows the user may
  create in. It preselects the workflow the widget is switched to, or the
  first one when that is not possible (e.g. under "All"). With only one workflow on offer (and
  always on a manager page) the select is read-only.

## [1.0.1] - 2026-11-04

Superseded by 1.0.2. Use 1.0.2 instead.

## [1.0.0] - 2026-11-03

First release on Packagist.

### Added

- **Documentation** in English ([`docs/en`](docs/en/README.md)) and German
  ([`docs/de`](docs/de/README.md)): installation, configuration, defining
  workflows, the editor, daily use, notifications, translation, content ageing,
  permissions, commands, troubleshooting and one page per extension point.
- **Automatic "Activate account" reminder**: after every transition, assignees
  who have not yet activated their account get an email with a fresh
  activation link. They are reminded again only once the last link has
  expired. The email states the exact validity period. Settings:
  `workflows.account_reminder.enabled` and
  `workflows.account_reminder.expire_hours` (hours; defaults to Statamic's
  duration).
- **"Revisions" setting** in the workflow editor (Collections): turns
  revisions on or off for all collections of the workflow and writes this to
  the collections on save. Includes a note that Statamic Pro is required, and
  a warning if Pro is missing or revisions are disabled globally.
- **"May publish revisions" setting** (rows of kind and entries, e.g. group X
  and users Y, Z): while a working copy exists, only super admins and this
  selection may publish it.
- **"Show QA notes" setting** in the plain-language workflow
  (`metadata.qs_notes_visible`, `metadata.qs_notes_audience`): hides the QA
  report for everyone or shows it only to super admins and a selection of
  groups, roles or users.
- **"Only assignees may edit" setting** (`metadata.assignees_only_edit`,
  Settings › Permissions): entries in the workflow's collections can only be
  edited by their current assignees; everyone else sees them read-only. Super
  admins and a configurable exemption (`edit_exempt`, groups, roles or users)
  can always edit.
- **"May mark comments as done" and "May delete comments" settings**
  (`metadata.comment_resolvers`, `metadata.comment_deleters`, Settings ›
  Permissions; rows of kind and entries). Super admins always may, and anyone
  may delete their own comments. Without a setting, the previous rule applies.
- **Four-eyes principle** (`metadata.four_eyes`, Settings › Permissions): on
  the next transition an entry never goes back to the person who last passed
  it on, neither manually nor automatically. If no one else is left, the
  picker opens with its own target audience (groups, roles or people) and a
  note.
- **"Published" mail** (`mail_type: published`) for the `mail` action: sent to
  everyone watching the entry, not to the assignees. Mail types can declare
  `recipients: watchers` for this.
- **Comment counts in the dashboard widgets** "My queue", "My posts" and
  "Watched": open comments in grey, unread ones as `+N` in amber — as in the
  listings.
- **"Assignee" and "Author" filters** in the workflow overview and on the
  manager page: show only entries where the person is assignee or author in
  any localization.
- **"Waiting longer than" filter** (3 / 7 / 14 / 30 days) in the workflow
  overview and on the manager page: entries with a localization that has been
  in its current state for longer than that. States without an outgoing
  transition (e.g. "Published") do not count as waiting.
- **Graph editor** for workflows under Settings › Workflows › `<Workflow>`:
  places and transitions as nodes, editing in side panels, undo/redo, keyboard
  shortcuts, live validation, versioned saving with backups, deferred deletion
  of places with migration. Replaces the former form editor. "Create workflow"
  (empty, from template, as copy) in the CP and via `workflows:make`. (See
  [docs/en/README.md](docs/en/README.md).)
- **Content fields per workflow** (`metadata.content_fields`): ordered list of
  the top-level fields read by the summary, comments and plain language. If
  unset, auto-detection (`content_fields.intro`/`body` from the config,
  otherwise the first Bard/Markdown/Replicator field). Validation in the
  writer (`writer_content_field*`), linter warnings
  (`lint_content_field_partial`, `lint_content_field_auto_none`). Selection in
  the editor (Settings › "Content") and in the create modal. (See
  [docs/en/README.md](docs/en/README.md).)
- **Generic content summary** (`ContentWalker`): reads any structure of the
  content fields (Replicator, Grid, Group, Bard sets, nested arbitrarily)
  without project-specific set mapping. Rendered as reading flow; for super
  admins, handle/UUID chips behind "Technical details". (See
  [docs/en/README.md](docs/en/README.md).)
- **Plain language per text leaf**: each piece of prose in the content fields
  is sent to the service individually marked (`<section data-wf-leaf>`) and
  written back strictly — missing or unknown sections discard the response,
  and the retry resubmits. New option `metadata.plain_language_skip_fields`.
  Diagnostics via `workflows:plain-language-poll --dry-run` / `--diff`. (See
  [docs/en/README.md](docs/en/README.md).)
- **Mail hint in the assignee picker**: on manual assignment, each person
  shows "Gets an email" if the step sends them a notification. Decided by the
  same rules as delivery (`WorkflowNotifier::stepMail()` / `reaches()`). (See
  [docs/en/README.md](docs/en/README.md).)
- **Mail toggle in the assignee picker**: "Send email notification", on by
  default. Off = the step hands over without mail (`notify: false` →
  `WorkflowTransitioner::apply(notify: false)`). (See
  [docs/en/README.md](docs/en/README.md).)
- **Prevent self-assignment** (`metadata.self_assignment`): the clicking
  person is omitted from the manual picker. If an assignment would only return
  the entry to them, the picker opens instead with a configurable target
  audience (group, role or person, excluding the clicking user), topped by a
  customizable note. Configurable in the graph editor under Settings ›
  Permissions. (See [docs/en/README.md](docs/en/README.md).)
- **Assigning means watching**: anyone newly assigned to an entry
  automatically watches it (`WorkflowAssigneeStore::set()`). Deliberately
  unwatching is respected. Not watching is now shown as a crossed-out
  bookmark. (See [docs/en/README.md](docs/en/README.md).)
- **PHP test suite** (Pest + Orchestra Testbench, in-memory DB, temporary
  Stache): `vendor/bin/pest` or `composer test`. (See
  [docs/en/README.md](docs/en/README.md).)

### Changed

- **The plain-language service's QA report no longer appears in the comment
  thread**, only behind the "QA notes" button. It is still stored as a
  comment.
- **Comments like in Word:** select text → a comment icon appears, the
  comment is anchored to exactly that passage, which is highlighted in the
  text. Comments sit in a margin column next to the content, level with their
  passage, instead of in a drawer. Replies, resolving, mentions and mails work
  as before.
- When the comment column is hidden, a passage's comment button (or a click on
  highlighted text) opens its comments in a **popover**; "Show comments" still
  shows all of them in the column.
- Translation / plain language: when the source is shown alongside, there is
  no comment column — comments (including on selected text) always open in a
  popover there. If the source is hidden via setting, the page behaves like
  regular entries.
- Sets are highlighted on hover and the comment button only appears then; a
  set with a comment on the whole set has a light yellow background.
- Overview: the date after the status badge now reads "since …".
- Plain language now sends only the **content fields and the title**; other
  fields are no longer included.
- Comment hashes are computed over the new block format.
- Plain-language jobs still running from before the update (`format = null`)
  are written back using the old method (`LegacyPlainLanguageDocument`).
- "Created by me" is now **"My posts"** and shows entries in which the current
  user is set as **author** (`author` field) instead of entries they created
  (dashboard tile and manager page).
- "My queue" is now **"Assigned to me"** (including the stats card).

### Deprecated

- `config/workflows.php → content_fields`: `sets`, `sources_title`,
  `sources_text`, `podcast_link`, `podcast_code`. Still loaded but no longer
  read — these fields belong in `metadata.content_fields` instead. Still
  valid: `title`, `intro`, `body`, `seo`, `entity`, `scope`.

### Removed

- Installation UI in the CP. New workflows are created via the create modal;
  `php artisan workflows:install` remains for the initial installation.
- The old form editor (`pages/WorkflowSettings.vue`) and its endpoints.

### Upgrade notes

> **Package renamed.** The package is now `takepart-media/statamic-workflows`
> on Packagist. Projects that installed `takepart-media/workflows` from the Git
> repository run `composer remove takepart-media/workflows`, remove the VCS
> entry from `repositories`, then `composer require
> takepart-media/statamic-workflows`. The CP assets now publish to
> `public/vendor/statamic-workflows/build` (delete the old
> `public/vendor/workflows`). Config, translations, views and publish tags keep
> the name `workflows`.

1. In the host project, run `composer update takepart-media/statamic-workflows` — new
   dependency `league/html-to-markdown`.
2. Run the addon's migrations (`php artisan migrate`): new columns `format`
   and `plan` in `workflow_plain_language_jobs`.
3. Existing comments show the text-changed notice **once**, because their
   stored hashes still use the old block format. Not an error, nothing to do.
4. Plain language now sends only content fields + title. Projects that
   previously had additional fields rewritten (e.g. forus) should check
   `metadata.content_fields` of their plain-language workflow — if unset,
   auto-detection applies.
5. If you set the deprecated config keys, move the affected fields to
   `metadata.content_fields`.

### Fixed

- Whether someone may moderate comments was cached in the controller without
  the user and could therefore apply to the next user of the same controller
  instance.
- **Revisions on managed collections:** the addon never actually enabled
  them. Setting them at runtime was lost, and the editor kept offering "Save &
  Publish". The ineffective code has been removed. The workflow editor now
  warns when a collection of a publishing workflow has no revisions; enable
  them with the new "Revisions" setting.

[Unreleased]: https://github.com/takepart-media/statamic-workflows/compare/v1.5.2...HEAD
[1.5.2]: https://github.com/takepart-media/statamic-workflows/compare/v1.5.1...v1.5.2
[1.5.1]: https://github.com/takepart-media/statamic-workflows/compare/v1.5.0...v1.5.1
[1.5.0]: https://github.com/takepart-media/statamic-workflows/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/takepart-media/statamic-workflows/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/takepart-media/statamic-workflows/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/takepart-media/statamic-workflows/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/takepart-media/statamic-workflows/compare/v1.0.3...v1.1.0
[1.0.3]: https://github.com/takepart-media/statamic-workflows/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/takepart-media/statamic-workflows/compare/v1.0.0...v1.0.2
[1.0.1]: https://github.com/takepart-media/statamic-workflows/releases/tag/v1.0.1
[1.0.0]: https://github.com/takepart-media/statamic-workflows/releases/tag/v1.0.0
