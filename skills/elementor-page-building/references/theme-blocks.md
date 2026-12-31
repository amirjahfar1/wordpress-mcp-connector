# Ready-made blocks of the theme

Many themes and addons bring a library of finished sections (hero, pricing, FAQ ...) that the user knows from the "library" button in the editor. The same library can be used from here; the editor is not needed.

1. `wmc/elementor-list-blocks` without parameters: which libraries there are, with their categories.
2. The same with `source` and `search` or `category`. When looks matter, give the user two or three titles with their `preview` links and let them choose.
3. `wmc/elementor-import-blocks` with all `blocks` in page order, in one call: into a page (`post_id`, plus `after_id`, `before_id` or `position`), or as a new draft (`title`, and `template: "elementor_header_footer"` for full width). Pictures are copied to the media library, so ten blocks can take a minute or two.
4. Read `warnings`: they name pictures that did not come and colors that only the demo site has.
5. **Everything in a block is a sample.** `wmc/elementor-inspect`, then one `wmc/elementor-edit-page` with the real texts, links and pictures. Never leave the sample prices, reviews, client logos or numbers, and never invent others: ask the user.
6. `wmc/elementor-check-page`.

| Case | What to do |
|---|---|
| uses elements this site does not have | The core plugin of the theme, an addon or Elementor Pro is off. Tell the user which one. Do not rebuild the block by hand unless they want that |
| did not give out the block | Usually the theme's licence is not active, or the block is a paid one |
| The library is empty | `refresh: true` once. Then the licence, under the theme's own menu |
| No library is found | Some addons keep theirs closed. The user can insert the block once in the editor and save it as a template; then `wmc/elementor-apply-template`. A JSON file from the theme maker: `wmc/elementor-import-page` |
| A section of an existing page, such as an imported demo | `wmc/elementor-apply-template` with that page as `template_id` and the section as `element_id` |

A theme block keeps the theme's own widgets. To change one, look up its settings with `wmc/elementor-get-widget-schema`, like any other widget.
