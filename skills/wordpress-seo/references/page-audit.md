# On-Page SEO Audit

## Steps

1. `wmc/inspect-post` with `post_id` or `url`. It gives the ID, the content, the `editor`, the SEO plugin and the tool to edit with.
2. Read SEO and schema with the tools in the table of SKILL.md.
3. `wmc/get-seo-audit`: lengths, keyword density, headings, alt text, internal links. It reads the stored content only, so on Elementor, WPBakery, Divi and Bricks pages headings, images and links can be wrong. There use `wmc/elementor-inspect` or `wmc/wpbakery-inspect`, or open the page. Its score is a rough guide; ignore the keyword density check.
4. Judge the slug from the `slug` of step 1.
5. Rate:
   - noindex on a page that should rank → **Critical**
   - Canonical pointing to another page → **Critical**, unless intended
   - No own title, or over 60 characters → **High** (Rank Math and Yoast show a template title when it is empty)
   - Description missing or outside 120–158 characters → **High**
   - Keyword not in title, first paragraph or URL → **Medium**
   - Images without alt text → **Medium** (references/image-alt.md)
   - No fitting schema → **Low** (references/schema.md)

## Output format

A one-line verdict, findings from Critical to Low with the exact field and fix, then the exact write calls you propose. Ask for a yes before making any of them.
