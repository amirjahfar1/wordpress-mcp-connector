---
name: error-log-diagnostics
description: Read PHP error logs, versions and limits, active plugins, cron jobs and recent AI
  changes to find what is silently breaking the site, which often causes SEO problems like
  missing schema, a stale sitemap or timeouts. Use when asked to debug site errors, check for
  PHP errors, or find what broke after an update.
---

# Error Log Diagnostics

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

Find the technical cause before fixing content.

## Steps

1. `wmc/get-error-logs` with `type` `wordpress` (debug.log), then `php`, then `woocommerce` for a store. "Log file not found" does not mean there are no errors: debug.log only exists when `WP_DEBUG_LOG` is on. Tell the user how to turn it on.
2. `wmc/get-site-health` and `wmc/get-server-info`: WordPress and PHP versions, memory limit, HTTPS, free disk space. These are plain values, not WordPress's Site Health tests; for those send the user to Tools > Site Health.
3. `wmc/get-plugins` with `status=active`: match plugin folders named in the errors. It has no install or update dates, so ask the user what was updated.
4. `wmc/get-activity` and `wmc/list-changes`: was something changed through this connection just before the errors began? If so, see the `undo-and-activity` skill.
5. `wmc/get-cron-jobs`: `next_run` is UTC. Many jobs with a `next_run` hours in the past mean cron is not running, which stops scheduled posts and background indexing.
6. An error that names a plugin or theme file points to that plugin or theme.

## Fixing

- `wmc/clear-cache` is safe to try first.
- `wmc/deactivate-plugin` only after a yes, one plugin at a time. Never deactivate WordPress MCP Connector: the connection would be gone.
- Never edit plugin files to silence an error.

## Output format

Errors by time, likely causes in order, and the next action for each. Do not repeat passwords, keys or personal data found in logs.
