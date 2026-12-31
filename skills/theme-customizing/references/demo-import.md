# Demo import

A demo fills a site with sample pages, posts, menus and many pictures, and usually replaces theme options, menus and the front page. Right for an empty site. On a site with content it mixes with it and **cannot be undone as a whole**. For one good-looking page use the theme's blocks instead (`wmc/elementor-list-blocks`).

1. `wmc/theme-inspect` with part `demo` (and `query`). Show the user names and preview links.
2. `missing_plugins`: install those first, after a yes. Widgets of a missing plugin do not show and are lost when somebody saves the page.
3. Tell the user what the demo adds and replaces, and ask. If the site has content, ask for a backup they can restore, or a staging site. `wmc/create-backup` has no restore.
4. `wmc/theme-demo` with action `start`, `demo`, `confirm: true`, and `has_backup: true` if they confirmed one. `settings` names what must stay as it is: `front_page`, `theme_options`, `menus`, `site_title`, `site_design`, `widgets`, `svg_setting`.
5. While status is `running`: action `continue`. Large demos need several calls. Never start a second one.
6. At `done`: report `added` and `settings_replaced`. Action `put_back` with `settings` restores any of them.
7. `wmc/theme-inspect` with part `problems`, then look at the front page.
8. Samples are not facts: replace texts, people, prices and logos, and delete demo pages the user does not need (`wmc/trash-post`).

## When it goes wrong

| Message | What to do |
|---|---|
| refused its own request, could not call itself | The host blocks the site from calling itself, or a password protects it. The user runs it under Appearance > Import Demo Data |
| A file of this demo could not be downloaded | The theme maker's server failed. Pages are there, menus and options probably not. Ask before trying again: a second run can double content |
| The importer lost its place | Too much time or a cleared cache. Same as above |
| The import emptied the theme options | They were put back. The demo's colors are missing: set them with `wmc/theme-set-options` |
| Old colors, broken layout, 404 on new pages | action `repair` |
| pictures on a foreign server | They vanish when the theme maker removes them. Replace them from the media library |

If nothing starts at all, the theme may use another importer; `other_importers` names it and the user starts that one in wp-admin.
