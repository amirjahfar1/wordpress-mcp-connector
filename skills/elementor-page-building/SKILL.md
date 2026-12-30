---
name: elementor-page-building
description: Build new pages and edit existing ones in Elementor through the WordPress MCP Connector. Use when the user asks to create a landing page or homepage, change a section, heading, button, image, color or font on an Elementor site, fix the mobile layout, or copy a design to another page.
---

# Elementor page building

All tools are run with `mcp-adapter-execute-ability`; `mcp-adapter-get-ability-info` shows their parameters. Start every session with `wmc/elementor-status`. For an existing page `wmc/inspect-post` must say `editor` is `elementor`; otherwise this skill does not apply.

## New page

1. Ask only for what you cannot decide: what the page is for, the text facts (prices, address, names) and any images. Never invent facts, reviews or numbers.
2. `wmc/elementor-get-kit`. If the site design is still the Elementor default, agree on colors and fonts with the user, then `wmc/elementor-update-colors` and `wmc/elementor-update-fonts`. These change every page: say so first on a site that already has pages.
3. `wmc/elementor-build-page` with the whole page in one call. Keep it a draft unless the user asked to publish. Above about 100 elements send `dry_run: true` first.
4. Read `warnings`. Each one is a setting that will not show; fix it.
5. Give the user the preview link. If you can open pages, look at it on desktop and phone width.

### Structure that works

```json
{ "type": "container", "label": "Hero",
  "settings": { "background_color": "global:primary", "min_height": "75vh", "justify_content": "center", "padding": "60px 40px", "padding_mobile": "40px 20px", "gap": "20px" },
  "children": [
    { "type": "heading", "settings": { "title": "...", "header_size": "h1", "title_color": "#FFFFFF", "typography_font_size": "56px", "typography_font_size_mobile": "36px" } },
    { "type": "button", "settings": { "text": "...", "link": "https://..." } }
  ] }
```

- One container per section, each with a `label`. The user sees these names in the editor.
- Columns: a container with `"flex_direction": "row"` holding one container per column. Widths are shared automatically and stack on phones. For other splits set `width` ("60%") on the columns, plus `width_mobile: "100%"` when you want to be sure.
- Tabs and accordions: `nested-tabs` / `nested-accordion` with the items in settings and one child container per item, in the same order.
- One `h1` per page. Section titles are `h2`, card titles `h3`.
- Colors and fonts: `"global:primary"`, not repeated hex values, so the user can restyle the site in one place.
- Always give phone values for large type (over 40px) and large padding (over 50px).
- Images: put them in the media library first (`wmc/create-media`), then use the attachment ID. Set `alt_text` there.

## Changing a page

1. `wmc/elementor-inspect` for the IDs. Use `search` on long pages.
2. `wmc/elementor-get-widget-schema` when you are not sure of a setting name; `search: "color"` or a `section` keeps the answer short.
3. `wmc/elementor-update-elements` with every change in one call. Only what you send changes. `null` resets a setting.
4. For wording across many pages: `wmc/elementor-find-text`, show the matches, then `wmc/elementor-replace-text`.

| To | Use |
|---|---|
| Add a section or widget | `wmc/elementor-add-elements` with `parent_id` and `position`, `before_id` or `after_id` |
| Move, copy, remove | `wmc/elementor-move-element`, `wmc/elementor-duplicate-element`, `wmc/elementor-remove-element` |
| Page title, status, layout, background | `wmc/elementor-update-page-settings` |
| Button, heading and link style of the whole site | `wmc/elementor-update-site-settings` |
| Reuse a section or page | `wmc/elementor-save-template`, `wmc/elementor-list-templates`, `wmc/elementor-apply-template` |
| Copy a whole page | `wmc/elementor-duplicate-page` on this site; `wmc/elementor-export-page` and `wmc/elementor-import-page` between sites |
| An old design is still showing | `wmc/elementor-regenerate-css`, then `wmc/clear-cache` |

`wmc/elementor-replace-text` only previews until you send `dry_run: false`; the other tools save at once. Building, adding and updating accept `dry_run: true`. Never use `wmc/update-page` with `content`, `wmc/update-post-meta` or `wmc/search-replace-db` on Elementor pages.

Lists (icon lists, tabs, slides) are sent complete. Read them first with `wmc/elementor-get-element` and keep each `_id`.

## When a tool refuses

| Message | What to do |
|---|---|
| uses elements that nothing on this site provides | A plugin is off. Tell the user which one. Never remove the elements to get past it |
| open in the editor | Ask the user to save or close that tab |
| atomic | Use the `elementor/*` tools. If they are missing, the owner can switch on "Atomic Editor" under MCP Connector > Elementor |
| was put back to how it was before | Nothing is broken. Send fewer changes to find the one that fails |

If the user does not like a result: `wmc/undo-change` with the `call_id` from the answer.
