# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Overview

ProcessWire module (>= 3.0.179, PHP >= 7.4 — keep code 7.4-compatible: no `match`, `str_starts_with`, union types, named args) that lets editors schedule page actions (publish, unpublish, hide …). All classes live in the `ProcessWire` namespace. The module sits inside a local ProcessWire 3.0.260 install (`../../..` is the site root, admin at https://scheduledpageactions.local/admin/). User-facing docs are in `README.md`.

There is no build step, linter config or test suite. Verify changes with:
- `php -l <file>` for syntax
- `php cron.php` (from the module dir) to execute due actions via CLI
- small bootstrap scripts (`include '<site root>/index.php';` then use `wire()`) for API-level checks; CLI runs as guest, use `wire('users')->setCurrentUser(...)` and `$modules->getModule('ProcessScheduledPageActions', ['noPermissionCheck' => true])` where needed
- the admin in the browser (Modules > Refresh after changing module info / version; bumping `version` triggers `___upgrade()`)

Both modules (`ScheduledPageActions`, `ProcessScheduledPageActions`) always share the same `version` — bump them together.

Methods prefixed with `___` are hookable — call them without the prefix.

## Architecture

- **`ScheduledPageActions.module`** (autoload, singular) — everything core: DB access to table `scheduled_page_actions`, action registry and permission checks, execution (`run()`, `executeAction()`), the “Schedule” tab in ProcessPageEdit, table rendering (`renderTable()`, shared with the Process page), install/upgrade (schema migration, permission `scheduled-page-actions`, config cleanup).
- **`ProcessScheduledPageActions.module`** — admin page `/admin/setup/scheduled-page-actions/`: overview (`views/execute.php`), `execute/{id}`, `delete/{id}`. These are GET links protected by a CSRF token in the query string (checked manually in `checkToken()`); `?return=page` redirects back to the page editor tab.
- **`Action.php` / `Actions.php`** — record model (`WireData` / `WireArray`). `Action::set()` casts dates to `\DateTime`, `page` is lazy-loaded with `include=all` (cron runs as guest). Status (`pending|due|done|failed`) is derived: `done` set + non-empty `error` = failed.
- **Module config** is the `ModuleConfig` class in `ScheduledPageActionsConfig.php` (found by ProcessWire via the file name, the module doesn't implement ConfigurableModule). ProcessWire populates the inputfields with the saved data after `getInputfields()`; computed values (`actions` incl. newly registered custom actions, `knownActions`, effective `interval`) are therefore set via `keepValue()`, which sets them again in `renderReadyHook` unless the field processed input. `getInputfields()` doesn't call the parent (it would reset the values to the defaults). Defaults: `ScheduledPageActions::getDefaultConfig()`, applied in the module constructor and returned by `getDefaults()`.
- **`cron.php`** — CLI entry for a real cron job (bootstraps ProcessWire from `PW_ROOT` or `dirname(__DIR__, 3)`).
- **`ScheduledPageActions.js`** — vanilla JS (no jQuery), event delegation for delete toggle, add/remove rows (`<template>` clone), confirm links (uses `ProcessWire.confirm` if available).

### Key rules

- **Action registry:** all actions (built-in and custom) are registered with `registerAction($name, [label, description, execute, allowed, enabled])`, built-ins in `___registerActions()`, custom ones in hooks after it. The registry is built lazily on first use. `execute` returning `false` or throwing marks the action failed. Built-in `execute` callbacks call the hookable `___scheduledPageAction*()` methods.
- **Enabled state:** config `actions` (enabled names) + hidden `knownActions` (names registered at save time). Actions not in `knownActions` use their `enabled` default, so newly registered custom actions show up enabled.
- **Permissions are checked when scheduling** (and on manual “Execute now”) via `isActionAllowed()`, never in the cron run. Tab visibility = template configured + `$page->editable()` + permission `scheduled-page-actions`.
- **Execution guards:** `executeAction()` first claims the row (`UPDATE … SET done WHERE done IS NULL`, rowCount 1) so concurrent triggers can't double-execute; it fails actions whose page is missing, whose template is not (or no longer) configured, or whose action is disabled.
- **Triggers:** LazyCron hook `LazyCron::<interval>` in `init()`; ProcessCronJobs via `before ProcessCronJobs::register` hook added in the constructor (job name `ScheduledPageActions`, `lazyCron` option, omitted for interval `direct` = run on every call of the ProcessCronJobs path; `direct` is invalid for LazyCron, `getLazyCronInterval()` falls back to everyMinute); `cron.php` works regardless of the setting.
- **Dates** are stored as local server time strings (`Y-m-d H:i:s`) and compared with PHP-generated `now`, not MySQL `NOW()`.
- Page edit form: one table per page; its `<tfoot>` (rendered by the module and appended, MarkupAdminDataTable has no colspan in footers) is the input row, date and action share one cell with `ScheduledPageActions_new_date` (datetime-local) and `ScheduledPageActions_new_name` (select; the help button next to it opens a native `<dialog>` listing all actions with descriptions, clicking one selects it). “Add” clones `template.ScheduledPageActionsNewRowTemplate` into the tbody, sorted by `data-date` among open rows (`data-open=1`); each new row carries hidden `ScheduledPageActions_name[]` / `ScheduledPageActions_date[]`. A filled but not added input row is saved too. Deletions: `ScheduledPageActions_delete[]`. An empty table gets a hidden placeholder row (MarkupAdminDataTable renders nothing without rows). All handled in the `ProcessPageEdit::processInput` hook (root level only); the tab only contains `InputfieldMarkup`, so ProcessPageEdit doesn't try to set these as page fields.

- **Admin themes:** must work with AdminThemeUikit and AdminThemeBridge (`site/modules/AdminThemeBridge`, installed locally). No jQuery or UIkit JS: Bridge loads them only on demand, and an unconditional `UIkit`/`$` reference in our JS would force them in. CSS colors are `var(--bridge-token, uikit-fallback)` for Bridge's dark mode. Bridge bleeds tables in InputfieldMarkup to the card edges (negative margins); our table keeps a bottom margin because notes follow. Bridge saves pages in place (AJAX) and re-renders the form, so new rows must not survive a save. `uk-tooltip` is fine (Bridge maps it to the native title); `uk-*` classes outside `assets/dist/uikit-covered.json` would make Bridge load UIkit.

Translations: `languages/de.csv` (ProcessWire CSV format `en,de,description,file,hash`, hash = `md5(original)`, file = path from site root). Changing or adding a `_()` string means updating this file too.

Logs: `scheduled-page-actions-success`, `scheduled-page-actions-errors`.
