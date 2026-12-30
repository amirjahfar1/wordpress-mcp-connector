---
name: security-check
description: Check a WordPress site for signs of a hack, risky settings, outdated software and suspicious users, isolate bad files and switch on basic protection. Use for "is my site hacked", "strange redirects", "unknown admin user", "make my site safer".
---

# Security check

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

The scan finds hints, not proof, and does not replace a malware service. Say so.

## Look

1. `wmc/security-scan`. On large sites call it again with `cursor` set to the `next_cursor` of the answer until that is empty.
2. Read each suspicious file with `wmc/read-file` (off by default) before you call it malware. A changed core file is serious; an unknown file in uploads that contains PHP too.
3. When did it get there? `wmc/search-access-log` around that time, by `search`, `ip` or `method` `POST`. Not every host lets WordPress read the log.
4. Unknown administrators: `wmc/get-users`, `wmc/get-user`. Failed sign-ins: `wmc/get-login-attempts`.
5. `wmc/get-activity`: was it this connection?

## Act, each step after a yes

- Ask for a backup of the whole site at the host first.
- Bad file: `wmc/quarantine-file` with `confirm: true`, never delete it. `wmc/list-quarantine` shows them, `wmc/restore-quarantined-file` puts one back. Off by default.
- Never remove a file that belongs to WordPress or a plugin: reinstall that plugin or WordPress instead.
- Unknown admin: ask the user first. Then `wmc/assign-role` to a low role and `wmc/manage-user-sessions` with `action=destroy_all`.
- Real passwords for WordPress, hosting and database are changed by the user, not here.
- Updates come before hardening: outdated plugins are the usual way in.

## Protect

`wmc/get-hardening` shows six switches, `wmc/set-hardening` changes them. `block_xmlrpc` stops the WordPress mobile app and Jetpack: ask whether they are used.

## Output format

Finding | Where | Proof or hint | What to do. Then what was changed and what could not be checked.
