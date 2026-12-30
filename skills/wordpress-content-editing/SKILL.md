---
name: wordpress-content-editing
description: Find, create, edit, schedule, copy and delete WordPress posts, pages and custom post types, change a text everywhere on the site, upload files, set featured images, and manage categories, tags, custom taxonomies and comments. Use for any content change on a WordPress site, before choosing a tool.
---

# WordPress content editing

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

## Before any edit: `wmc/inspect-post`

Send `post_id` or `url`. Follow its `edit_with`:

| `editor` | What to do |
|---|---|
| `elementor` | `elementor-page-building` skill |
| `wpbakery` | `wpbakery-page-editing` skill |
| `divi`, `bricks` | no tool here. Tell the user to edit in the builder. Title, status and date still work |
| `blocks`, `classic` | `wmc/patch-post-content` for a change inside the text. `wmc/save-post` with `content` for a new text; on `blocks` keep all `<!-- wp:... -->` comments |

`wmc/patch-post-content` takes `edits`, each with `find` and `replace`. Copy `find` exactly from `wmc/inspect-post`; add `all: true` when it occurs more than once. `dry_run: true` shows the result first. `content` in other tools replaces everything.

## Finding things

`wmc/query-posts` finds posts of any type by `search`, `status`, `author`, `terms`, dates or a custom field. Custom types: `wmc/list-post-types`. With a URL, go straight to `wmc/inspect-post`.

## Change a text everywhere (phone number, name, address)

1. `wmc/search-content` with `query`. For each place it names the tool that edits it.
2. Try other spellings too, such as the number with and without spaces.
3. Show the list and get a yes.
4. Change each place with the named tool: `wmc/patch-post-content`, `wmc/elementor-replace-text`, `wmc/save-menu-item`, `wmc/save-term` or `wmc/patch-option`.
5. `wmc/get-page-html` with `find` shows whether visitors see the new text. Still old: `wmc/clear-cache`.

## Creating

- `wmc/save-post` without `post_id` creates a post of any `post_type`, also with `terms`, `meta` and `featured_image`. It is a draft unless you send `status`. Publish only when asked. `wmc/create-post` and `wmc/create-page` do the same for blog posts and pages and refuse an existing title.
- A copy: `wmc/duplicate-post`.
- Scheduling: `date` in site time with `status: "publish"` becomes scheduled.
- An Elementor page: `wmc/elementor-build-page` instead.

## Other changes

| To | Use |
|---|---|
| Change the URL | `wmc/set-post-slug`, plus a redirect (`slug-permalink-audit` skill) |
| Upload a file | `wmc/create-media` with `url`, or `data` (base64) and `filename`. Give images `alt_text` |
| Featured image, new upload | the same with `post_id` and `set_as_featured: true` |
| Featured image from the library | `wmc/set-featured-image`. Product gallery: `wmc/set-woo-product-image` |
| Smaller or cropped image | `wmc/resize-media` makes a copy; the original stays |
| Find or fix media | `wmc/search-media`, `wmc/get-media-details`, `wmc/update-media`, `wmc/bulk-update-media` |
| Custom and ACF fields | `wmc/get-post-meta`, then `wmc/update-post-meta`. Never for SEO or builder fields. `(hidden)` stands for a key or password: never write it back |
| Categories, tags, custom taxonomies | `wmc/get-terms`, `wmc/save-term`, `wmc/delete-term`. For a post: `wmc/set-post-terms`; its `mode` `add` keeps the existing ones |
| Comments | `wmc/get-comments` (`status` `hold`, `approve`, `spam`), `wmc/moderate-comment` with `status` `approve`, `unapprove`, `spam` or `trash` |
| SEO title and description | `rankmath-seo` or `yoast-seo` skill |

## Deleting

Use `wmc/trash-post`; `wmc/restore-post` brings posts back. `wmc/delete-post`, `wmc/delete-page`, `wmc/delete-comment` and the media tools skip the trash. Name what will go and get a yes. To hide something, set `status: "draft"` instead. Posts can be brought back with `wmc/undo-change` for 30 days; media files cannot.

After every change give the user the link and mention that it can be undone.
