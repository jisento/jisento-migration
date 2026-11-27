# Release review notes — Jisento Migration 1.0.0

This file is for reviewers. It is not part of the release. `docs/` is listed in `.distignore`, so `dist/jisento-migration.zip` does not contain it.

## What was checked

The archive used for Plugin Check is `dist/jisento-migration.zip`.

| Check | Result |
| --- | --- |
| Archive layout | 70 entries. Every path starts with `jisento-migration/`. `jisento-migration/jisento-migration.php` and `jisento-migration/readme.txt` are present. No `docs/`, `tests/`, `bin/`, `dist/`, `.wordpress-org/`, dotfiles, `storage-suffix`, `*.ps1`, `*.sh`, or `*.md`. |
| WordPress | 7.1.2, installed from scratch in Docker, then the release zip installed with `ZipArchive` and activated. |
| Plugin Check | `plugin-check.latest-stable`, `wp plugin check jisento-migration --format=json --include-experimental`. `wp plugin list-checks --include-experimental` lists the stable checks in **general**, **plugin_repo**, **security**, and **performance**. This build has no separate accessibility category and no experimental checks beyond that list. |
| SHA-256 | `5cc492a5d5612b40a284675a3646c139c7261100602e6f2332e1c5103e2eb1fd` |
| PHP 7.4 | **0 errors**, 37 warnings. `php -l` on the 64 PHP files inside the installed release: 0 syntax errors. |
| PHP 8.3 | **0 errors**, 37 warnings, same codes and counts as PHP 7.4. `php -l` on those same 64 files: 0 syntax errors. |
| `readme.txt` | The `plugin_readme` check reported nothing. Stable tag `1.0.0`, Requires at least `6.0`, Requires PHP `7.4`, Tested up to `7.1` (the WordPress version used above). License `GPLv2 or later`. The description states that the plugin sends no data to third-party services. |

## Remaining warnings

37 warnings on both PHP versions, all warnings. Grouped below with the reason a reviewer can use.

Direct database calls, unescaped table identifiers, and interpolated table names are no longer reported. Each of those lines has its own `phpcs:ignore` (or a one-statement `phpcs:disable` where the SQL string spans several lines) naming that query. There is no file-wide ignore for those sniffs. The reasons are: export, restore, and this plugin's job tables have no WordPress API; a cached row would be stale; the identifier is `$wpdb->prefix` plus a fixed suffix, or SQL already passed to `prepare()`; an interpolated value is a table name or an integer.

### `WordPress.Security.ValidatedSanitizedInput.InputNotSanitized` — 9
### `WordPress.Security.ValidatedSanitizedInput.MissingUnslash` — 9
### `WordPress.Security.NonceVerification.Recommended` — 4

There is no `InputNotValidated` warning. Each line below is a read used to recognize a URL or to log whether a header was present. None of them is the authorization decision. No request path that reaches these lines is missing a capability check or a credential check, so none of them was changed.

`admin/views/layout-start.php:13` (two `NonceVerification` columns on the same `$_GET['page']` read). WordPress loads this view only after `Admin::menu()` registers the screen with capability `jisento_migrate`. `Admin::render()` calls `Capabilities::current_user_can()` (`jisento_migrate` or `manage_options`) before including the file. The slug is passed through `sanitize_key( wp_unslash() )` and written to `data-jisento-page`. This GET does not change state. Admin menu screens are not nonce-gated; the capability check is the gate.

`includes/Security/Job_Continuation.php:123` (`REQUEST_METHOD`), `:127` (`REQUEST_URI`), `:132` (`$_GET['rest_route']`, also the two `NonceVerification` columns), and `:133` (`QUERY_STRING`). These are `is_step_post_request()`. It runs only from `accept_replaced_session()`, and only after WordPress core has already failed the REST cookie nonce (`rest_cookie_invalid_nonce`, from `wp_verify_nonce` on `X-WP-Nonce` / action `wp_rest`). The filter then accepts the request only when `Job_Continuation::matches()` accepts the job token or, for this step POST, `verify_dispatch()` accepts the dispatch HMAC. The route still has its own callback: `Rest_Controller::step_permission()` allows `Capabilities::current_user_can()`, the same job token, or the same dispatch HMAC.

`includes/Security/Job_Continuation.php:310` (`REQUEST_URI` in `job_id_from_request()`). Same filter. The URI is used only to read the job id that `matches()` or `verify_dispatch()` then checks. `step_permission()` or `job_permission()` still runs for that route and applies the capability or the job token.

`includes/Security/Job_Continuation.php:344` (`HTTP_HOST`), `:346` (`HTTPS`), `:347` (`HTTP_X_FORWARDED_PROTO`), and `:368` (`HTTP_X_WP_NONCE`). These are `collect_flags()`, called from `note_once()` only after `matches()` has already returned true (`accept_replaced_session()`, `job_permission()`, or `step_permission()`). The nonce header is recorded as present or absent. It is not trusted as a credential. The values are compared with fixed patterns and written to the job log. They are not printed, stored as input, or used in SQL. Unslashing `REQUEST_URI` or `QUERY_STRING` would change the route match.

### `WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound` — 4

`includes/Jobs/Job_Scheduler.php:88` — `https_local_ssl_verify`, WordPress core (`WP_Http` local HTTPS). The loopback that continues a job step reads the filter and does not define it.

`includes/Jobs/Job_Scheduler.php:211` — `https_local_ssl_verify`, WordPress core. The loopback probe that checks whether this site can call itself reads the same filter.

`includes/Core/Diagnostics.php:189` — `https_local_ssl_verify`, WordPress core. The diagnostics HEAD/GET of this site's `home_url()` reads the same filter.

`includes/Core/Cleanup.php:101` — `hostinger_purge_all_cache`, Hostinger. After import, `purge_hostinger()` calls it only when `has_action()` is true. This plugin does not register that hook.

### `Squiz.PHP.DiscouragedFunctions.Discouraged` (`set_time_limit`) — 3

A migration step has to outlive `max_execution_time` on shared hosting. Each call is wrapped in `function_exists( 'set_time_limit' )`. `Step_Budget` still ends the step on its own.

### `WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare` — 2

The `%d` placeholders in two `Admin_Guard` queries are assembled in `$holders` before `prepare()`, so the sniff does not see them in the string literal.

### `WordPress.DB.DirectDatabaseQuery.SchemaChange` — 2

Uninstall drops this plugin's tables when "Delete backups on uninstall" is on. The importer's schema change is the final `RENAME`/`DROP` that swaps shadow tables for the live ones after the restore has been checked. That swap is how a failed import leaves the live site alone.

### `update_modification_detected` — 1

Plugin Check reports `includes/Security/Admin_Guard.php:0` because the file contains the string `auto_update_plugin`; the call is `Admin_Guard::register()` at line 37, `add_filter( 'auto_update_plugin', 'block_auto_update' )`. While an import is running, `block_auto_update()` returns false so WordPress skips that automatic update, and otherwise returns the decision WordPress already made. The same callback is on core’s `auto_update_theme`, and `block_install()` returns a `WP_Error` from core’s `upgrader_pre_install` for the same window. This plugin does not download updates, does not call `plugins_api` or `api.wordpress.org`, and does not replace the update transient.

### `WordPress.DB.SlowDBQuery.slow_db_query_meta_key` — 1
### `WordPress.DB.SlowDBQuery.slow_db_query_meta_value` — 1

While an import is open, the guard reads `usermeta` once to put capabilities back if the users table was replaced. It is not a front-end query.

### `WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber` — 1

`Job_Store` pushes one value per `SET` column, then the job id and the version. The sniff counts that array as a single replacement.

## `exec` / `shell_exec`

The plugin does not call `exec`, `shell_exec`, `proc_open`, `popen`, `passthru`, or `system`. Those names appear only in tests (7-Zip/unzip checks and the live-URL guard runner).

## `unserialize`

- `includes/Replace/Serializer.php` — `unserialize( ..., array( 'allowed_classes' => false ) )` checks that a rewritten serialized value is still valid before it is written back. Classes are not allowed.
- `includes/Core/Live_Url.php` — `maybe_unserialize()` on an option value this plugin stored, so the live URL pin can be read back.

## Writes outside the uploads directory

- During an import, `Live_Url` writes `wp-content/mu-plugins/jisento-live-url.php` and `jisento-live-url.json` so the site keeps its own URL, then deletes both (and a partial `.jisento-tmp` write) when the import finishes, fails, or is cancelled.
- Restore copies files into `ABSPATH` and `WP_CONTENT_DIR`. That is the migration.
- Older builds kept packages in `wp-content/jisento`. Startup moves that directory into `uploads/jisento-<suffix>/`. Uninstall does not delete `wp-content/jisento`, because that path is outside uploads and mu-plugins. With "Delete backups on uninstall" on, it deletes every `uploads/jisento-*` directory and the plugin's options, tables, transients, and `jisento_` user meta. Capabilities and the mu-plugin guard are removed either way.
- Packages, job tokens, logs, and chunks are written under the uploads storage root.

## External HTTP

- `Job_Scheduler` sends a non-blocking loopback `POST` to this site's own `jisento/v1/jobs/<id>` route so a step can continue after the browser request ends.
- Diagnostics requests `home_url()` only (`HEAD`, then `GET` if `HEAD` fails). It does not call WordPress.org or any other host.
- `Transfer` calls only the source site URL an administrator entered: `/wp-json/`, `jisento/v1/remote/handshake`, `remote/probe`, `remote/chunk`, and the export routes. HTTPS is required except on local development hosts.
