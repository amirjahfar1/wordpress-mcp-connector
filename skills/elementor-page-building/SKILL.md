---
name: elementor-page-building
description: Build, change or restyle pages made with Elementor - new landing pages, editing texts, sections, columns, buttons, colors, fonts, templates, the theme's ready-made blocks, or replacing wording across pages. Not for WPBakery or block editor pages.
---

# Elementor pages

Names like `wmc/save-post` are abilities: run them with `mcp-adapter-execute-ability`. Parameters: `wmc-find-tools` or `mcp-adapter-get-ability-info`. A disabled ability was turned off by the site owner: ask, do not take another route.

Start with `wmc/elementor-status`. For an existing page `wmc/inspect-post` must say `editor` is `elementor`; otherwise this skill does not apply.

| Task | Read |
|---|---|
| A new page or section | references/new-page.md |
| Ready-made blocks from the theme or an addon | references/theme-blocks.md |
| Theme options, header, footer, or a change that does not show | guide theme-customizing |
| Grids, overlaps, gradients, hover effects, anything beyond plain sections | references/complex-design.md, after new-page.md |
| Change an existing page, templates, wording across pages | references/change-page.md |

## Always

- Never use `wmc/update-page` with `content`, `wmc/update-post-meta` or `wmc/search-replace-db` on Elementor pages.
- Everything of one task in one call: `wmc/elementor-build-page` for a page, `wmc/elementor-edit-page` or `wmc/elementor-update-elements` for changes. Every separate call saves the whole page again.
- Colors and fonts as `"global:primary"`, so the user can restyle the site in one place.
- Read `warnings` in the answer. Each one is a setting that will not show; fix it or tell the user.
- Building, adding and updating accept `dry_run: true`. `wmc/elementor-replace-text` only previews until `dry_run: false`; the other tools save at once.

## When a tool refuses

| Message | What to do |
|---|---|
| uses elements that nothing on this site provides | A plugin is off. Tell the user which one. Never remove the elements to get past it |
| open in the editor | Ask the user to save or close that tab |
| atomic | Use the `elementor/*` tools. If they are missing, the owner can switch on "Atomic Editor" under MCP Connector > Elementor |
| Another change to this page is still being saved | Send it again after the first call answered |
| was put back to how it was before | Nothing is broken. Send fewer changes to find the one that fails |

If the user does not like a result: `wmc/undo-change` with the `call_id` from the answer.
