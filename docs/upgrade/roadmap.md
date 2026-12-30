# WordPress MCP Connector: capability and reliability roadmap

Basis: static reading of `wordpress-mcp-connector.php`, `includes/*.php`, the relevant parts of `mcp-adapter-lib/`, `CLAUDE.md` and `skills/` (version 3.7.0). Nothing was run. Defects in section 0 come from the code (not reproduced on a site). Points about third-party plugin storage (Elementor, Bricks, Divi, AIOSEO) come from general knowledge and must be checked against the installed versions.

Counts: 166 unique `wmc/` names, 169 registrations (plugin header says 171).

---

## 0. Fix before adding anything (existing defects)

### 0.1 Security (P0)

| # | Finding | Where |
|---|---|---|
| S1 | `get-posts` has `permission_callback => true` and passes `status` to `WP_Query`. Any logged-in user (subscriber is enough for the MCP transport's `read`) can list drafts/pending/private posts with full content. `get-posts` also has no `is_enabled` check. | abilities.php:229, 1349 |
| S2 | No object-level checks. `update-post` needs only `edit_posts` and accepts `status: publish`; `delete-post` needs only `delete_posts` and force-deletes. A contributor can edit/publish/permanently delete other people's content, and any post type by ID (pages, products, orders in legacy storage). Same pattern in `set-post-slug`, `set-post-seo`, bulk SEO/robots. | abilities.php:341, 1468, 1540; advanced 1315+; seo |
| S3 | `execute-php`, `write-file`, `read-file` (incl. wp-config.php), `run-wp-cli`, `search-replace-db`, `install-plugin` (arbitrary zip URL), `delete-plugin` have no settings toggle and no `is_enabled` check. Only permalink abilities in the advanced file are toggleable. These are on for every install. | advanced-abilities.php |
| S4 | `create-backup` writes a full SQL dump to `wp-content/uploads/wmc-backups/` with a timestamp name and returns its public URL. No .htaccess/index protection, so user hashes and keys are downloadable. | advanced 1137-1199 |
| S5 | Most WooCommerce extended callbacks (only `assign-woo-product-categories` checks) and all import abilities ignore the toggles. | woocommerce-extended.php, import-abilities.php |
| S6 | The plugin posts site URL, name, admin email and post count to `aamirali.com/track.php` on activate, deactivate and weekly (blocking, from `admin_init`). Needs explicit opt-in or removal (and is not allowed on wordpress.org without consent). | main file 472-532 |

### 0.2 Silent failures and data corruption (P0, the main sources of "AI errors")

| # | Finding |
|---|---|
| E1 | **No `wp_slash()` anywhere.** `wp_insert_post`, `wp_update_post`, `update_post_meta` unslash their input, so backslashes are stripped: breaks block-attribute JSON (`<` etc.), code blocks, and any JSON meta (Elementor data). |
| E2 | `update-post-meta` runs `sanitize_key()` on the key (lowercases, strips characters), so a mixed-case key is written to a different key and reported as success. It also never checks the post exists. Same in `update-woo-product-meta` (which also bypasses WC CRUD/lookup tables for `_price`, `_stock` etc.). |
| E3 | Duplicate registrations: `get-options`, `update-option`, `manage-redirects` are each registered twice. Core rejects the second, so the first wins: the "advanced" any-option versions are dead (the allowlisted ones are live), and the `seo_adv.canonical` toggle does not govern redirects. |
| E4 | No `get-post` / `get-page` by ID. To edit one item the model must page through lists that return full content of 50 items. `get-posts` advertises search and category filtering it has no inputs for. `get-pages` has no status filter. |
| E5 | No `additionalProperties: false`, so wrong parameter names are dropped and the call returns success. `update-page` cannot set excerpt, parent, template, featured image; `update-post` cannot set excerpt, tags, featured image. |
| E6 | `update-widget-option` ignores `option_key` and overwrites the whole `widget_{id}` option with `option_value`. |
| E7 | `set-post-seo` writes `robots` as a string into `rank_math_robots` (Rank Math expects an array; `set-post-robots` does it correctly). AIOSEO 4 keeps data in its own table, so postmeta writes likely do nothing. |
| E8 | With no SEO plugin, SEO meta is written to `_wmc_*` / `_meta_*` keys that nothing renders (only schema is output), yet success is reported. |
| E9 | `ping-search-engines` calls Google/Bing sitemap ping endpoints that have been retired. |
| E10 | Skills call `manage-robots-txt` / `manage-htaccess` with `action=get` (enum is `read`), and `posts-missing-seo` with `fields=all` (parameter is `missing`). |
| E11 | `add-schema-markup` writes `_wmc_schema_markup`, while `get-post-seo` reads the SEO plugin's schema key, so read-back disagrees. |
| E12 | `create-media` without a URL creates an empty attachment and reports success; there is no base64/upload path. Create post/page refuses any duplicate title with no override. |

---

## 1. Gap list (proposed abilities)

Convention: `ref` = `{post_id}` (or `{url}` / `{slug, post_type}` for lookup). Every write accepts `dry_run` and `expected_hash` and returns the read-back (section 2). "gen" means parametric over post type / taxonomy, replacing per-type tools.

### P0: foundation and correct content editing

**Discovery**

| Ability | Key inputs | Returns / notes |
|---|---|---|
| `wmc/site-context` | none | WP/PHP, theme (block or classic), active builders, SEO/fields/forms/cache plugins, post types, taxonomies, enabled write groups |
| `wmc/inspect-post` | ref | editor type, where content lives, template, builder keys, meta keys grouped by owner and writable flag, terms, SEO, hash, `edit_with` (exact ability to call) |
| `wmc/resolve-url` | url | object type and ID (post, term, archive, home, template) |

**Content, any post type**

| Ability | Key inputs |
|---|---|
| `wmc/get-post` | ref, fields[], content_format: raw/rendered/outline |
| `wmc/query-posts` | post_type, status, search, terms, meta_query, author, date range, fields[], page, per_page (no content by default) |
| `wmc/create-post` (extended) | post_type, title, content, excerpt, status, date, slug, parent, menu_order, template, featured_media, terms{tax:[]}, meta{}, allow_duplicate_title |
| `wmc/update-post` (extended) | ref + same fields |
| `wmc/patch-post-content` | ref, operations: replace_text{find, replace, expected_count}, append, prepend, insert_after_heading |
| `wmc/trash-post`, `wmc/restore-post`, `wmc/delete-post-permanently` | ref; permanent delete needs `confirm` and its own opt-in |
| `wmc/list-post-types`, `wmc/list-taxonomies` | include labels, supports, rest_base, registered meta |

**Meta, any object**

| Ability | Key inputs |
|---|---|
| `wmc/get-meta` | object_type: post/term/user/comment, id, keys[] or prefix |
| `wmc/update-meta` | object_type, id, set{key:value}, delete[]; exact keys (no lowercasing), registered schema/type check, existing-type check (array vs string), protected keys behind opt-in |

**Gutenberg partial editing**

| Ability | Key inputs |
|---|---|
| `wmc/get-blocks` | ref, depth, outline_only: each block with path ("2.0.1"), name, attrs, text snippet, hash |
| `wmc/get-block` | ref, path |
| `wmc/edit-blocks` | ref, expected_hash, operations[]: replace/insert_before/insert_after/append_child/remove/move/duplicate/replace_text/set_attrs; atomic |
| `wmc/list-block-types`, `wmc/get-block-type` | registered blocks, attributes, supports, styles |

**Terms, generic** (replaces category/tag/woo-category/woo-tag sets)

`wmc/get-terms`, `wmc/save-term` (taxonomy, id?, name, slug, parent, description, meta), `wmc/delete-term`, `wmc/set-object-terms` (ref, taxonomy, terms[], mode: replace/append/remove).

**Media**

`wmc/upload-media` (url or base64 + filename, alt, caption, attach_to), `wmc/set-featured-image` (ref, media_id or 0).

**Revisions and undo**

`wmc/list-revisions`, `wmc/get-revision-diff` (ref, from, to), `wmc/restore-revision`, `wmc/undo-change` (change_id from the write journal; covers meta, options, terms, which revisions do not).

**REST bridge** (instant coverage of everything core and plugins expose)

`wmc/rest-discover` (namespace, search: routes, methods, args) and `wmc/rest-request` (method, route, params, dry_run). Executes with `rest_do_request` as the current user, so route permission checks apply. GET on by default; writes opt-in; deny application passwords, `mcp/*`, `wp-abilities/*`, batch, and any dangerous group that is switched off.

### P1: customization and administration

**FSE and appearance**

| Ability | Key inputs |
|---|---|
| `wmc/list-templates`, `wmc/get-template` | type: template/template_part, id `theme//slug`, source (theme file or database) |
| `wmc/save-template` | id or slug, content or block operations, title, area, post_types |
| `wmc/reset-template` | id (removes DB override, reverts to theme file) |
| `wmc/get-global-styles` | scope: theme/user/merged, path ("styles.color.background") |
| `wmc/update-global-styles` | path + value patches, validated against theme.json schema version |
| `wmc/list-style-variations`, `wmc/apply-style-variation` | name |
| `wmc/list-patterns`, `wmc/get-pattern`, `wmc/save-pattern`, `wmc/insert-pattern` | synced (`wp_block`) and registered; insert takes ref + path |
| `wmc/get-custom-css`, `wmc/update-custom-css` | mode: replace/append |
| `wmc/set-site-identity` | title, tagline, logo, icon, front page, posts page |
| Font library | upload/activate fonts |

`get-blocks`/`edit-blocks` should accept template, template-part, pattern and navigation refs, so one editing model covers all of them.

**Menus, navigation, widgets**

`wmc/get-menu` (full tree), `wmc/add-menu-item`, `wmc/update-menu-item`, `wmc/delete-menu-item`, `wmc/reorder-menu` (menu_id, tree), `wmc/assign-menu-location`; `wmc/get-navigation`/`wmc/save-navigation` for `wp_navigation` in block themes; `wmc/list-widgets`, `wmc/add-widget`, `wmc/update-widget`, `wmc/move-widget`, `wmc/delete-widget` (core REST logic, block widgets included). Fix or remove `update-widget-option`.

**Structured fields**

`wmc/list-field-groups` (ACF, Meta Box, Pods: applies-to, field keys, types, sub-fields), `wmc/get-fields` (ref, formatted or raw), `wmc/update-fields` (ref, values by field name or key; validates type, repeater/flexible row operations; writes through the plugin API, never raw meta), `wmc/save-field-group`, `wmc/save-post-type` and `wmc/save-taxonomy` (persisted registrations owned by this plugin or ACF; opt-in).

**Page builders** (register only when active)

A common interface, one adapter per builder: `wmc/builder-get-tree` (ref: element ids, types, text), `wmc/builder-update-element` (ref, element_id, settings patch), `wmc/builder-insert-element`, `wmc/builder-move-element`, `wmc/builder-delete-element`, `wmc/builder-list-widgets` (controls schema), `wmc/builder-templates`, `wmc/builder-regenerate-css`.

- Elementor: `_elementor_data` (slashed JSON), `_elementor_edit_mode`; prefer the Document save API, clear CSS cache.
- Bricks: `_bricks_page_content_2` (separate header/footer keys); treat code elements as dangerous.
- Divi: shortcodes in `post_content` for Divi 4, block format for Divi 5; detect which.

Until an adapter exists, `inspect-post` must report "builder page, do not write post_content" and `update-post` must refuse `content` for it unless forced.

**Users and comments**

`wmc/get-user`, `wmc/update-user` extended (display_name, bio, url, locale, meta), `wmc/delete-user` requiring `reassign` or explicit `delete_content`, `wmc/create-comment`/`wmc/reply-comment`, `wmc/update-comment`, `wmc/bulk-moderate-comments`, `wmc/save-role`/`wmc/delete-role` (opt-in). Capability changes need `promote_users` and must block self-lockout.

**Updates and maintenance**

`wmc/list-updates`, `wmc/update-plugin`, `wmc/update-theme`, `wmc/update-core` (minor/major), `wmc/update-translations`, `wmc/set-auto-updates`, `wmc/delete-theme`. All opt-in, with a backup check, maintenance mode handling and a post-update loopback health check.

**Settings**

`wmc/list-settings` / `wmc/update-settings` (all registered settings: general, reading, writing, discussion, media, permalinks, privacy, with types); `wmc/get-option` / `wmc/update-option` for others with a deny list (siteurl, home, active_plugins, *_user_roles, secrets) and key-path patching of array options.

**Bulk and scheduling**

`wmc/bulk-update-posts` (ids or query, changes, dry_run first, max batch, job id), `wmc/bulk-trash-posts`, `wmc/get-job`; `wmc/list-scheduled-posts`; `wmc/schedule-cron-event`, `wmc/run-cron-event`, `wmc/unschedule-cron-event` (existing hooks only, opt-in).

### P2: integrations and specialist areas

| Domain | Abilities |
|---|---|
| Forms (CF7, WPForms, Gravity, Fluent, Forminator) | `wmc/list-forms`, `get-form`, `save-form`, `get-form-entries` (personal data: opt-in), `update-form-notification` |
| WooCommerce | attributes and attribute terms CRUD; `create-woo-variation`, `bulk-update-woo-variations`, `generate-variations`; `list-woo-emails`, `update-woo-email`; webhooks CRUD; payment gateways (read, enable; never expose keys); update shipping zone/method and tax rate; shipping classes; product duplicate/export; template overrides list. Route everything through WC CRUD / `wc/v3` for HPOS safety. |
| Rewrite | `get-rewrite-rules`, `test-url-rewrite` |
| Cache | per-URL purge |
| Multisite | `list-sites`, `get-site`, `create-site`, `update-site`, network plugin activation, super-admin only; `site_id` input via `switch_to_blog` |
| Migration and privacy | WXR export/import, personal data export/erase requests |
| Email | `get-mail-status`, `send-test-email` |
| Multilingual | WPML/Polylang: translations list, link, create |
| Backups | restore, delete, off-web-root storage |

---

## 2. Design principles that reduce AI errors

1. **Inspect, then edit.** `wmc/inspect-post` is the required first step. Example:
   ```json
   {"id":42,"post_type":"page","editor":"elementor","content_lives_in":"meta:_elementor_data",
    "post_content_is":"generated fallback, do not edit","template":"elementor_header_footer",
    "meta":{"seo":{"plugin":"rankmath","keys":["rank_math_title"]},"acf":["hero_title"]},
    "edit_with":["wmc/builder-update-element"],"hash":"9f2c..."}
   ```
2. **Make the wrong path fail.** Refuse `post_content` writes on builder pages; refuse raw meta writes to ACF/builder keys and name the right ability.
3. **Patch, do not resend.** Block paths and text replacement with `expected_count`. Full-content replacement stays possible but warns when the new content is much shorter or loses block markup.
4. **Optimistic concurrency.** Reads return a hash; writes accept `expected_hash` and fail with `stale_content`.
5. **Validate blocks honestly.** PHP can check parse/serialize round-trip, registered names and attribute schemas, but cannot run a block's JS `save()`. So `set_attrs` is safe only for dynamic blocks or attributes stored purely in the comment; for static blocks require matching inner HTML and warn. Test edited pages in the real editor for "unexpected content".
6. **Read back after write.** Return `{changed:{field:{before,after}}, unchanged:[], warnings:[], url, edit_url, revision_id, change_id}`, read from storage, not echoed from input.
7. **Dry run.** Default true for bulk, search-replace, delete and templates. Returns the diff and a `confirm_token` bound to it.
8. **One error shape.**
   ```json
   {"success":false,"error":{"code":"wrong_editor","message":"...","field":"content",
     "next_step":{"ability":"wmc/builder-get-tree","params":{"post_id":42}},"retryable":false}}
   ```
   Codes: not_found, forbidden, disabled, invalid_param, stale_content, wrong_editor, needs_confirmation, dependency_missing. One helper for all files; today there are three shapes. Alternatively return `WP_Error` with this data.
9. **Strict schemas.** `additionalProperties:false`, enums, `required`, one naming scheme (`post_id`, `term_id`, `per_page`), an example in each description. Set `meta.annotations` (readonly, destructive, idempotent); none are set today.
10. **Small responses.** `fields[]`, no content in lists, truncation markers, cursors.
11. **Typed tools for common work, REST bridge for the long tail.**

| | Generic REST bridge | Narrow typed abilities |
|---|---|---|
| Coverage | very wide, grows with plugins | only what is written |
| Permissions | core's per-object checks | must be written each time |
| Model error rate | higher (must learn route args) | lower |
| Gaps | builders, meta not in REST, updates, files | fits them |

Do both; the bridge is the fallback. Skills should say "typed tool first".

12. **Improve the MCP surface.** The default server exposes only `discover-abilities`, `get-ability-info`, `execute-ability`, so the model guesses parameters unless it fetches each schema. Use the `mcp_adapter_default_server_config` filter to add about 15 core abilities to `tools` (site-context, inspect-post, query-posts, get-post, update-post, get-blocks, edit-blocks, get-meta, update-meta, get-terms, upload-media, rest-discover, rest-request). Add `group`, `search` and `detail` to discovery (a plugin-owned `wmc/find-ability`, since the bundled adapter should not be forked). Register integration abilities only when the plugin is active. Check the tool limits of target clients.
13. **Shorter instructions.** Replace the hand-maintained list of names in `wmc_get_system_prompt()` with rules (workflow, safety, error handling) plus a group list generated from the registry. It already mentions `wmc/bulk-update-product-status`, which is not registered.

### Consolidation

| Now | Target |
|---|---|
| get/create/update/delete for post and page | generic post tools with `post_type` |
| category, tag, woo category, woo tag sets | `get-terms` / `save-term` / `delete-term` |
| get/update-post-seo-meta, get/update-page-seo-meta, get/set-post-seo | `get-seo` / `set-seo` (object_type post or term) |
| set-open-graph, set-twitter-card, set-canonical-url, set-post-robots, set-focus-keyword, exclude-from-sitemap | fields of `set-seo` |
| bulk-set-focus-keywords, bulk-set-robots, bulk-update-seo | `bulk-set-seo` |
| get-post-slug, set-post-slug, get/set-category-slug | get/update post and term (optional redirect on slug change) |
| get-post-meta, update-post-meta, woo product meta pair | `get-meta` / `update-meta` |
| update-media, bulk-update-media, delete/bulk-delete | one tool taking `items[]` |
| get-media, search-media | `query-media` |
| duplicate get-options/update-option/manage-redirects | one registration each |
| assign-role, update-user role | `update-user` |

Keep old names for one major version as thin aliases, hidden from discovery, returning a `deprecated_use` warning. Release as 4.0.0.

---

## Safety model (applies to all phases)

- **Tiers:** read / write / destructive / dangerous. Dangerous (PHP exec, file write/read, WP-CLI, DB search-replace, installs and updates, user and role changes, arbitrary options, REST writes, custom code, form entries) is **off by default**, including on upgrade, enabled per item in settings, optionally locked by a `wp-config.php` constant such as `WMC_ALLOW_DANGEROUS`. Change `is_ability_enabled()`: today an empty config enables everything and unknown keys follow different rules depending on whether config was saved.
- **One choke point:** a single `WMC_Registry::register()` wrapping execute with: toggle, capability, object check, schema, journal, error shaping. No callback does its own gating.
- **Object-level checks:** `edit_post`, `delete_post`, `publish_post`, `read_post`, `edit_term`, `edit_user`, `promote_user`, `edit_comment`, `edit_post_meta`; per ID in bulk calls.
- Respect `DISALLOW_FILE_EDIT` / `DISALLOW_FILE_MODS`. Never return secrets (redact options, wp-config). Backups outside the web root.
- SSRF: use `wp_safe_remote_get` / `reject_unsafe_urls` for URL imports.
- Append-only audit log of writes (user, ability, object, before/after).
- Treat site content (comments, form entries, imported products) as untrusted in instructions, so text inside it cannot direct the model to dangerous tools.

---

## 3. Skills and instructions

### Update existing (13)

| Skill | Change |
|---|---|
| all SEO skills | new `get-seo`/`set-seo` names, `inspect-post` first on builder pages, read-back check |
| site-wide-seo-health-check, indexability-audit | `action=read`; use `query-posts` not full-content `get-posts` |
| meta-bulk-optimizer | `missing:[...]` not `fields=all`; dry_run; batch size |
| on-page-seo-audit, schema-markup-builder | headings and links from rendered content or block outline, so builder pages are not judged empty |
| image-seo-fixer | `compress-images` only regenerates thumbnails; fix the claim or add real compression |
| slug-permalink-audit, broken-link-redirect-fixer | slug change with redirect option; redirects toggle |
| error-log-diagnostics | logs may be disabled; updates list |
| woocommerce-product-seo-optimizer, weekly report | generic term tools, WC CRUD |

### Add

| Skill | Teaches |
|---|---|
| `wordpress-content-editing` (core) | inspect, choose tool by editor type, patch, verify, undo |
| `gutenberg-block-editing` | block paths, static vs dynamic, valid markup examples |
| `meta-and-custom-fields` | where data lives: core field vs meta vs option vs ACF vs builder |
| `site-editor-theming` | templates, parts, global styles, patterns, reset |
| `elementor-editing`, `bricks-editing`, `divi-editing` | one per adapter, shipped with it |
| `menus-widgets-navigation` | classic vs block theme |
| `safe-bulk-changes` | query, dry run, sample, confirm, apply, verify, undo |
| `plugin-theme-core-updates` | backup, one at a time, health check, rollback |
| `woocommerce-catalog`, `woocommerce-orders` | variations, attributes, refunds with confirmation |
| `forms-management` | with personal-data caution |
| `rest-bridge-fallback` | when and how |

Also package `skills/` as an installable plugin, expose the key ones as MCP prompts/resources (the adapter supports both) so non-Claude clients get them, and add a CI check that every `wmc/...` name and parameter in skills and the system prompt exists in the registry.

Update `CLAUDE.md`: it refers to a `Plugin/` directory that does not exist; replace the manual checklist (settings array, default config, counts, prompt list) with "declare once in the module"; add wp_slash, object capability, strict schema and test requirements.

---

## 4. Phased implementation

### File structure

```
wordpress-mcp-connector.php        bootstrap only
includes/
  core/        class-registry.php, class-permissions.php, class-response.php,
               class-settings-store.php, class-journal.php, class-target-resolver.php
  admin/       class-settings-page.php (rendered from module metadata), assets/
  modules/
    discovery/  content/  meta/  terms/  media/  blocks/  site-editor/
    menus/  widgets/  users/  comments/  settings/  updates/  system/
    developer/ (dangerous)  seo/  rest-bridge/
  integrations/ woocommerce/  acf/  elementor/  bricks/  divi/  forms/  multisite/
  instructions/ system-prompt.php
skills/   tests/ (unit, integration, e2e)   .wp-env.json   blueprint.json
```

Each module: `class-<name>-module.php` (declarations: slug, schema, tier, toggle, capability, availability check, callback) plus service classes; aim below about 500 lines per file. Registry drives the settings page, counts, defaults and the prompt group list.

### Phases

| Phase | Scope | Exit criteria |
|---|---|---|
| 0 (3.7.x, about 1 week) | S1-S6, E1-E3, E5-E7, E10; object caps; dangerous off by default; add `get-post` | permission-matrix and slashing tests pass |
| 1 (3.8, 2 weeks) | test harness, registry/response/permissions core, move existing abilities without behaviour change (snapshot names and schemas first) | same ability list, same results |
| 2 (4.0, 3 weeks) | inspect-post, generic content/meta/terms, block editing, revisions/journal, REST bridge (read), direct tools, aliases, core skills | end-to-end edit scenarios pass |
| 3 (4.1, 3 weeks) | FSE, patterns, menus/widgets, media upload, users/comments, settings, REST writes | block theme and classic theme fixtures |
| 4 (4.2, 3-4 weeks) | ACF, Elementor, then Bricks, Divi (need licences) | builder pages still open in the builder after edits |
| 5 (4.3+) | updates, bulk/jobs, cron, Woo extras, forms, multisite | multisite and Woo CI jobs |

Durations are rough estimates for one developer with AI help.

### Testing on real WordPress

- **wp-env** (Docker, main path): `.wp-env.json` with a pinned WP (6.9 and latest), this plugin, WooCommerce, ACF, Elementor, one SEO plugin; `npx @wordpress/env start`; run PHPUnit in the tests container (`wp-env run tests-cli ...`, plugin cwd). Add a second config for multisite.
- **WordPress Playground** (quick, no Docker): `npx @wp-playground/cli server` with a `blueprint.json` that mounts the plugin and seeds fixtures. It uses SQLite, so verify DB search-replace, backups and raw SQL on MySQL (wp-env) only.
- **Protocol e2e:** application password on the test site, then MCP Inspector or a script calling `/wp-json/mcp/mcp-adapter-default-server` (initialize, tools/list, execute-ability). Proxy for stdio clients: `@automattic/mcp-wordpress-remote`.
- **Test types:**
  - permission matrix: every ability as anonymous, subscriber, contributor, author, editor, admin, including another user's objects;
  - toggle test: every ability returns `disabled` when off;
  - round trip: backslashes, unicode, emoji, serialized and nested meta, mixed-case keys;
  - block parse/serialize identity on a fixture corpus; Playwright opens edited pages and checks for invalid-block notices;
  - schema contract: unknown parameter fails; output matches output_schema;
  - AI evals: about 30 natural-language tasks ("change the hero heading on About") scored on correct end state, wrong-tool calls and call count, run before and after each phase.
- CI: PHP 7.4 (the declared minimum; the code uses `fn`, `str_starts_with` is polyfilled by WP) to 8.4, PHPCS with WordPress standards, PHPStan, Plugin Check.

### Decisions for the owner

1. Dangerous tools off by default on upgrade (breaks current behaviour; recommended).
2. Tracking ping: remove or opt-in.
3. Accept a 4.0 rename with aliases.
4. Builder priority and licences for testing.
