# Full Control Plan: Elementor + WordPress + Gutenberg + Modules

Tareekh: 2026-12-30. Base: hamara plugin 3.11.0, EMCP Tools 3.24.0 (free zip), Elementor 4.4.4 (source).

**Maqsad:** AI agent ke saath website shuru se aakhir tak banana aur chalana.

**Scope mein:** Elementor (sab se zyada), WordPress core, Gutenberg, WPBakery, Yoast, Rank Math, maujooda WooCommerce tools, useful modules, logs, history, naya UI.

**Scope se bahar:** baaki page builders (Divi, Bricks waghera), marketplace, cloud, licensing, static site export, site-to-site migrate.

## Kya check hua aur kya nahi

| Baat | Kaise pata chali |
|---|---|
| Hamari 167 `wmc/*` abilities register hoti hain (bina Woo, SEO, WPBakery ke); 166 par `readonly` hint nahi | Test WordPress 7.2 par chala kar |
| Dono plugins ka UI | Test site par khol kar |
| Elementor ke native tools V3 container/heading/icon-list edit nahi karte; V4 page sada CSS se bana dete hain | Test site par chala kar |
| Elementor ka data, save aur native tools | Poori docs, source aur ~60 live tests. Tafseel: [ELEMENTOR_REFERENCE.md](ELEMENTOR_REFERENCE.md) |
| Elementor Pro ke features | **Nahi dekhe.** Pro ki copy nahi hai |

---

## 1. Sab se ahem baat: Elementor ka apna MCP

Elementor 4.4 free mein lagbhag 37 native abilities hain (`elementor/build-composition`, `manage-elements`, `manage-classes`, `manage-global-variable`, `manage-component`, `publish-document`, `manage-revisions` ...).

Lekin akele kaafi nahi:

- **Default off** hai (option `elementor_mcp_enabled`).
- Banane aur edit karne wale tools ko **Atomic Editor (V4)** chahiye. Purani sites par wo default off hai.
- V3 ke sirf kuch widgets support hote hain; baaki par `elementor_v3_not_supported` error aata hai. Duniya ki zyada tar Elementor sites V3 par hain.
- Theme builder, form submissions aur Woo settings Pro ke peeche hain.

**Faisla:**

| Page | Kaun sambhalega |
|---|---|
| V3 (containers, sections, classic widgets) | Hamare naye `wmc/elementor-*` tools |
| V4 atomic | Elementor ke native `elementor/*`, hamare hi connection aur hamare toggles ke through (jaise `rank-math/*` karte hain) |
| Agent ko kaise pata chale | `wmc/inspect-post` aur `wmc/elementor-status` batayenge ke page V3 hai ya V4 aur kaunsa tool use karna hai |

Fayda: EMCP ne V4 ke liye hazaron lines khud likhi hain jo Elementor ke har update par toot sakti hain. Hum wo hissa Elementor par chhorte hain aur mehnat V3 par lagate hain, jahan native tools kamzor hain.

---

## 2. Pehle ye theek karna zaroori hai

| # | Masla | Asar | Hal |
|---|---|---|---|
| 1 | `update-post` / `update-page` Elementor page par bhi `post_content` likh kar success bolte hain | Live page par kuch nahi badalta, agent samajhta hai ho gaya | Builder pages par `content` refuse, sahi tool ka naam batao |
| 2 | Undo sirf WPBakery mein (revision) hai | Galat edit wapas lena mushkil | History (section 5) |
| 3 | 166 abilities par `readonly`/`destructive` hint nahi | AI client read aur delete mein farq nahi kar sakta | Guard se naam aur toggle ke hisaab se lagana, phir haath se check |
| 4 | Bundled MCP adapter 0.5.0, EMCP 0.7.4 par hai. Doosra plugin apni copy pehle load kare to wahi chalti hai | Alag sites par alag behaviour | 0.7.4 par upgrade, dono halat mein test |
| 5 | `http_request_timeout` filter poori site ki har request ko 60 second deta hai | Koi bhi slow API poori site ko latka sakti hai | Sirf hamare image import ke dauran |
| 6 | `write-file` backup nahi leta; `clear-cache` Elementor CSS clear nahi karta aur saare transients urata hai | Data ka risk, purana design dikhna | File backup; Elementor CSS + safe transients |
| 7 | Settings array, default config, count, system prompt sab haath se update | Har naye tool par bhoolne ka chance; page par "18 categories" likha hai jab ke 23 hain | Ek jagah declare, baaki sab khud bane |

Point 7 ke baad CLAUDE.md ki checklist bhi chhoti ho jayegi.

---

## 3. Naye tools

Usool: kam magar taqatwar tools. Agent ko 100 alag "add-heading, add-button" nahi chahiye; ek `add-element` aur ek achhi widget catalog behtar chalti hai. EMCP bhi isi taraf aa chuka hai.

Har write tool mein: `dry_run`, object permission check, history entry, save ke baad read-back.
Har delete mein: `confirm: true`.

### 3A. Elementor (~34 tools, sab se badi priority)

| Group | Tools (`wmc/elementor-...`) |
|---|---|
| Samajhna | `status` (version, Pro, V3/V4, native MCP on/off), `inspect` (page tree), `get-element`, `find-elements`, `page-snapshot` (structure + colors + fonts + responsive + SEO ek call mein) |
| Widgets | `list-widgets`, `get-widget-schema` (aasan params ya poora schema; third-party addon widgets bhi, kyunki schema live registry se aata hai) |
| Page banana | `create-page`, `build-page` (poora page ek JSON tree se), `update-page-settings`, `duplicate-page`, `export-page`, `import-page`, `clear-page` |
| Element edit | `add-element` (container ya koi bhi widget), `update-elements` (ek save mein kai), `move-element`, `duplicate-element`, `remove-element`, `reorder-elements` |
| Text aur links | `find-text`, `replace-text` (page ya poori site, pehle dry run) |
| Design system | `get-kit`, `update-colors`, `update-typography`, `update-theme-style` (buttons, headings, forms, layout, breakpoints), `custom-css` |
| Templates | `list-templates`, `save-template`, `apply-template`, `delete-template` |
| Pro (sirf jab active) | `theme-template` (header, footer, single, archive + conditions), `popup` (triggers, timing), `dynamic-tags`, `custom-code`, `form-submissions` (personal data, default off) |
| Maintenance | `regenerate-css` |

Engine ke usool: [ELEMENTOR_REFERENCE.md](ELEMENTOR_REFERENCE.md) section 6 ka 9-step save. Sab se ahem:

1. Addon plugin band ho to edit **mana**: warna Elementor us ke widgets hamesha ke liye mita deta hai.
2. Har save ke baad wapas parh kar milana; kuch gayab ho ya page render na ho to purana data foran wapas.
3. Settings hamesha poori bhejna, warna baaki page settings ya site ke colors mit jate hain.
4. AI ki di hui value ki shakal theek karna (`"10px"` ko sahi object banana) aur bataana ke kaunsi setting ka asar nahi hoga.
5. Kisi ke editor mein unsaved khula page: save mana.
6. V4 on ho to nayi page native `elementor/build-composition` se, sade CSS ke saath.

### 3B. WordPress core (~32 tools)

| Group | Tools |
|---|---|
| Content (har post type) | `query-posts`, `get-post`, `patch-post-content`, `duplicate-post`, `trash-post`, `restore-post`, `list-post-types`, `list-taxonomies`, `get-page-html` (visitor ko asal mein kya dikhta hai) |
| Terms | `get-terms`, `save-term`, `delete-term`, `set-post-terms` |
| Media | `upload-media` (URL ya base64), `set-featured-image`, `resize-media` |
| Menus | `get-menu` (poora tree), `save-menu-item`, `delete-menu-item`, `reorder-menu`, `assign-menu-location` |
| Settings | `get-settings`, `update-settings` (general, reading, homepage, logo), `get-option`, `patch-option` (poore option ke bajaye ek key) |
| Updates | `list-updates`, `update-plugin`, `update-theme`, `delete-theme`; update ke baad site health check |
| Files aur DB (off by default) | `edit-file`, `search-files`, `delete-file`, `list-tables`, `describe-table`, `query-db` (sirf SELECT) |
| Fallback | `rest-discover`, `rest-request`: jis kaam ka tool nahi, wo WordPress REST se, usi user ki permission par |

`rest-request` "max of the max" ka sab se sasta raasta hai: jo plugin REST deta hai wo khud control mein aa jata hai. GET on, write off by default; password aur MCP routes band.

### 3C. Gutenberg (~13 tools)

`get-blocks`, `edit-blocks` (add, update, move, duplicate, remove, replace text; sab ek save mein), `list-block-types`, `get-block-schema`, `list-patterns`, `insert-pattern`, `save-pattern`, `list-templates`, `get-template`, `save-template`, `reset-template`, `get-global-styles`, `update-global-styles`.

Same `edit-blocks` templates, header/footer parts aur patterns par bhi chalega.

### 3D. WPBakery (+4) aur SEO

- WPBakery: `duplicate-element`, `update-elements` (batch), `build-page`, `page-css`. Pehle asli WPBakery par maujooda 8 tools test karna, wo abhi tak nahi hua.
- Yoast / Rank Math: Elementor aur WPBakery pages ka **rendered** text audit karna, taake builder page "khaali" na lage.
- Purane SEO tools ke duplicate naam alias bana kar discovery se chhupana.

### 3E. Modules (alag on/off)

| Module | Kya karega | Faisla |
|---|---|---|
| Redirect Manager | Slug badalne ya page delete par redirect suggest, broken internal links | Lena hai (tool hai, behtar karna) |
| Security scan + hardening | Core checksum, malware ishare, score; XML-RPC, version, user listing band | Lena hai |
| Performance scan | DB, autoload, cron, cache, page audit, score | Lena hai |
| PHP Snippets (sandbox) | AI ka code **draft** rahe, admin approve kare tab chale | Lena hai; `execute-php` ka safe badal |
| Image Optimization | Compress, WebP, bulk | Lena hai |
| SVG upload | Sanitize kar ke | Lena hai |
| Brand Kits | Ek click mein colors + fonts (Elementor kit aur global styles) | Lena hai |
| Prompts + Skills | Hamari 17 skills MCP se har client ko; page blueprints | Lena hai |
| Site search + Memory | Purane sections dhoond kar reuse; site ke notes yaad rakhna | Baad mein |
| Themer | Elementor Pro ke baghair header/footer/404 | Baad mein, bada kaam |
| Backup restore | Abhi backup banta hai, restore nahi | Baad mein |
| Cloud, Marketplace, Static Site, AI Chat | | Nahi |

---

## 4. MCP call log

EMCP: har request ka method, tool, status, time, client, session, error; filter, search, CSV; 500 rows ek option mein.

Hamare liye do cheezein alag hongi:

1. **Asli ability ka naam.** Hamare setup mein har call `mcp-adapter-execute-ability` ke naam se aati hai. EMCP wala tareeqa copy karne par har row same dikhegi. Isliye log hamare guard mein lagega, jahan asli naam pata hota hai. Connection aur login errors ke liye adapter ka hook alag.
2. **Alag database table.** Option mein rakhne se har call par 500 rows dobara likhi jaati hain, aur do calls ek saath aayein to row gum ho sakti hai.

Har row: waqt, ability, status, duration, user, client, object (jaise "Page #42"), error, history link. Parameters mein password aur keys chhupaye jayenge. Purani rows 30 din baad khud saaf.

Agent ke liye bhi `wmc/get-activity`: "aaj kya kya badla?"

## 5. History aur undo

Guard har ability chalne ke dauran WordPress ke hooks sunega (post, meta, option, term, menu, user) aur purani value rakhega. Fayda: **maujooda tamam tools bhi cover ho jayenge**, har callback badle baghair.

- Tools: `list-changes`, `get-change`, `undo-change`.
- Undo se pehle check ke beech mein kisi aur ne to nahi badla; badla ho to ruk kar batana.
- Ek session ki sab changes ek saath undo.
- Files: badalne se pehle backup copy.
- Undo **nahi** hoga: `execute-php`, WP-CLI, raw SQL, permanent delete ke kuch hisse, bheji hui emails. UI mein saaf likha hoga.

---

## 6. UI

Hamara abhi ka page saaf aur khoobsurat hai, aur ads nahi hain. EMCP mein sale banner aur upgrade bars aadhi screen le lete hain. Ye hamari jeet hai, isko rakhna hai.

**Kamzoriyan jo nazar aayin:**

- Sab kuch ek page par: 23 sections, 63 cards, ~6,850px lamba, search nahi.
- "167 total" aur "57 active" alag cheezein ginte hain (tools aur toggles), isliye confuse karta hai.
- Ek toggle kai tools band karta hai; kaunsa tool on hai, saaf nahi.
- Connection sirf Claude Code ke liye; "connected hai ya nahi" ka test nahi.
- Kya hua, kis ne kiya, kya fail hua: kuch nahi dikhta.
- Save ke liye neeche tak scroll, unsaved ka ishara nahi.

**Naya structure (WordPress menu ke andar 6 screens, same purple look):**

| Screen | Kya hoga |
|---|---|
| Dashboard | Connection status, aakhri client, 7/14/30 din ka chart, recent changes + undo, "needs attention" (error, update, dangerous tool on) |
| Connect | Client chuno (Claude Code, Claude Desktop, Cursor, ChatGPT, VS Code) → login banao → config copy → **Test connection** |
| Tools | Left par groups, upar search, filter (read/write/dangerous/off), har tool ka apna toggle, foran save. Presets: **Read only / Editor / Full control** |
| Modules | Module cards, on/off aur settings |
| Activity | Call log, filter, CSV, har error ke saath hal |
| History | Pehle/baad ka farq, Undo |

Mobile, keyboard aur dark admin colors par bhi check. React build ki zaroorat nahi: PHP + chhota JS + REST kaafi hai aur release ka tareeqa nahi badalta. CSS/JS settings.php se nikal kar `assets/` mein (release zip ki list mein `assets` add karna hoga).

---

## 7. Phases

**Status (2026-12-31):** Phase 1 (3.12.0), Phase 2 (3.13.0), WordPress core tools (3.14.0) aur naya UI, connections, OAuth sign-in aur pehle modules (3.15.0) ka code aur tests mukammal. Sab ka release baaki. Theme module (options, demo import, child theme, blocks) 3.18.0 mein, dekho [THEME_REFERENCE.md](THEME_REFERENCE.md). Baaki kaam: Gutenberg, Elementor Pro, ACF, WPForms, asli WPBakery.

Har phase apna release hai aur akela kaam ka hai.

| Phase | Version | Kaam | Mukammal kab |
|---|---|---|---|
| 1. Bunyad | 3.12 | Section 2 ke fixes, tool registry, call log, history + undo, adapter 0.7.4 | Purane sab tools same chalein; post, meta, option edit undo ho |
| 2. Elementor core | 3.13 | 3A: samajhna, widgets, page, elements, text, kit, templates | Agent khaali site par 5-section homepage banaye, editor mein bina error khule, mobile theek ho |
| 3. Naya UI | 3.14 | 6 screens, presets, connection test | Naya user bina docs ke connect kar le |
| 4. WordPress + Gutenberg | 3.15 | 3B, 3C, REST fallback | Menu, homepage setting, blog post, header/footer sirf agent se |
| 5. Elementor Pro + V4 | 3.16 | Theme builder, popups, dynamic tags, native `elementor/*` toggles | Pro site par header + popup ban kar chale |
| 6. Modules | 3.17+ | Redirects, security, performance, snippets, images, SVG, brand kits, skills | Har module alag test |
| 7. WPBakery, SEO, baaki | 3.18+ | 3D, search, memory, Themer, restore | Asli WPBakery par test |

UI phase 3 par isliye: log aur history (phase 1) ke baghair Dashboard, Activity aur History khaali honge.

### Har phase mein test

- Throwaway WordPress (`wp-testing/`): Elementor V3 page, V4 page, Gutenberg, Yoast, Rank Math, Woo.
- Edit ke baad page Elementor editor aur front-end dono mein kholna, desktop aur mobile.
- Subscriber, author, editor, admin: kaun kya kar sakta hai.
- Release se pehle ek asli staging site. Auto-update on hai, isliye galat release seedha live sites par jata hai.

### Har phase ke saath

`settings.php`, system prompt, CHANGELOG, version (CLAUDE.md ke rules), aur skills: `elementor-page-building`, `elementor-design-system`, `gutenberg-editing`, `wordpress-site-setup`.

---

## 8. Faisle (meri salah ke saath)

1. **Naye write tools:** Elementor, Gutenberg aur content **on** (undo ke saath), files/DB/PHP/updates **off**.
2. **Purani sites:** update par unki maujooda settings na badlein.
3. **Elementor Pro:** Phase 5 ke liye licensed copy chahiye.
4. **WPBakery:** Phase 7 ke liye asli plugin chahiye.
5. **EMCP ka code:** dono plugin GPL-2.0-or-later hain, is liye reuse ki ijazat hai agar copyright notice rakha jaye. Phir bhi apna likhna behtar, taake hamare guard aur history ke saath jude.
