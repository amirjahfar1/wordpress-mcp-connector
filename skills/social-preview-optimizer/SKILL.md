---
name: social-preview-optimizer
description: Ensure Open Graph and Twitter Card data is complete on key pages so links look
  right and get more clicks when shared on Facebook, WhatsApp, LinkedIn, and X. Use when asked
  to fix social sharing previews, OG tags, or Twitter cards.
---

# Social Preview Optimizer

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

## Pick the tools

| | Rank Math | Yoast | All in One SEO, or none |
|---|---|---|---|
| Read | `wmc/get-post-seo` (`rank-math/get-post-seo-meta` leaves out the images) | `wmc/yoast-get-post-seo` | `wmc/get-post-seo` |
| Write | `wmc/rankmath-set-seo` | `wmc/yoast-set-post-seo` | `wmc/set-open-graph`, `wmc/set-twitter-card` |

All write tools use `og_title`, `og_description`, `og_image`, `twitter_title`, `twitter_description`, `twitter_image`. Images are full URLs, not IDs.

`wmc/detect-seo-setup` shows the active plugin. With `seo_plugin` = `none` use the last column: this plugin prints the tags itself. If it names a plugin that is not in the table, no tool here can write: tell the user to edit SEO there.

All in One SEO is not tested and keeps its data in a table of its own: change one post, open the page source, and go on only if the new value is there.

## Steps

1. `wmc/inspect-post` with `post_id` or `url`, then read the social fields.
2. An empty field is not a fault by itself: Rank Math and Yoast fall back to the SEO title, the description and the featured image. Without an SEO plugin there is no fallback: only what you save is printed, so fill in title, description and image. Report "no image" only when `og_image` is empty and `_thumbnail_id` is not in `meta_keys` of `wmc/inspect-post`.
3. Find an image of at least 1200 x 630: `wmc/search-media`, check `width` and `height` with `wmc/get-media-details`.
4. A picture for every page without one: `default_social_image` in `wmc/seo-update-settings`.
5. Show the list and get a yes. Write only the fields that change.
6. Networks keep old previews. Tell the user to refresh the link in the Facebook Sharing Debugger or LinkedIn Post Inspector.

## Output format

Page | Image now | New title | New description | New image.
