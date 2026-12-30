# Duplicate Content & Canonical Check

Different pages need their own title and description. Copies of the same content need a canonical URL instead.

## Steps

1. `wmc/seo-overview-report` per `post_type`, with `limit` above the number of posts. It flags `duplicate_title` on the second and later copies only, for exact matches.
2. It does not check descriptions: compare the `seo_description` values in the same report yourself.
3. Read each flagged pair, and categories or tags with the same name as a post.
4. Decide per group:
   - Different content: write a unique title and description for one side.
   - Same content (print version, filtered or copied page): set the canonical to the main page. Never on pages that should rank themselves.
5. Show the full list, get a yes, then write. Check `verified` in the reply on Rank Math and Yoast.

## Output format

Duplicate group | URLs | Decision (rewrite or canonical) | Fix applied.
