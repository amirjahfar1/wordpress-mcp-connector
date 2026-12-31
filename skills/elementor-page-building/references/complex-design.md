# Demanding layouts in Elementor

Plain CSS names and values work in `settings`; they are turned into Elementor's own. A wrong name is refused with the right one.

| Look | Settings |
|---|---|
| Gradient | `"background": "linear-gradient(135deg, #1B1340 0%, #5B4B8A 100%)"`, two colors at most |
| Photo with dark layer | container: `background_image` (media ID), `"background_size": "cover"`, `background_overlay_color`, `background_overlay_opacity: 0.5` |
| Fluid sizes | `"font_size": "clamp(36px, 5.5vw, 72px)"`, `"padding": "10vh 24px"` |
| Content width | `"max_width": "820px"` on the section |
| Wave at the edge | `"shape_divider_bottom": "waves"`, `shape_divider_bottom_color` (color of the next section), `"shape_divider_bottom_height": "110px"` |
| Card | `"border": "1px solid #E6E2F0"`, `"border_radius": "24px"`, `"box_shadow": "0 24px 48px rgba(0,0,0,.18)"` |
| Hover | `box_shadow_hover`, `background_hover`, `"_transform_translateY_effect_hover": "-6px"` |
| Appear on scroll | container: `"animation": "fadeInUp"`, `"animation_delay": 200`. Only for a few elements |
| Hide on a device | `"hide_mobile": true` |

Names of icons, fonts and animations: `wmc/elementor-list-choices`.

## Uneven grid (bento)

```json
{ "type": "container",
  "settings": { "display": "grid", "grid_template_columns": "repeat(4, 1fr)", "grid_template_columns_tablet": 2, "grid_template_columns_mobile": 1, "gap": "20px" },
  "children": [
    { "type": "container", "settings": { "grid_column": "span 2", "grid_column_mobile": "1", "padding": "28px", "background": "#FFFFFF" }, "children": [] },
    { "type": "container", "settings": { "padding": "28px", "background": "#FFFFFF" }, "children": [] }
  ] }
```

Uneven columns: `"grid_template_columns": "2fr 1fr 1fr"`. Without fixed counts: `"repeat(auto-fit, minmax(240px, 1fr))"`. Every wide cell needs its `_mobile` value of 1.

## Overlap

A badge on a picture: put both in one container and give the badge its place.

```json
{ "type": "container", "label": "Badge",
  "settings": { "position": "absolute", "bottom": "-28px", "left": "-28px", "left_mobile": "12px", "width": "220px", "width_mobile": "220px", "z_index": 3, "background": "#FFFFFF", "padding": "16px 20px" },
  "children": [ { "type": "heading", "settings": { "title": "...", "header_size": "span" } } ] }
```

- Containers are full width on phones unless `width_mobile` is set.
- To pull a section or card up use `"margin": "-80px 0 0 0"` with `"margin_mobile": "0"`.

## What has no setting

Glass blur, `aspect-ratio`, opacity, sticky and own CSS are not in the free Elementor. Give the element `"css_classes": "glass"` and put one `html` widget on the page: `<style>.glass { backdrop-filter: blur(12px); }</style>`. Keep all such CSS of a page in that one widget and tell the user it is there. Forms: a form plugin and the `shortcode` widget.

## Finish

1. `wmc/elementor-check-page`; fix every problem in one `wmc/elementor-edit-page` call.
2. If you can open pages, look at desktop and at 375px width. Text on photos and overlaps can only be judged there.
