# MCP Adapter analysis: WordPress MCP Connector (plugin 3.7.0) vs upstream 0.7.3

Method: read-only. Nothing was executed from the project or upstream; a small text-scanning script (in the scratchpad) counted ability definitions. **[V]** = verified by reading code. **[S]** = suspected or from general knowledge, needs a live test.

Paths are relative to the project root unless prefixed `up:` (upstream clone).

## 0. The biggest error sources are in our code, not the adapter

Upgrading alone will not cut AI errors much. Fix these too.

| # | Finding | Evidence | Effect on the AI |
|---|---------|----------|------------------|
| 1 | Instructions say every `wmc/*` ability is an MCP tool: "Just call the appropriate tool". Only 3 meta-tools exist, and their names use hyphens (`mcp-adapter-execute-ability`), not slashes. | `wordpress-mcp-connector.php:253-258`; `up:`/lib `DefaultServerFactory` tools list; `McpNameSanitizer` [V] | Calls to non-existent tools |
| 2 | Failures are reported as success. Callbacks return `{success:false, message:...}`; the adapter flags an error only for `{success:false, error:string}` or `WP_Error`. Via execute-ability the model gets `success:true, data:{success:false}`. | `includes/abilities.php:26-35` (disabled), many in `woocommerce-extended.php`, `advanced-abilities.php`, `seo-abilities.php`; lib `ToolsHandler`, `ExecuteAbilityAbility::execute` [V] | Model believes an action happened |
| 3 | Three names are registered twice; the second registration is rejected by core. `wmc/get-options`, `wmc/update-option` (`abilities.php:2693,2717` win over `advanced-abilities.php:113,130`), `wmc/manage-redirects` (`advanced-abilities.php:297` wins over `seo-abilities.php:448`). 169 calls, 166 unique (header says 171). | [V] (core rejection is [S] as core is not in the repo) | The losing schema and features do not exist |
| 4 | Instructions name `wmc/bulk-update-product-status`, which is not registered. Four registered abilities are unlisted (`get/update-post-seo-meta`, `get/update-page-seo-meta`). | `wordpress-mcp-connector.php:289` [V] | Hallucinated call |
| 5 | No ability sets `annotations`. No schema sets `additionalProperties:false`. 127/169 `output_schema` are bare `{type:object}`. 136 parameters are a type only, no description. 55 descriptions are under 40 chars. | scan [V] | No read/destructive hints; misspelled parameters are silently ignored [S: core validator behaviour]; guessed values |
| 6 | Disabled and WooCommerce-absent abilities are still registered and discoverable. | `woocommerce-extended.php:37-47`, `abilities.php:3895` [V] | Model picks tools that cannot work |
| 7 | 10 abilities have no `input_schema`. Passing any argument to them is rejected by core. | e.g. `abilities.php:2821,2961,3055,3093` [V list; rejection S] | Avoidable errors |

Security items noticed in passing (not adapter scope, but they matter before widening access):
- `get-posts`, `get-pages`, `get-categories`, `get-tags` use `permission_callback => fn() => true` (`abilities.php:174,386,544,663`). `get_posts` accepts any `status` and returns full content (`abilities.php:1349-1379`). Transport needs only `read`, so a subscriber can read drafts and private posts. [V]
- `execute-php`, `write-file`, `run-wp-cli` are MCP-public and their callbacks check no settings toggle (`advanced-abilities.php:96,222,260,660-918`). Admin capability only. [V]
- Plugin sends admin email and site data to `aamirali.com/track.php` on activation and weekly (`wordpress-mcp-connector.php:472-533`). [V] Confirm this is intended and disclosed.

## 1. Which version is bundled

**0.5.0.** `mcp-adapter-lib/Core/McpAdapter.php:28` says `VERSION = '0.5.0'` [V]. Consistent markers [V]: `wordpress/php-mcp-schema` v0.1.1 (`vendor/composer/installed.json`); protocols 2025-11-25 / 2025-06-18 / 2024-11-05; no `resources/templates/list`, no `meta.public` (0.6.0); `ability_not_public_mcp` still present (removed 0.7.1). Whether it is byte-identical to the 0.5.0 release is unchecked (the clone is shallow, no tags) [S].

**The running version may differ.** `wordpress-mcp-connector.php:36` skips our copy if `WP\MCP\Core\McpAdapter` already exists. WooCommerce, I believe, ships its own copy of the adapter through Jetpack Autoloader, and it loads before `wordpress-mcp-connector` alphabetically [S]. On such sites we may be running Woo's version. Check `McpAdapter::VERSION` and `ReflectionClass(...)->getFileName()` on a live site (add both to `wmc_diagnose_callback`).

## 2. What upstream has that we lack

| Upstream change | Effect on AI error rate |
|---|---|
| 0.7.1: unknown ability returns up to 3 closest names (`up:includes/Abilities/AbilityNameSuggester.php`), no suggestion across read/write direction [V] | **High** for the meta-tool design: one-step self-correction instead of guessing |
| 0.7.2: input prepared and validated before permission check (`AbilityPermissionChecker`) [V] | Medium: clear validation errors rather than permission or PHP errors. Late `mcp_adapter_pre_tool_call` repairs no longer work (we have none) |
| Argument normalizer honours top-level `default` and turns null/`{}` into a valid value (`AbilityArgumentNormalizer`) [V] | Medium: zero-argument calls stop failing |
| 0.7.0: wire validation against exact MCP schemas; invalid components are omitted and logged; invalid handler output becomes `-32603` [V] | Low-medium: fewer client-side schema rejections; a bad tool silently disappears, so check `wp mcp-adapter list` |
| 0.7.0: MCP 2026-07-28 (sessionless, `server/discover`, elicitation via `McpInputRequired` for direct non-ability tools) [V] | Low now (client support [S]); later usable for confirm-before-destroy |
| 0.7.0: `structuredContent` omitted for list results under 2025; `get-ability-info` returns `{}` for empty schema [V] | Low: fewer malformed responses |
| 0.6.0: `meta.public: true` abilities exposed unless `meta.mcp.public` opts out [V] | Widens coverage to other plugins' and core abilities. Review what becomes reachable |
| 0.6.0: default abilities registered even if another plugin initialised the Abilities API early. Bundled 0.5.0 hooks them inside `init()` at `rest_api_init` [V] | **High when it hits**: the 3 meta-tools go missing |
| 0.6.0: `_meta` and `mimeType` preserved, empty arguments normalised, `resources/templates/list` [V] | Low |
| 0.6.0/0.7.x sessions: per-blog on multisite, concurrency retries, 4 KiB init limit, oversized map cleanup, missing version header accepted [V changelog] | Fewer dropped sessions (not argument errors) |
| Security: direct PHP execution blocked, fail-closed on malformed `meta.mcp`, hidden abilities indistinguishable from unknown [V] | No direct effect on errors. No explicit security advisory in the changelog |
| 0.7.3: `open_world` annotation maps to `openWorldHint` [V] | Helps once we add annotations |

**Already present in 0.5.0** [V], so no upgrade needed to use them: annotation mapping (`readonly`, `destructive`, `idempotent`), resources and prompts from abilities (`meta.mcp.type`), custom servers (`create_server` in `mcp_adapter_init`), direct tools (list ability names in a server's `tools`), `mcp_adapter_initialize_response` and tool filters, instructions from `server_description`. Our plugin uses none of them except the description. **The largest AI-side gains are available before any upgrade.**

**Upstream does not have:** `tools/list` pagination (returns everything) [V]; an Origin check in the adapter itself (grep found none) [V]; automatic exposure of abilities as direct tools on the default server [V].

## 3. How to upgrade safely

### Requirements
- WP 6.9+ (0.6.0 onward); PHP 7.4+ (`up:mcp-adapter.php`, `composer.lock`) [V]. Our activation check already requires 6.9 (`wordpress-mcp-connector.php:500-507`), but the header lacks `Requires at least` / `Requires PHP`.

### Options
| Option | Assessment |
|---|---|
| **A. Depend on the official plugin** (`Requires Plugins: mcp-adapter`), delete `mcp-adapter-lib/` and `vendor/` | **Recommended.** Upstream's stated direction; one copy, updates independent of us. Cost: users install a second plugin. Confirm the wordpress.org slug is live before using the header [S: changelog implies it] |
| B. `composer require wordpress/mcp-adapter:^0.7.3` + `automattic/jetpack-autoloader` | Works and arbitrates versions, but deprecated: logs `_deprecated_function` (`up:includes/Core/McpAdapter.php`, `check_plugin_loaded`) [V] |
| C. Copy 0.7.3 files over `mcp-adapter-lib/` | **Do not.** Breaks as below, and our hand-rolled autoloader cannot arbitrate versions |

### Breakage our code would hit
| Location | Problem |
|---|---|
| `wordpress-mcp-connector.php:39-49` | Autoloader maps `WP\MCP\X` to `mcp-adapter-lib/X.php`; upstream uses `includes/X.php` [V] |
| `wordpress-mcp-connector.php:37` + `vendor/` | Schema is v0.1.1; upstream needs `^0.2.0` with a different API (record classes). New lib on old vendor is fatal [V] |
| `composer.json` `autoload.files` | Lists the main plugin file. Running `composer install`/`dump-autoload` would make `vendor/autoload.php` include it again, a likely "cannot redeclare" fatal. The current `vendor/` was evidently not generated from this file [V that it is listed; fatal S]. Remove the block |
| `composer.json` `require-dev.phpcs` | Not a valid package name; `composer install` should fail [S] |
| `.gitignore:3` | `vendor/` is ignored, so a fresh clone lacks `vendor/autoload.php` and line 37 fatals [V] |
| `wordpress-mcp-connector.php:52-56` | Manual `McpAdapter::instance()`. Harmless; under option A keep only as a guarded no-op or remove |
| `wordpress-mcp-connector.php:203-207` | `mcp_adapter_default_server_config` still exists, keys unchanged [V]. No change needed |
| `includes/settings.php:871`, README, SETUP | Route `/wp-json/mcp/mcp-adapter-default-server` unchanged [V] |
| `includes/` abilities | `wp_register_ability` usage needs no change (0.7.0 guide, "What does not change") [V]. We use none of the removed DTO, validator or transport APIs [V, grep] |

### Coexistence
- Today, if the official plugin loads first, line 36 defers to it. If it loads after us (renamed folder, mu-plugin, network order), upstream classes mix with our 0.5.0 ones, possible fatal [S].
- Under option A: no loader code at all. At `plugins_loaded`, if the class is missing or `version_compare( McpAdapter::VERSION, '0.7.3', '<' )`, show an admin notice. A Woo-bundled copy can satisfy `class_exists` while being old; with the canonical plugin active, Jetpack Autoloader picks the newest (0.7.1 note) [V changelog].
- Do not register abilities only through adapter hooks; keep `wp_abilities_api_init` as now.

### Steps
1. Fix section 0 items 2-4 and the `composer.json` block (independent of the upgrade).
2. On staging, install adapter 0.7.3 alongside; confirm which copy loads.
3. Replace loader lines 33-56, add the dependency header and version notice, delete `mcp-adapter-lib/` and `vendor/`.
4. Smoke test: `initialize`, `tools/list`, one read, one write, one validation failure, one disabled ability; `wp mcp-adapter list`; test with `@automattic/mcp-wordpress-remote` (what `settings.php` configures). Multisite users reconnect once.
5. Keep the 3.7.0 zip for rollback.

## 4. Tool exposure design for 166 abilities

| Design | Errors | Cost |
|---|---|---|
| Meta-tools only (now) | Model must discover, fetch schema, then nest args in `parameters`; often skips the schema and guesses. `parameters` is required even when empty. All calls share one `destructive:true` annotation, so clients cannot auto-allow reads | Small context, 2-3 calls per task |
| All 166 direct | Schemas enforced by the model at call time; per-tool annotations. But many near-duplicates (`get-options`, two SEO meta families, `update-post-meta` vs Woo meta) cause wrong selection, and some clients cap tool counts [S] | Rough estimate 15-30k tokens per `tools/list` [S]; less in clients with deferred tool search |
| **Hybrid (recommended)** | Direct schemas for the common path, discovery for the long tail | Moderate |

### Recommendation
1. **Default server:** the 3 meta-tools plus about 30-40 curated direct tools (site overview, posts, pages, media, terms, core Woo product/order, SEO detect/get/set). Do it in the existing filter:
   ```php
   $config['tools'] = array_merge( $config['tools'], wmc_core_tool_names() ); // only registered and enabled ones
   ```
2. **Domain servers** via `mcp_adapter_init` + `create_server()` for full direct coverage, opt-in per connection: `wmc-content`, `wmc-store` (only if Woo is active), `wmc-seo`, `wmc-admin`. All under 60 tools.
3. **Dangerous abilities** (`execute-php`, `write-file`, `run-wp-cli`, `search-replace-db`, htaccess, plugin delete): default off. Note that `execute-ability` reaches *every* MCP-public ability, not just the server's tool list [V], so separate servers do not isolate anything unless these set `meta.mcp.public=false` and are listed only on `wmc-admin` (direct listing does not require public [V for the converter]; confirm on staging). The wrappers currently force `public=true` (`advanced-abilities.php:17`, also `woocommerce-extended.php:32`, `seo-abilities.php:17`, `import-abilities.php:17`).
4. **One shared registration wrapper** (replace the five) that adds: annotations (`readonly`/`destructive`/`idempotent`), `additionalProperties:false`, `WP_Error` for failures (with what to do next), skip registration when disabled or Woo is absent, duplicate-name assertion.
5. **Drop generic `output_schema`** on direct tools: it adds tokens and no information, and empty PHP arrays or list results can fail client-side output checks [S].
6. **Merge near-duplicates** before exposing them directly (post/page SEO meta vs `set-post-seo`).
7. **Rewrite instructions:** short, using real tool names, rules first. 6.5 KB now; some clients truncate around 2 KB [S]. Do not list every ability; `tools/list` and discovery do that.
8. Later: a prompt or two (`meta.mcp.type=prompt`) for multi-step jobs; resources for site profile. Client support for these varies, so never make them required [S].

### Coverage ("manage as much of WordPress as possible")
Upstream `meta.public` support exposes abilities from core and other plugins through discovery. For gaps (revisions, block templates, navigation blocks, custom post types/taxonomies, scheduled events), consider one well-scoped generic "REST request" ability that runs `rest_do_request` with WordPress's own permission checks, instead of relying on `execute-php` [S: design suggestion].
