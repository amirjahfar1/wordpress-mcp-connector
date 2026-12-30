---
name: site-maintenance
description: Maintain a WordPress site - users and roles, plugins, themes, menus, contact forms, site settings and plugin options, site-wide code such as Analytics, cache, speed, backups, PHP errors, hacked sites, server files and developer tools. Use for admin tasks that are not content, SEO or store work.
---

# Site maintenance

Names like `wmc/save-post` are abilities: run them with `mcp-adapter-execute-ability`. Parameters: `wmc-find-tools` or `mcp-adapter-get-ability-info`. A disabled ability was turned off by the site owner: ask, do not take another route.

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
| Hacked or unsafe site, protection | references/security-check.md |
| Errors, white screen, versions, limits, cron | references/errors.md |
| .htaccess, robots.txt, PHP, code files, WP-CLI, database, REST, installing plugins | references/developer-tools.md first. Most of these are off by default |

## Users

- `wmc/get-users`, `wmc/get-roles`, `wmc/assign-role`, `wmc/update-user`. Give the lowest role that works; administrator only when the user says so.
- `wmc/delete-user`: always send `reassign_to`. Without it all posts of that user are deleted.
- `wmc/reset-user-password` without `new_password` returns a new password in the answer. Better: let people use "Lost your password?".
- Suspicious logins: `wmc/get-login-attempts`, `wmc/manage-user-sessions`, `wmc/block-ip`. Never block the address of the user or of this connection.
- New or deleted users, passwords and ended sessions cannot be undone. Changed names, emails and roles can.

## Backups

`wmc/create-backup` with `type` `database` or `theme`. `wmc/list-backups` shows them. Media files and plugins are not included. There is no restore tool, and a large database can time out. Before a risky change ask whether the host has a backup too.
