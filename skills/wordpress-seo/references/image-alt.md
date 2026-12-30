# Image SEO Fixer

Alt text comes from real context (the picture, file name, caption, the post it belongs to). Never write a generic description.

## Steps

1. `wmc/get-media-without-alt`: go through all pages with `page` and `per_page`.
2. `wmc/get-media-details` per image: file name, caption, `attached_to`, size. Open the image if you can. If neither the picture nor the context tells you what it shows, ask.
3. Draft: under 125 characters, no "image of", focus keyword only where it reads naturally. Purely decorative images may stay empty; list them separately.
4. Show the whole list and get a yes.
5. `wmc/bulk-update-media` with `items` of `id` and `alt_text`, or `wmc/update-media` for one.
6. Images already placed in classic or block content keep the alt text written there. For important pages check the content with `wmc/inspect-post` and edit it with the tool it names.

## Large files

If `wmc/optimize-images` exists, call it until `remaining` is 0. It keeps a smaller WebP copy of every JPEG and PNG and pages show the copy; report `saved` from its result. If it does not exist, the module is off: suggest **MCP Connector > Modules > Smaller images** to the owner. `wmc/compress-images` only rebuilds the thumbnail sizes, so never report saved space for it. List files that stay large (`file_size_kb` over about 300) and suggest a smaller upload.

## Output format

Table: Image ID | File | Attached to | New alt text. Then the list of large files.
