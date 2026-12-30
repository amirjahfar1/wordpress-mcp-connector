---
name: wpbakery-page-editing
description: Safely edit text, links, images and layout on pages built with WPBakery Page Builder, one element at a time. Use when asked to change a WPBakery page (content containing vc_row or vc_column shortcodes), or before editing any page on a site where WPBakery is active.
---

# WPBakery Page Editing

Names like `wmc/save-post` are abilities: run them with `mcp-adapter-execute-ability`. Parameters: `wmc-find-tools` or `mcp-adapter-get-ability-info`. A disabled ability was turned off by the site owner: ask, do not take another route.

Start with `wmc/inspect-post`; continue here when `editor` is `wpbakery`.

Never send the page's `content` with `wmc/update-page` or `wmc/update-post` — one lost bracket breaks the whole layout, and the plugin refuses it. Use the `wmc/wpbakery-*` tools, which change one element and leave every other byte alone. If they are unavailable or disabled, stop and tell the user.

## Steps

1. `wmc/wpbakery-inspect` — get the element tree, path ids and `content_hash`. Report any `warnings`.
2. `wmc/wpbakery-get-element` — read the exact element before changing it.
3. For new elements or unfamiliar attributes: `wmc/wpbakery-list-elements`, then `wmc/wpbakery-get-element-schema`. Do not invent attribute names.
4. Run the change with `dry_run=true` and show the user the before/after.
5. Apply: `wmc/wpbakery-update-element`, `wmc/wpbakery-add-element`, `wmc/wpbakery-move-element` or `wmc/wpbakery-remove-element` with the current `content_hash`. Removing is off until the owner enables it. Send plain values; the tool does the encoding.
6. Every save returns a new `content_hash` and may shift path ids. Inspect again before the next change.

## Rules

- `confirm_front_page=true` only after the user has explicitly agreed to change the front page.
- A refused value (grouped or encoded parameter) is edited by the user in the WPBakery editor — do not work around it.
- If `css_regenerated` is false, tell the user to open the page in WPBakery and click Update, then check the design.
- To undo: `wmc/undo-change` with the `call_id` from the answer. The page's revision history (`revision_id`) works too.

## Output format

What changed (element, before, after), the `call_id`, whether CSS was regenerated, and the page URL for a visual check.
