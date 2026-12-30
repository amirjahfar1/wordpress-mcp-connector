---
name: site-wide-seo-health-check
description: Scan the entire site for SEO problems — pages missing meta, duplicate titles,
  broken links, 404s, robots.txt/.htaccess issues, sitemap gaps, and server basics. Use
  when asked for a "site-wide SEO check", "SEO health check", or to find all SEO issues on the
  site.
---

# Site-Wide SEO Health Check

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

This skill only reads. List fixes and get a yes before changing anything.

## Steps

1. `wmc/detect-seo-setup`. With `seo_plugin` = `none` this plugin prints titles, descriptions and robots itself; recommend Rank Math or Yoast SEO only for breadcrumbs, verification codes or automatic social previews.
2. `wmc/seo-overview-report` per `post_type` (`post`, `page`, `product`), with `limit` above the number of items (default 100, newest first). It shows missing title, description and keyword, lengths, and exact duplicate titles. "Missing title" only means no own title; Rank Math and Yoast then use a template. No need for `wmc/posts-missing-seo` as well: it gives the same facts.
3. On Rank Math also `rank-math/audit-site-seo` and `rank-math/get-link-report`.
4. 404 hits: `rank-math/get-404-logs` on Rank Math (empty while its 404 Monitor module is off), else `wmc/get-404-logs`, which has one row per address with its number of `hits`. These are real visitors, so weigh them highest.
5. `wmc/get-broken-links`: internal links that lead nowhere. It checks `limit` posts per call; continue with `offset`.
6. `wmc/get-sitemap-urls` per `post_type`: what the real sitemap contains. Compare it with the number of published items from step 2 to find gaps.
7. `wmc/manage-robots-txt` with `action=read`. With `exists` false there is no real file: use `rank-math/get-robots-txt` or open `/robots.txt`. `Disallow: /` or a blocked content section is critical.
8. `wmc/manage-htaccess` with `action=read`: conflicting redirects. "Not found" is normal on Nginx.
9. `wmc/get-site-health`: versions, HTTPS, memory limit. For errors use the `error-log-diagnostics` skill.

## Output format

1. **Critical**: indexing blocks for the whole site or a section, 404s with many hits
2. **High**: missing descriptions on important pages, confirmed broken links
3. **Medium**: duplicate titles, sitemap gaps
4. **Low**: lengths, minor warnings

End with "Top 5 actions" and a list of what could not be checked.
