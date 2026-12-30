# Social Preview Optimizer

All write tools use `og_title`, `og_description`, `og_image`, `twitter_title`, `twitter_description`, `twitter_image`. Images are full URLs, not IDs. On Rank Math read them with `wmc/get-post-seo`: `rank-math/get-post-seo-meta` leaves out the images.

## Steps

1. `wmc/inspect-post` with `post_id` or `url`, then read the social fields.
2. An empty field is not a fault by itself: Rank Math and Yoast fall back to the SEO title, the description and the featured image. Without an SEO plugin there is no fallback: only what you save is printed, so fill in title, description and image. Report "no image" only when `og_image` is empty and `_thumbnail_id` is not in `meta_keys` of `wmc/inspect-post`.
3. Find an image of at least 1200 x 630: `wmc/search-media`, check `width` and `height` with `wmc/get-media-details`.
4. A picture for every page without one: `default_social_image` in `wmc/seo-update-settings`.
5. Show the list and get a yes. Write only the fields that change.
6. Networks keep old previews. Tell the user to refresh the link in the Facebook Sharing Debugger or LinkedIn Post Inspector.

## Output format

Page | Image now | New title | New description | New image.
