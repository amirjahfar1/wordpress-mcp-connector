# Why the AI fails to update meta and content (WordPress MCP Connector 3.7.0)

Read-only analysis. Nothing was run or edited. Marks:
- **[R]** verified by reading this project's code.
- **[R+C]** code read here; the conclusion also relies on WordPress/WooCommerce core behaviour that was not re-read in this session.
- **[S]** suspected (third-party plugin or MCP client behaviour). Test before relying on it.

Paths are relative to the project root. `abilities`, `seo`, `adv`, `woo` = `includes/abilities.php`, `seo-abilities.php`, `advanced-abilities.php`, `woocommerce-extended.php`.

## The short answer
The AI is flying blind. It has to guess parameter names, wrong names are dropped without a word, many failures come back as success, several writes go to places nothing reads, and no write returns the stored value so it could notice.

---

## A. Systemic causes (fix these first)

### A1. Every plugin failure reaches the AI as success [R]
`mcp-adapter-lib/Abilities/ExecuteAbilityAbility.php:132-145` wraps any non-`WP_Error` result as `{success:true, data:...}`. The plugin's callbacks never use `WP_Error` for failures; they return `{success:false, message}`. `Handlers/Tools/ToolsHandler.php:221-230` only sets `isError` for top-level `success:false` with an `error` string. So "Post not found", "disabled", "duplicate title", "option not allowed" all arrive as top-level success, `isError:false`.

**Fix (one place per register helper: abilities:41, adv:11, woo:22, seo:12, import-abilities.php:12):** wrap `execute_callback`.
```php
$cb = $args['execute_callback'];
$args['execute_callback'] = function( ...$a ) use ( $cb ) {
    $r = $cb( ...$a );
    if ( is_array( $r ) && isset( $r['success'] ) && false === $r['success'] ) {
        $msg = $r['message'] ?? $r['error'] ?? 'Operation failed';
        if ( ! empty( $r['existing_id'] ) ) $msg .= ' (existing_id ' . $r['existing_id'] . '; use the update ability)';
        if ( ! empty( $r['how_to_enable'] ) ) $msg .= ' ' . $r['how_to_enable'];
        return new WP_Error( 'wmc_failed', $msg, $r );
    }
    return $r;
};
```
Put it in one shared function and call it from all five helpers.

### A2. Unknown or misspelled parameters are silently ignored [R+C]
No schema sets `additionalProperties:false` (grep of `includes/`: none), so core validation accepts any extra key. Examples that all "succeed":
- `wmc/set-post-seo` with `meta_title` (the name the legacy `update-post-seo-meta` uses) -> "SEO data updated for 0 field(s)", `success:true` (seo:850-873).
- `wmc/update-post` with `excerpt`, `tags`, `slug`, `meta`, `featured_image` -> "Post updated successfully" (abilities:301-331, 1474-1534). Only `id` sent: same.
- `wmc/get-posts` with `search` -> 50 newest posts (see C1).

**Fix:** in the same wrapper set `additionalProperties:false` on every input schema of type object; in each update callback return `WP_Error('nothing_to_update', 'No recognised field. Accepted: ...')` when the change list is empty; return `updated` and `ignored`.

### A3. The AI is never told the real parameter names [R]
- Only 3 MCP tools exist (`discover-abilities`, `get-ability-info`, `execute-ability`; `Servers/DefaultServerFactory.php`). `parameters` is an untyped object (`ExecuteAbilityAbility.php:57-61`).
- The instructions say the opposite: "exposes all ... as MCP tools ... Just call the appropriate tool" (`wordpress-mcp-connector.php:253`) and never say "call get-ability-info before the first use of an ability".
- Four overlapping SEO write paths with different names: `set-post-seo` (`seo_title`), `update-post-seo-meta` / `update-page-seo-meta` (`meta_title`, `page_id`), `bulk-update-seo`, `update-post-meta`. The legacy four (abilities:3227-3348) are not in the prompt but show up in discovery.

**Fix:** state in the prompt: "Abilities are not tools. Call execute-ability with ability_name + parameters. Before first use of an ability, call get-ability-info; never guess parameter names." Delete (or set `mcp.public=false` on) the four legacy SEO abilities.

### A4. Instructions are probably cut off before the important part [S]
The prompt is about 6.6 KB. Claude Code truncates MCP server instructions at about 2 KB. The cut falls inside the WooCommerce product list, so the whole SEO section and all "Key Rules" may never arrive. The `skills/*` files are not sent to MCP clients at all (no PHP references them) [R].

**Fix:** put the rules first (how to call, get-ability-info, detect-seo-setup, where content lives, verify after write), keep under 2 KB, move the ability list to discovery. Put per-ability guidance into each ability `description`. Expose key skills as MCP prompts if wanted.

### A5. No write is verified or returns what was stored [R]
`update_post` returns status/date only (abilities:1527-1534); `update_page` same (1723-1729); `update_post_meta_val` ignores the return value (adv:991-992); `set_post_seo` lists parameter names, not stored values or meta keys (seo:867-873); Woo updates return a message only.

**Fix:** after writing, read back and return `{meta_key, old_value, stored_value, changed}` (or new content length/hash and `post_modified`), and `WP_Error` if stored differs from intended.

---

## B. Writes that corrupt or land nowhere

### B1. Missing `wp_slash` damages content, meta and schema [R+C]
`includes/` contains no `wp_slash` call. `wp_insert_post`, `wp_update_post`, `update_post_meta`, `update_term_meta` all strip one level of backslashes.
- Content (abilities:1433, 1510, 1644, 1711): Gutenberg block attributes such as `<`, `-`, `&`, code samples, regex, LaTeX are broken. Reading a block page and saving it back can produce "This block contains unexpected or invalid content".
- Meta (adv:991, woo:1114): JSON values (for example `_elementor_data`) become invalid.
- Schema (seo:1045): `wp_json_encode` output is unslashed, so any quote or newline in an FAQ answer makes the stored JSON invalid and non-ASCII text turns into `u00e9`. The response shows the good object and says success; the page prints `null` (seo:1625).

**Fix:** `wp_insert_post( wp_slash( $post_data ), true )`, `wp_update_post( wp_slash( $post_data ), true )`, `update_post_meta( $id, $key, wp_slash( $value ) )`, `update_post_meta( $id, '_wmc_schema_markup', wp_slash( wp_json_encode( $schema ) ) )`.

### B2. Page builders and site editor are not handled at all [R]
No mention of Elementor, Divi, Bricks, `parse_blocks`, `wp_template`, `wp_block`, `wp_navigation` or ACF functions in the content code.
- Elementor page: `update-page` writes `post_content`, the site renders `_elementor_data`, result is "success" and no visible change [R+C].
- Divi: content is shortcodes; replacing with plain HTML destroys the layout [S]. Bricks: content lives in Bricks meta, `post_content` is ignored [S].
- FSE: no ability for templates, template parts, patterns, navigation or global styles. Editing theme files does nothing when a DB-customised template overrides them [R+C].
- `get-seo-audit` and `get-broken-links` read `post_content` only, so builder pages look empty (seo:884, adv:1033).

**Fix:** add `wmc/get-content` returning `{editor: classic|blocks|elementor|divi|bricks, where_content_lives, raw, blocks|elements}`. In `update-post/page`, if a builder is detected and `content` is given, return an error naming the right ability (unless `force`). Add element/block level update abilities (Elementor: edit `_elementor_data` by element id, then `\Elementor\Plugin::$instance->files_manager->clear_cache()`), and get/update abilities for `wp_template`, `wp_template_part`, `wp_block`, `wp_navigation`.

### B3. SEO writes that nothing reads [R unless marked]
| Case | Where | Effect |
|---|---|---|
| No SEO plugin: `_wmc_seo_*`, `_wmc_og_*`, `_wmc_tw_*`, `_wmc_canonical_url` | seo:126-141 | Only `_wmc_schema_markup` has a front-end hook (seo:1619). Titles, descriptions, canonical, noindex never appear; success returned |
| `exclude-from-sitemap` | seo:1293; keys 92,108,124,140 | No code reads `_wmc_sitemap_exclude`; the Yoast/Rank Math/AIOSEO key names also look non-existent [S] |
| `card_type` -> `_wmc_tw_card_type` | seo:1017 | Never read |
| AIOSEO post and term fields | seo:110-125, 730-732, 789-791 | AIOSEO 4+ keeps data in its own tables (`aioseo_posts`, `aioseo_terms`), not meta [S, high confidence] |
| Yoast robots via `set-post-seo` or `update-*-seo-meta` | seo:857, abilities:3447, 3575 | A string like `noindex,nofollow` goes into `_yoast_wpseo_meta-robots-noindex`, which expects `1`/`2` |
| Rank Math robots via the same paths | seo:862, abilities:3460, 3588 | Stored as string; Rank Math expects an array [S: may error on the front end] |
| Yoast `noarchive` | seo:1454-1456 | Not written, but reported as set |
| Rank Math Twitter fields | seo:89 | Ignored while "use Facebook data for Twitter" is on [S] |
| Yoast term SEO | seo:765-781 | Raw option write; front end may keep the old indexable until the term is saved [S] |
| `bulk-update-seo` with no plugin | adv:1005 | Writes Yoast keys, but `get-post-seo` reads `_wmc_*`: read-back shows empty |
| `create-woo-review` | woo:1566 | Default `comment_approved='approve'` is stored literally, so the review is invisible (the prompt itself says `'1'` is required) [R+C] |
| `moderate-comment` status `trash` | abilities:1139 vs 2492-2500 | Description offers trash; the map lacks it, so the comment is just unapproved |
| `update-widget-option` | abilities:3033-3048 | See D1 |

**Fix:** one shared SEO writer keyed by plugin that (a) converts robots to the right format per plugin, (b) uses the plugin's API (`AIOSEO\Plugin\Common\Models\Post`, `WPSEO_Taxonomy_Meta::set_values`), (c) returns an error for unsupported fields. With no SEO plugin, either add `wp_head`/`document_title_parts`/`wp_robots` output or refuse. Map review status to `1/0`.

### B4. Contradictory SEO guidance [R]
- Plugin detection order differs: the prompt helper and legacy abilities prefer Yoast (wordpress-mcp-connector.php:226, abilities:3355); the new SEO code prefers Rank Math (seo:69).
- `detect-seo-setup` says Yoast term meta is `term_meta` (seo:692) while the code and prompt say `wp_options`.
- `set-term-seo` description omits that taxonomy must match; "Term not found." gives no hint (default `category`, seo:757).
- `get-post-seo` returns `robots` as `"1"`, a string or an array depending on plugin, undocumented.

**Fix:** one `detect_seo_plugin()`; correct `storage`; error text "Term 12 is product_cat; pass taxonomy=product_cat"; normalise robots to `{noindex,nofollow}`.

---

## C. Finding and editing content

### C1. The AI cannot reliably find or read the target [R]
- `get-posts` description promises "search, and filtering"; neither schema nor code has it (abilities:178-201, 1349-1357). No slug, URL, category or id lookup, and no single-post read.
- `get-pages` has no search or status; drafts are not returned (abilities:1567-1573) [R+C], although `create-page` defaults to draft. The AI then retries create and hits "already exists".
- Lists return the full content of up to 100 items; large output gets truncated, and writing truncated content back destroys the rest [S].

**Fix:** add `search`, `slug`, `id`, `category`, `status:any` to both; omit content from lists (`include_content:false`); add `get-content` by id/URL.

### C2. Only whole-field overwrite; no partial edit [R]
`content` replaces everything (abilities:1482-1483, 1683-1684); `write-file` overwrites or appends only (adv:877-878); `read-file` can return only the first N lines (adv:864-866). The only partial tool is database-wide `search-replace-db`.
**Fix:** add `wmc/replace-in-content {post_id, find, replace, expect_count:1}` and `append`/`prepend`/block-index operations; same for files. Fail with the match count when it differs. Create a revision/backup and return its id.

### C3. Fields that cannot be set, silently dropped [R]
- Posts: no excerpt, tags, slug, author, featured image on update. Pages: no excerpt, parent, template, menu order, featured image (the settings card claims parent pages, `settings.php:57`).
- No ability sets a featured image on an existing post from an existing media ID (only at upload time, abilities:2054, or raw `_thumbnail_id`).
- `update-media` has no `caption` (bulk does).
- Categories/tags: no slug or parent; no term-meta or user-meta ability.
- Menus: no add/update/remove item ability; `get-menus` returns titles without URLs (abilities:2900).
- Woo product update: no categories, tags, images, attributes, slug, weight, dimensions, stock status, manage stock.

**Fix:** add these fields to the schemas and callbacks, plus `set-featured-image`, menu item and term meta abilities.

---

## D. Destructive or wrong-target writes

- **D1 [R]** `update-widget-option` (abilities:3039) does `update_option('widget_'.$widget_id, $option_value)` and ignores `option_key`. `text-2` creates an unused `widget_text-2` option (no-op); `text` replaces all text widgets with one value; omitted value writes null. `get-sidebars` does not list widgets, so IDs cannot be found (3016-3023). Fix: parse `base-N`, update `$instances[N][option_key]`, require the value, list widgets.
- **D2 [R]** `update-post-meta` without `meta_value` and without `delete:true` empties the field and says "Meta updated" (adv:991; not required at 347). Fix: error if `meta_value` is missing.
- **D3 [R]** `update-media` never checks the post type (abilities:2102-2114): a wrong ID rewrites a page's title and content via `description`. Fix: require `attachment` (bulk already does).
- **D4 [R]** `manage-robots-txt`/`manage-htaccess` write without `content` empties the file (adv:1063, 1076-1078). Require non-empty content and back up first.
- **D5 [R]** `update-theme-mod` without `mod_value` stores null and reports success (abilities:3211).
- **D6 [R]** `update-woo-variation` never checks that the ID is a variation of `product_id` (woo:1188-1199).

---

## E. Meta and custom fields

- **E1 [R]** `sanitize_key()` on meta keys (adv:973, 986; woo:1101, 1114) lowercases and strips characters. Writing `Subtitle` or `my.key` creates a different key and reports success; reading returns empty. Fix: use the key as given (`wp_unslash` + trim), block only disallowed keys.
- **E2 [R+C]** No existence check in `update_post_meta_val` (adv:984-993) or `update_product_meta` (woo:1112-1116): a wrong ID writes orphan meta with success.
- **E3 [R]** Missing key reads as `value:""`, `success:true` (adv:973). Return `exists` via `metadata_exists()`.
- **E4 [R]** `meta_value` / `option_value` have no `type` or description (adv:344, woo:244). The AI sends JSON as a string or serialized PHP. `get-woo-product-meta` returns raw serialized strings (woo:1107); writing one back double-serializes it [R+C]. Fix: type union, `maybe_unserialize` on read, `value_format: string|json` on write, reject serialized input.
- **E5 [R+C]** `get-post-meta` claims ACF support (adv:319) but uses raw meta. New ACF fields lack the `_name` field-key reference and repeaters/flexible fields cannot be written sensibly. Fix: use `get_field_objects()` / `update_field()` when ACF is active.
- **E6 [R+C]** `update-woo-product-meta` bypasses WooCommerce CRUD: writing `_regular_price` or `_stock` does not refresh `_price` or lookup tables. Fix: reject core keys with "use update-woo-product".
- **E7 [R]** `get/update-post-meta` require `manage_options` (adv:331, 351) while `set-post-seo` needs `edit_posts`; use `edit_post` on the object.

---

## F. WooCommerce and settings no-ops

- **F1 [R+C]** `update-woo-product`: a sale price >= regular price is silently cleared by WooCommerce; setting prices on a variable parent has no visible effect (woo parent prices come from variations). Response echoes neither (abilities:4154-4159). Return the stored prices and error in both cases.
- **F2 [R+C]** `get-woo-settings` has no input schema but reads `group` (woo:912-919, 1803): passing `group` is rejected by core, so only "general" is ever readable. `get-woo-product-categories` likewise cannot take `per_page`/`hide_empty` and is capped at 50 (woo:104-111, 1017).
- **F3 [R]** Duplicate names change which schema applies: `get-options` and `update-option` in `abilities.php` register first, so the `adv` versions (keys, search, any option) never exist. `{search:"..."}` returns the default blog options with success; most options cannot be updated. `manage-redirects` resolves to the `adv` version, which reports "Redirect deleted" when nothing matched and never validates `from`/`to` (adv:943-966). Fix: keep one of each.
- **F4 [R+C]** `update-option` compares `get_option() === input` (abilities:2809): re-saving an unchanged integer gives `success:false` with message "Option updated successfully".
- **F5 [R+C]** `wp_insert_category`/`wp_update_category` return 0, not `WP_Error`, so `is_wp_error` misses failures and `create-category` returns `id:0, success:true` (abilities:1802-1819, 1842-1854). Pass `$wp_error=true`. Tag/category update and delete failures also return no message (1868, 1963, 1987).
- **F6 [R]** Product category update runs `sanitize_text_field` on description, stripping existing HTML (woo:1055). Use `wp_kses_post`.
- **F7 [R]** Bulk abilities return top-level `success:true` even when every item failed (abilities:2406, 2446; seo:1420, 1492; adv:1024). `assign-woo-product-categories`, which the prompt recommends, is fatal (woo:1213; already reported).

---

## G. Errors, prompt and skills

- **G1 [R]** Errors do not say what to do next ("Post not found.", "Failed to delete post", bare `success:false`). Add the next step: "Post 12 not found. Call wmc/get-posts with search." Disabled messages in `abilities.php:26-33` do not name the toggle.
- **G2 [R]** Prompt lists `wmc/bulk-update-product-status`, which is not registered (wordpress-mcp-connector.php:289). It has no section on content vs meta vs builder, excerpt, featured image, or verification.
- **G3 [R]** Many descriptions are one line and many parameters have no description (`update-page`, category/tag/media/comment abilities: abilities:476-490, 607-613, 864-872).
- **G4 [R]** Skill errors: `manage-robots-txt`/`manage-htaccess` `action=get` is not in the enum (use `read`); `posts-missing-seo` has no `fields` param; `get-404-logs` has no hit counts; `get-broken-links` checks internal links only; `compress-images` only regenerates thumbnails.

## Suggested order
1. A1 + A2 (one shared wrapper) and B1 (`wp_slash`). Small changes, largest effect.
2. D1-D5.
3. A3/A4: rewrite the prompt, remove duplicate and legacy abilities.
4. A5 read-back, C1 read/search.
5. B3 SEO writer, E meta.
6. B2 builders and C2 partial edit.

Quick tests to confirm the [S]/[R+C] items: send `meta_title` to `set-post-seo`; save an FAQ schema containing quotes and view the page source; round-trip a block containing `&`; update an Elementor page; check the instructions text the client actually received.
