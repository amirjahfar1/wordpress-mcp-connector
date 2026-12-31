# WordPress MCP Connector — Project Instructions

## Plugin Location
Repository root. Main file: `wordpress-mcp-connector.php`

## Key Files
| File | Purpose |
|---|---|
| `includes/abilities.php` | Core WordPress abilities (posts, pages, media, users, etc.) |
| `includes/advanced-abilities.php` | Advanced abilities (Tier 1-5) + Permalink abilities |
| `includes/woocommerce-extended.php` | WooCommerce abilities |
| `includes/import-abilities.php` | Product import abilities |
| `includes/seo-abilities.php` | SEO abilities (meta, OG, schema, sitemap, robots, reports) |
| `includes/settings.php` | The enable/disable switches and their defaults |
| `includes/admin/` | The page in wp-admin (tabs, CSS, JS). New sections of switches get a place in `WMC_Admin::PLACES`, or `'group'` in `WMC_Tool::module()`. A tool that checks its switch by hand goes into `WMC_Tool::OLD_SWITCHES`, or it is missing from the counts |
| `includes/class-wmc-connections.php`, `includes/class-wmc-oauth.php` | Connections of AI apps: application passwords and OAuth sign-in |
| `includes/class-wmc-modules.php`, `includes/modules/` | Site features with their own switch; how to write one is explained at the top of the class |
| `includes/class-wmc-guard.php` | `WMC_Tool`: guard around every ability, `register()` and `module()` for new ones |
| `includes/class-wmc-history.php` | Records what abilities change, and undoes it |
| `includes/class-wmc-log.php` | Call log and its database tables |
| `includes/activity-abilities.php` | Activity and undo abilities; the shortest example of a module |
| `includes/theme-abilities.php`, `includes/theme/` | The active theme: option frameworks (`-options`), what a page is made of (`-trace`), demo import (`-demo`). No code per theme, only per framework. The guide `active-theme` is written by `WMC_Theme::guide()` when it is read. Read `docs/upgrade/THEME_REFERENCE.md` before changing them |
| `includes/elementor-abilities.php`, `includes/elementor/` | Elementor tools, the settings checker (`-schema`), the safe save (`-doc`), the design check (`-check`) and the block libraries of themes and addons (`-library`). Read `docs/upgrade/ELEMENTOR_REFERENCE.md` before changing them |
| `mcp-adapter-lib/` | Unmodified MCP Adapter and schema library, see its README |

---

## New groups of abilities: use a module

Put a new group in its own file and declare it once with `WMC_Tool::module()` (see `includes/activity-abilities.php`), then register each ability with `WMC_Tool::register()` and `'toggle' => array( module_id, operation )`. The settings cards, defaults, enabled check, counts and the advice `wmc/find-tools` gives (`prompt`) come from that. The rules for the older files are then already met.

Always set `readonly` or `destructive`. A toggle with the badge `read` may only hold read-only abilities, because the choice "Only read" switches exactly those on. Changes made through WordPress functions are recorded for undo without extra code. If an ability changes something undo cannot restore (own tables, raw SQL, external services), add its name to `WMC_History::NO_UNDO`.

---

## Abilities in the older files

Before you add or change an ability in `abilities.php`, `advanced-abilities.php`, `seo-abilities.php`, `woocommerce-extended.php` or `import-abilities.php`, read `docs/dev/older-ability-files.md`. MANDATORY there: the settings page gets an entry for it, and every callback checks `is_enabled()`.

---

## Adding a New Ability — Full Checklist

- [ ] Write the ability registration (`self::register(...)`) in the correct file
- [ ] Write the callback function
- [ ] Add `is_enabled()` check at the TOP of the callback
- [ ] Add the ability to `get_sections()` in `settings.php`
- [ ] Add the key to `get_default_config()` in `settings.php`
- [ ] Give a new section its place in `WMC_Admin::PLACES`
- [ ] Check that `wmc/find-tools` finds it with the words a user would use; if not, improve the description or add a hint
- [ ] Update the plugin version (patch bump: 3.5.0 → 3.5.1, or minor: 3.5.0 → 3.6.0)
- [ ] Update the `Description:` in the plugin header with new count
- [ ] Commit and push to GitHub
- [ ] Release it (see "Releasing")

## Releasing

Sites update themselves from the latest GitHub release, so a release reaches live sites.

1. Bump `Version:` and `WMC_VERSION` in `wordpress-mcp-connector.php` and add a `## [x.y.z]` section to `CHANGELOG.md`.
2. Commit and merge to `main`.
3. Tag `vx.y.z` and push `main` and the tag.
4. Build the zip and publish the release. The zip must be attached and named exactly `wordpress-mcp-connector.zip`, or sites will not see the update.

```bash
git archive --format=zip --prefix=wordpress-mcp-connector/ -o wordpress-mcp-connector.zip vx.y.z wordpress-mcp-connector.php uninstall.php includes mcp-adapter-lib plugin-update-checker skills composer.json LICENSE README.md CHANGELOG.md SETUP.md INSTALL.md wmc_connect.py wmc_callback_server.py
gh release create vx.y.z wordpress-mcp-connector.zip --title vx.y.z --notes "..." --latest
```

A new top-level folder the plugin loads must be added to the `git archive` list above, or updates will install without it.

---

## What the AI client loads

Context is expensive, so nothing is sent before it is needed (`includes/class-wmc-guide.php`):

- **On connect:** `WMC_Guide::instructions()`. Below 2,000 characters, because some clients cut the rest. Only rules for every task; no tool lists.
- **Per task:** `wmc/find-tools` returns fitting abilities, their parameters, and the advice of their group. It searches names, labels, parameters and descriptions, so write descriptions in the words users use. For a tool people ask for in other words add a line to `WMC_Guide::HINTS`.
- **Per guide:** `wmc/get-guide` serves `skills/<name>/SKILL.md` and `skills/<name>/references/*.md`.

Rules for skills: SKILL.md below 4,500 characters, with what every task needs and a table that says which reference to read for what. One reference file per task, below 4,000 characters. Say each thing once. No new skill where a reference file of an existing one fits: every skill's description is always loaded.

---

## Version Convention
- **Patch** (3.x.0 → 3.x.1): Bug fix or minor tweak to existing ability
- **Minor** (3.x.0 → 3.(x+1).0): New abilities added
- **Major** (3.x.0 → 4.0.0): Breaking change or major restructure

## GitHub Repo
https://github.com/amirjahfar1/wordpress-mcp-connector
