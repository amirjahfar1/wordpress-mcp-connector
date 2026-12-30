# Rank Math + WPBakery Plan

Abhi tak kisi live site par test nahi hua. Ye docs, source code aur repo padh kar banaya gaya hai.

## Faisla: Rank Math ke liye alag MCP server nahi

**Har website ka ek hi connection rahe (`wordpress-{slug}`). Rank Math ki abilities usi se chalein.**

Kyun:
- Rank Math free 1.0.284 apni abilities WordPress Abilities API mein `mcp.public = true` ke saath register karta hai.
- Hamara bundled adapter har `mcp.public` ability ko `discover-abilities` / `execute-ability` se deta hai, chahe wo kisi bhi plugin ki ho. To `rank-math/*` hamare hi endpoint par aa jani chahiye. (Code se confirm; live site par test baaki.)
- Alag server se kuch naya nahi milta, sirf har site ki config double hoti hai aur AI ke paas do raaste ho jaate hain.
- Alag server ke liye official MCP Adapter plugin bhi lagana padta, jo hamari purani bundled copy se takra sakta hai. Rank Math ne apni bundled copy isi wajah se hata di.

**Rank Math MCP free hai, lekin akela kaafi nahi.** Kisi ek post ya category ka SEO title, description, canonical, schema ya redirect set karne wali koi ability usme nahi hai.

| Kaam | Kaun karega |
|---|---|
| Post SEO, schema, links, redirections padhna; audit; 404, sitemap, keywords reports | `rank-math/*` (Rank Math ki apni) |
| Site-wide settings (titles, sitemap, breadcrumbs, modules, homepage SEO) | `rank-math/set-*` |
| Post/product/page SEO likhna, term SEO, canonical, robots, OG/Twitter, schema, redirects, bulk | **hamare naye `wmc/rankmath-*` tools** |

Naye tools Rank Math ke apne raaste se likhenge (`rankmath/v1/updateMeta`, `updateSchemas`, `updateRedirection`, `updateMetaBulk`, internal call se). Isse Rank Math ki apni sanitization aur permission checks lagti hain, aur hum meta key khud guess nahi karte.

## Settings page: "Rank Math" group (sirf tab dikhe jab Rank Math active ho)

| Toggle | Tools | Default |
|---|---|---|
| Read SEO | `rank-math/get-post-seo-meta`, `get-post-schema`, `get-post-links`, `get-seo-scores`, `wmc/rankmath-get-term-seo` | on |
| Reports | `audit-site-seo`, `get-link-report`, `get-404-logs`, `get-sitemap-status`, `get-top-keywords`, `get-redirections` | on |
| Post SEO write | `wmc/rankmath-set-seo` (title, description, focus keyword, robots, canonical, OG, Twitter) | on |
| Term SEO write | `wmc/rankmath-set-term-seo` | on |
| Schema write | `wmc/rankmath-set-schema`, `delete-schema` | on |
| Redirects | `wmc/rankmath-set-redirect`, `delete-redirect` | on |
| Bulk | `wmc/rankmath-bulk-set-seo` (pehle dry-run) | off |
| Site settings | `rank-math/set-*` | off |
| Auto-fix | `rank-math/fix-site-seo` (bulk mein focus keywords overwrite kar sakta hai) | off |
| AI Visibility | `rank-math/*-ai-visibility-*` (paid Content AI) | off |

`rank-math/*` par hamare toggles `wp_register_ability_args` filter se lagenge.

### Galti rokne ke rules
1. Rank Math active ho to purane generic SEO tools (`wmc/set-post-seo` waghera) usi code path par jayein, taake do raaste na rahen.
2. Har write ke baad stored value wapas aaye.
3. Sirf bheje gaye fields badlein; baaki (jaise `noindex`) waise hi rahen.
4. Unknown parameter par error.
5. Robots array, focus keyword comma-separated.

## WPBakery

WPBakery ka apna MCP maujood hai (WPBakery AI plugin), lekin usko WPBakery 9.0+, PHP 8.2+ aur **paid Support Plus** chahiye. Is par depend nahi karte; jis site par ho, uski abilities isi connection se aa sakti hain (verify karna hoga).

Hamare tools (WPBakery active ho tab):

| Tool | Kaam |
|---|---|
| `wmc/wpbakery-inspect` | Page ka structure: har row/column/element ek ID ke saath |
| `wmc/wpbakery-list-elements`, `get-element` | Site par maujood elements aur unke params (`WPBMap`) |
| `wmc/wpbakery-update-element` | Sirf ek element ka text ya param badalna |
| `add` / `move` / `remove` element | Structure badalna |

Galti rokne ke rules: kabhi poora `post_content` dobara na likha jaye; baaki shortcodes byte-for-byte same rahen; save se pehle revision; `wp_slash`; custom CSS meta dobara generate; save ke baad read-back; homepage body locked (Merch ka rule).

**Unconfirmed:** shortcode format, encoded params aur CSS meta official docs se confirm nahi hue. Banane se pehle asli `js_composer` plugin ka code ya staging site chahiye.

## Merch mein haalaat

- 29 sites: 17 hamare connector par, 12 purane `@adsim/wordpress-mcp-server` par. Purani 12 ko ye tools tab milenge jab unpar plugin install ho.
- 12 sites par Rank Math recorded hai; baaki ka pata nahi. Page builder kisi profile mein recorded nahi.
- Ek asli bug: `trapstaritalystore-com` par category description ka saara HTML ud gaya (`wmc/update-woo-product-category`). Phase 0 mein fix.

## Order

1. Phase 0 (security aur false-success fixes, [UPGRADE_PLAN.md](UPGRADE_PLAN.md)) + category HTML bug.
2. Rank Math tools + settings group.
3. Ek staging/test site par test (`rank-math/*` hamare endpoint par dikhti hain ya nahi).
4. WPBakery tools.
5. Plugin release, sites update, phir Merch instructions.

## Merch session ke liye instructions (release ke BAAD bhejni hain)

Abhi bhejne par Merch ka agent aise tools dhoondega jo bane hi nahi.

> Har site ka ek hi MCP rahega (`wordpress-{slug}`); Rank Math ka alag MCP install nahi karna. New client onboarding mein: (1) WordPress MCP Connector ka naya version install karo, (2) Rank Math active ho to `client-profile.json` mein likho, (3) `rank-math/get-post-seo-meta` se probe karo, (4) SEO padhne ke liye `rank-math/*`, likhne ke liye `wmc/rankmath-*`, (5) WPBakery page par `post_content` kabhi direct na likho, `wmc/wpbakery-*` use karo. Ye rules `docs/rules/wordpress-mcp.md` aur `.claude/skills/wordpress-mcp-abilities.md` mein add karo.
