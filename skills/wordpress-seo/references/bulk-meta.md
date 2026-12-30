# Meta Bulk Optimizer

Write every draft from the item's real content. Nothing is saved before the user has seen the list.

On Rank Math and Yoast sites the bulk tools are off until the owner enables "Bulk SEO" in the plugin settings. Ask for that; do not loop over the single tool to get around it. A handful of posts with the single tool is fine.

## Steps

1. `wmc/detect-seo-setup`.
2. `wmc/posts-missing-seo` per `post_type`, with `limit` above the number of posts. To check one field only, send `missing`, for example `["description"]`. "Missing" means no own value; Rank Math and Yoast still show a title from their template, so descriptions come first.
3. Read the content: `wmc/inspect-post` per item, `wmc/get-woo-product-detail` for products. `wmc/get-posts` returns blog posts only, `wmc/get-pages` pages.
4. Draft:
   - Title: up to 60 characters, keyword near the front, brand only if the site already does that.
   - Description: 120–158 characters, a concrete reason to click, unique in the batch.
   - Keyword: the topic of the page. One phrase on Yoast; on Rank Math the first of a comma separated list counts.
5. Show the complete list and get a yes.
6. Apply in batches of up to 100:
   - Rank Math: `items` with `post_id`, `title`, `description`, `focus_keyword`. The first call is a dry run; send `dry_run: false` to save.
   - `wmc/bulk-update-seo`: `items` with `post_id`, `seo_title`, `seo_description`. Keywords go separately through `wmc/bulk-set-focus-keywords` with `post_id` and `keyword`. Both save at once, there is no dry run.
7. Read a few back. Give the user the `call_id` so the batch can be undone.

## Output format

Post | Old title | New title | Old description | New description | Lengths. End with the question whether to save.
