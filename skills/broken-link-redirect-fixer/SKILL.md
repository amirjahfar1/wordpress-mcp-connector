---
name: broken-link-redirect-fixer
description: Find broken internal links and real 404 hits, then set up 301 redirects
  to fix them. Use when asked to fix broken links, clean up 404s, or set up redirects.
---

# Broken Link & Redirect Fixer

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

404s from real visitors matter more than broken links nobody clicks. Never guess a redirect target.

## Pick the tools

| | Rank Math active | Yoast or no SEO plugin |
|---|---|---|
| 404 hits | `rank-math/get-404-logs` (empty while its 404 Monitor module is off; then use `wmc/get-404-logs`) | `wmc/get-404-logs` |
| List redirects | `rank-math/get-redirections` | `wmc/manage-redirects` with `action=list` |
| Add a redirect | `wmc/rankmath-set-redirect` | `wmc/manage-redirects` with `action=add` |

`wmc/detect-seo-setup` tells you which plugin is active. If Rank Math says Redirections is not available, or its list fails, ask the owner to enable the Redirections module.

## Steps

1. Read the 404 hits. `wmc/get-404-logs` has one row per address with `hits`, `ref` (the page that links there) and `time`; start with the most hits. If it warns that the module is off, ask the owner to switch on **MCP Connector > Modules > Redirects and missing pages**.
2. `wmc/get-broken-links`: internal links in posts, Elementor pages and menus that lead nowhere, with the reason. It checks `limit` posts per call; continue with `offset`. `redirects: true` also lists links that work only through a redirect. Links to other sites are not checked.
3. List existing redirects, to avoid duplicates and chains.
4. Choose a destination for each broken URL:
   - The page moved: its current address.
   - Deleted, but another live page covers the topic: that page.
   - No clear target: leave it out. Do not send it to the home page. On Rank Math, `type` 410 says "gone for good".
5. Show the full old to new list and get a yes. Then add them. `from` is a path such as `/old-page`, not a full URL.
6. Where one of our own pages has the bad link, fix the link too: `wmc/patch-post-content` for normal posts, `wmc/elementor-replace-text` for Elementor, `wmc/save-menu-item` for a menu.

## Output format

Table: Broken URL | Hits | Found in | Destination | Type, plus a "no clear destination" list.
