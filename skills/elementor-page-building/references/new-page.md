# New Elementor page

1. Ask only for what you cannot decide: what the page is for, the text facts (prices, address, names) and any images. Never invent facts, reviews or numbers.
2. `wmc/elementor-get-kit`. If the site design is still the Elementor default, agree on colors and fonts with the user, then `wmc/elementor-update-colors` and `wmc/elementor-update-fonts`. These change every page: say so first on a site that already has pages.
3. `wmc/elementor-build-page` with the whole page in one call. Keep it a draft unless the user asked to publish. Above about 100 elements send `dry_run: true` first.
4. Read `warnings`. Each one is a setting that will not show; fix it.
5. `wmc/elementor-check-page` and fix what it calls a problem.
6. Give the user the preview link. If you can open pages, look at it on desktop and phone width.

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
