---
name: site-maintenance
description: Maintain a WordPress site - users and roles, plugins, themes, menus, site settings and plugin options, cache, speed, backups, server files, and the developer tools (PHP, files, WP-CLI, database, REST). Use for admin tasks that are not content, SEO or store work.
---

# Site maintenance

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

Use the smallest tool that does the job. Developer tools come last, never as a way around a refusal.

## Everyday

| To | Use |
|---|---|
| Anything on the Settings screens, home page, logo, site icon | `wmc/get-settings`, `wmc/update-settings` |
| An option of a plugin or theme | `wmc/get-option` with `search` for the name, then with `option_name`; change single keys with `wmc/patch-option`, `dry_run: true` first |
| Plugins | `wmc/get-plugins`, then `wmc/activate-plugin` or `wmc/deactivate-plugin` with `plugin` = its `file` value. Never deactivate WordPress MCP Connector: you lose the connection |
| Analytics, tag manager, chat widget, verification tag | `wmc/get-site-code`, then `wmc/update-site-code` with the whole field, keeping what is there. Only code the user gave or approved. Missing or disabled: the owner switches on **MCP Connector > Modules > Header and footer code** and the tool under Tools |
| Contact Form 7 | `wmc/list-forms`, `wmc/get-form`, `wmc/save-form`. Send only what changes; ask before changing the recipient. Then check `problems` in the result |
| Themes | `wmc/get-themes`, `wmc/get-theme-mods`, `wmc/update-theme-mod`. `wmc/activate-theme` changes the whole site: get a yes |
| Menus | `wmc/get-menu`, then `wmc/save-menu-item`, `wmc/delete-menu-item`, `wmc/reorder-menu` (send all items). Link pages with `object_id`, not a typed URL. New menu: `wmc/create-menu`, then `wmc/update-menu` for its theme location |
| Widgets | `wmc/get-sidebars` lists areas only, not the widgets. Prefer the widget screen to `wmc/update-widget-option` |
| Old version still showing | `wmc/clear-cache`. Do not use `type: "transients"` on a live store |
| Slow site | `wmc/performance-report`. It measures from the server, not what visitors feel. Fix the worst finding, run it again |
| Hacked or unsafe site | `security-check` skill |
| Versions, limits, errors, cron | `error-log-diagnostics` skill |

## Users

- `wmc/get-users`, `wmc/get-roles`, `wmc/assign-role`, `wmc/update-user`. Give the lowest role that works; administrator only when the user says so.
- `wmc/delete-user`: always send `reassign_to`. Without it all posts of that user are deleted.
- `wmc/reset-user-password` without `new_password` returns a new password in the answer. Better: let people use "Lost your password?".
- Suspicious logins: `wmc/get-login-attempts`, `wmc/manage-user-sessions`, `wmc/block-ip`. Never block the address of the user or of this connection.
- New or deleted users, passwords and ended sessions cannot be undone. Changed names, emails and roles can.

## Backups

`wmc/create-backup` with `type` `database` or `theme`. `wmc/list-backups` shows them. Media files and plugins are not included. There is no restore tool, and a large database can time out. Before a risky change ask whether the host has a backup too.

## Server files

- `wmc/manage-htaccess`: `action=read` first and keep the text. `write` replaces the whole file, `append` adds to the end. A mistake can take the site offline, and then this connection cannot undo it. Get a yes, and make sure the user has FTP or hosting access.
- `wmc/manage-robots-txt`: see the `indexability-audit` skill.
- `wmc/manage-transients`: `action` `get`, `set`, `delete`, `delete_all`.

## Developer tools: off by default

`wmc/execute-php`, `wmc/run-wp-cli`, `wmc/search-replace-db`, `wmc/read-file`, `wmc/list-files`, `wmc/search-files`, `wmc/edit-file`, `wmc/write-file`, `wmc/delete-file`, `wmc/install-plugin`, `wmc/install-theme`, `wmc/delete-plugin`, the database tools, `wmc/start-wp-cli-job`, `wmc/rest-write`

- Only when no other tool can do it. Explain what will run and get a yes.
- Most cannot be undone: PHP, WP-CLI, database replace, installs.
- `wmc/search-replace-db` previews until `dry_run: false`. Make a backup first. Not for Elementor text; use `wmc/elementor-replace-text`.
- Code: `wmc/search-files`, `wmc/read-file`, then `wmc/edit-file` with `dry_run: true`. Not `wmc/write-file` with a whole file.
- Tables of plugins: `wmc/list-tables`, `wmc/describe-table`, `wmc/query-db` (read only). Then `wmc/insert-row`, `wmc/update-rows` or `wmc/delete-rows`, `dry_run: true` first. Never for posts, users, terms or options: other tools do that safely.
- WP-CLI commands over about 20 seconds: `wmc/start-wp-cli-job`, then `wmc/get-wp-cli-job` with `job_id`.
- A plugin without tools here: `wmc/rest-discover`, `wmc/rest-get` (both on by default), then `wmc/rest-write`.
- `wmc/install-plugin`: prefer `slug` from wordpress.org to `zip_url`. It activates at once unless you send `activate: false`.
- Do not edit theme or plugin files that an update will overwrite, and do not print secrets from `wp-config.php`.
- Ask the owner to switch the tools off again afterwards.
