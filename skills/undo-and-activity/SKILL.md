---
name: undo-and-activity
description: See what was changed on a WordPress site through this connection and undo it. Use when the user says "undo that", "put it back", "what did you change", "what was done today", "what failed", or when a change turned out wrong.
---

# Undo and activity

Names like `wmc/save-post` are abilities: run them with `mcp-adapter-execute-ability`. Parameters: `wmc-find-tools` or `mcp-adapter-get-ability-info`. A disabled ability was turned off by the site owner: ask, do not take another route.

This covers changes made through this connection in the last 30 days, not edits made in wp-admin.

## Undo

1. Find the change. The answer of every change carries `undo.call_id`. If you no longer have it: `wmc/list-changes`, narrowed with `object_type` (`post`, `term`, `option`, `user`, `comment`, `file`, `row` for table rows) and `object_id`. Pages, products and media count as `post`.
2. Not sure it is the right one? `wmc/get-change` with `change_id` shows before and after.
3. `wmc/undo-change` with `dry_run: true` and exactly one of:

| Send | Undoes |
|---|---|
| `change_id` | one object |
| `call_id` | everything one call did |
| `session` | everything one connection did. Take the value from `wmc/get-activity` and get a yes first |

4. Tell the user what will be put back and what is in `skipped`. Then send it again without `dry_run`.
5. Report `undone`, `failed` and `skipped`. Look at the page again. If it still looks old, use `wmc/clear-cache`.

- Undo refuses when somebody edited the item since. Show the user what would be lost; `force: true` only after a yes.
- An undo is recorded too, so it can be undone the same way.
- Undoing a new post moves it to the trash. A permanently deleted post, page or product comes back.

## What cannot be undone

- `wmc/execute-php`, `wmc/run-wp-cli`, `wmc/start-wp-cli-job`, `wmc/search-replace-db`
- `wmc/quarantine-file`: put the file back with `wmc/restore-quarantined-file`
- `wmc/rest-write` for data of other plugins; only posts, terms, options and comments come back
- `wmc/insert-row` in a table without a primary key
- Orders, refunds, order notes, subscriptions, tax rates, shipping zones
- Deleted media files. Uploads and resized copies are not removed by undo either; use `wmc/delete-media`.
- Installing or deleting plugins and themes
- New and deleted users, passwords, sessions
- Rank Math redirects (delete or restore them in Rank Math)
- Sent emails, rebuilt thumbnails, backups

Say this **before** you make such a change, not after. For the database tools offer `wmc/create-backup` first. When `undo` in an answer says it covers only a part, tell the user which part.

## What was done, what failed

- "What was changed today?": `wmc/list-changes`.
- "What did the AI do?", "what failed?": `wmc/get-activity` with `hours: 24`, or `status: "error"`, or `search` for a tool or client name.
- Both show 20 entries at a time; use `page`.

If undo is disabled, ask the site owner. Do not rebuild old content by hand from `wmc/get-change`: long values are shortened there.
