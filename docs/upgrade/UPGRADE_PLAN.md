# Upgrade Plan — WordPress MCP Connector

Goal: AI se kam se kam errors, aur WordPress ka zyada se zyada management tools ke through.

Detail reports: [problems.md](problems.md) (kya toota hai, file:line aur fix), [roadmap.md](roadmap.md) (naye tools aur skills), [adapter.md](adapter.md) (official adapter comparison).

Ye sab code padh kar nikala gaya hai. Abhi tak WordPress par chala kar test nahi hua.

## AI update karne mein kyun chookta hai

| # | Wajah | Fix |
|---|---|---|
| 1 | Ability fail ho to bhi `execute-ability` bahar `success: true` deta hai | Ek shared wrapper jo `success:false` ko asli error banaye, agle step ke saath |
| 2 | Galat parameter naam chup-chaap ignore hota hai | Har schema mein `additionalProperties: false` |
| 3 | AI ko parameter naam bataye hi nahi jaate; instructions abilities ko "tools" kehti hain | Instructions chhoti karna, `get-ability-info` pehle call karwana, core tools seedhe expose karna |
| 4 | `wp_slash` kahin nahi, isliye backslash, blocks aur JSON kharab | Har write par `wp_slash` |
| 5 | Elementor waghera page par `post_content` likhne se kuch nahi badalta | `inspect-post` tool jo bataye content kahan hai |
| 6 | Koi `get-post` by ID nahi, partial edit nahi, read-back nahi | `get-post`, patch edit, har write ke baad stored value wapas |
| 7 | SEO values save hoti hain par kai cases mein koi padhta nahi | Active SEO plugin ke sahi keys aur format |

## Phases

### Phase 0 — Security aur data bachana (naye tools se pehle)
- Tracker ping hatana (ya opt-in).
- `get-posts` / `get-pages` se drafts ka khula access band karna.
- Har edit/delete par us specific object ka permission check; role change par `promote_user`.
- Schema XSS, public SQL backup, SVG filter fix.
- `execute-php`, `write-file`, `run-wp-cli`, DB search-replace: default **off**, toggle har jagah enforce.
- "Disable All" wala bug.
- Upar table ke fix 1, 2, 4; `assign-woo-product-categories` fatal; missing `wp-admin/includes`.

### Phase 1 — Test harness aur structure
- WordPress Playground (Node se chalta hai) aur/ya wp-env (Docker chahiye).
- Bade files ko `core/`, `modules/`, `integrations/` mein todna; registration ek jagah.
- Official adapter 0.5.0 → 0.7.3.

### Phase 2 — "Sahi jagah, sahi tareeqe se update" (4.0)
`site-context`, `inspect-post`, `get-post`, `query-posts` (har post type), patch edit, `get-meta` / `update-meta` (post, term, user, comment), `get-blocks` / `edit-blocks`, generic terms, revisions/trash/restore, `rest-discover` / `rest-request` (jo kaam kisi tool mein nahi, wo REST se).

### Phase 3 — Site customization
Templates, template parts, global styles, patterns, menu items, widgets, users, settings.

### Phase 4 — Integrations
ACF / Meta Box / Pods, Elementor, Bricks, Divi.

### Phase 5 — Baaki
Updates (core/plugin/theme), bulk kaam, cron, WooCommerce extras, forms, multisite, multilingual.

## Har phase ke saath (skills aur instructions)
- `wmc_get_system_prompt()`, `settings.php`, version — repo ke [CLAUDE.md](../../CLAUDE.md) rules.
- 13 purani skills ke galat parameters theek karna.
- Nayi skills: content editing, blocks, meta/custom fields, site editor, page builders, safe bulk changes.
- Check jo ensure kare ki skills sirf maujood abilities aur parameters use karein.

## Faisle jo owner ko lene hain
1. Tracker: hatana ya opt-in?
2. Dangerous tools upgrade par default off?
3. 4.0 mein naam merge karna (purane naam alias rahenge)?
4. Kaunsa page builder pehle?
5. Adapter: official MCP Adapter plugin par depend karna (user ko do plugin install karne honge) ya 0.7.3 bundle karna?
