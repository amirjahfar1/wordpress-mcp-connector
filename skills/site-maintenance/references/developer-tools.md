# Server files and developer tools

## Server files

- `wmc/manage-htaccess`: `action=read` first and keep the text. `write` replaces the whole file, `append` adds to the end. A mistake can take the site offline, and then this connection cannot undo it. Get a yes, and make sure the user has FTP or hosting access.
- `wmc/manage-robots-txt`: see the `wordpress-seo` skill, references/indexability.md.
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
