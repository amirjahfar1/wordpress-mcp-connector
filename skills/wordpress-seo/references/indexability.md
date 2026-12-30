# Indexability Audit

A page can be hidden by its robots setting, by robots.txt, by a canonical to another page, or by a missing sitemap entry. Check all of them.

## Steps

1. `wmc/detect-seo-setup`.
2. `wmc/inspect-post` with `url` or `post_id` for a page the user names: is `status` `publish`? Drafts and private pages are never indexed.
3. Read robots and canonical of the important pages. An empty value means the plugin's default for that content type.
4. robots.txt: `wmc/manage-robots-txt` with `action=read` shows only a real file. With `exists` false, WordPress or the SEO plugin builds it: on Rank Math read it with `rank-math/get-robots-txt`, otherwise open `/robots.txt`. Blocking `/wp-admin/` is normal; `Disallow: /` or a whole content section is not.
5. `wmc/get-sitemap-urls` per `post_type`, with a high `limit` (up to 1000): look for the pages in the real sitemap. `more` means the list was cut. On Rank Math `rank-math/get-sitemap-status` shows its settings. If it fails, open `/sitemap_index.xml` (Yoast, Rank Math) or `/wp-sitemap.xml`; if that is not possible, say the sitemap was not checked.
6. Also ask the user to check Settings > Reading > "Discourage search engines".

## Fixing

- Show each block and get a yes: this changes what the public can find.
- Rank Math `robots` replaces the whole list. Read it first, send the full new list, for example `["index"]`. On Yoast send `noindex` `index` or `default`.
- A noindex page leaves the sitemap by itself. `wmc/exclude-from-sitemap` only takes a page out of the sitemap; Google can still index it. A page missing without noindex may be excluded this way: `exclude: false` puts it back. Yoast has no such setting.
- `wmc/manage-robots-txt` with `action=write` replaces the whole file and creates a real one, which switches off the version of the SEO plugin. Send the complete text.

## Output format

Page | Blocked by | Likely accidental? | Fix. Name every check you could not do.
