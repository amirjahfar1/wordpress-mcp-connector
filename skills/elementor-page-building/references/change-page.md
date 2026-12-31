# Change an Elementor page

1. `wmc/elementor-inspect` for the IDs. Use `search` on long pages.
2. `wmc/elementor-get-widget-schema` when you are not sure of a setting name; `search: "color"` or a `section` keeps the answer short.
3. `wmc/elementor-update-elements` with every change in one call. Only what you send changes. `null` resets a setting.
4. For wording across many pages: `wmc/elementor-find-text`, show the matches, then `wmc/elementor-replace-text`.

| To | Use |
|---|---|
| Add a section or widget | `wmc/elementor-add-elements` with `parent_id` and `position`, `before_id` or `after_id` |
| Add, change, move and copy in one save | `wmc/elementor-edit-page` with a list of `operations` |
| Find what is wrong with a design | `wmc/elementor-check-page` |
| Move, copy, remove | `wmc/elementor-move-element`, `wmc/elementor-duplicate-element`, `wmc/elementor-remove-element` |
| Page title, status, layout, background | `wmc/elementor-update-page-settings` |
| Button, heading and link style of the whole site | `wmc/elementor-update-site-settings` |
| Reuse a section or page | `wmc/elementor-save-template`, `wmc/elementor-list-templates`, `wmc/elementor-apply-template` |
| Copy a whole page | `wmc/elementor-duplicate-page` on this site; `wmc/elementor-export-page` and `wmc/elementor-import-page` between sites |
| An old design is still showing | `wmc/elementor-regenerate-css`, then `wmc/clear-cache` |

Lists (icon lists, tabs, slides) are sent complete. Read them first with `wmc/elementor-get-element` and keep each `_id`.
