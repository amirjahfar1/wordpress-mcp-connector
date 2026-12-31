# Elementor kaise kaam karta hai: hamare tools ke liye reference

Tareekh: 2026-12-30. Isko Phase 2 ka code likhne se pehle parhna hai.

**Kahan se:** developers.elementor.com/docs (section ke andar ke saare linked pages, 270), Elementor ke 3.34 se 4.2 tak ke developer updates, recent deprecations, Elementor 4.4.6 (free) ka source, aur asli WordPress 7.2 + MySQL par live tests.

**Nishaan:** `[T]` = khud chala kar dekha · `[C]` = source code mein dekha · `[D]` = sirf docs mein

**Nahi dekha:** Elementor Pro ka code (theme builder, popups, forms, dynamic tags). In par sirf `[D]` hai.

---

## 1. Data kahan rehta hai

| Kya | Kahan | |
|---|---|---|
| Page ke elements | post meta `_elementor_data` (JSON text) | [T] |
| Page settings | post meta `_elementor_page_settings` (PHP array) | [T] |
| "Elementor se bana hai" | `_elementor_edit_mode` = `builder` | [T] |
| Document type | `_elementor_template_type` (`wp-page`, `kit`, `header`, `popup` ...) | [T] |
| Version | `_elementor_version` | [T] |
| Global colors, fonts, theme style | "Kit" naam ki ek post, uski `_elementor_page_settings` | [T] |
| Saved templates | post type `elementor_library` | [C] |
| Banaya hua CSS | `uploads/elementor/css/post-{id}.css`, haal `_elementor_css` mein | [T] |
| HTML cache | `_elementor_element_cache` | [C] |
| Sada HTML copy | `post_content`. Elementor khud banata hai; isko likhne se page nahi badalta | [T] |

Title, status, excerpt, featured image WordPress ke apne khaane mein rehte hain [D].

Export file ki shakal: `{title, type, version: "0.4", page_settings, content: [elements]}` [D].

## 2. Ek element

```json
{ "id": "6af611eb", "elType": "container", "isInner": false, "settings": {}, "elements": [] }
{ "id": "6a637978", "elType": "widget", "widgetType": "heading", "settings": {"title": "Hi"}, "elements": [] }
```

| Baat | |
|---|---|
| `elType`: `container`, `widget`; purana `section` > `column` > `widget` abhi bhi chalta hai | [T] |
| V4: `e-flexbox`, `e-div-block`, `e-grid`; widgets `e-heading`, `e-button` ... | [T] |
| ID: 7-8 hex characters, page par unique | [C] |
| **Docs ki ghalti:** docs har nested container mein `isInner: false` dikhati hain. Asal mein andar wale container par `true` hona chahiye, warna wo `e-child` ke bajaye `e-parent` ban jata hai aur layout alag hota hai | [T] |
| **Docs ki ghalti:** container ke example mein `height`, `custom_height`, `content_position` hain. Ye purane section ki settings hain; container par inka koi asar nahi. Sahi: `min_height`, `flex_justify_content`, `flex_align_items` | [T] |
| Nested widgets (tabs, accordion): repeater ke items aur child containers ki ginti barabar honi chahiye. 2 tabs aur 1 container par doosra tab khaali rehta hai, koi error nahi | [T] |

## 3. Setting ki value ki shakal

Ghalat shakal par Elementor **koi error nahi deta**. Value save ho jati hai, page par asar nahi hota.

| Control | Sahi | Ghalat ka natija |
|---|---|---|
| Slider (`min_height`, `width`) | `{"unit":"px","size":500}` | `500` ya `"500px"`: ignore [T] |
| Dimensions (`padding`, `margin`) | charon taraf: `{"unit":"px","top":"10","right":"0","bottom":"10","left":"0","isLinked":false}` | **Ek bhi taraf khaali ho to poori padding gayab** [T] |
| URL | `{"url":"https://...","is_external":"on","nofollow":""}` | sada string: link `#` ban jata hai [T] |
| Image | `{"id":12,"url":"https://..."}` (sirf url bhi chalta hai) | sada string: placeholder image [T] |
| Icon | `{"value":"fas fa-heart","library":"fa-solid"}` | sada string: default star icon [T] |
| Gallery | `[{"id":1,"url":"..."}]` | |
| Switcher | `"yes"` ya `""` | `true` conditions mein fail (neeche) |
| Color | `"#RRGGBB"`, `rgba()` | |
| Repeater | `[{"_id":"a1b2c3d", ...}]` | `_id` ke baghair save aur render ho jata hai [T], lekin item ka apna CSS isi ID se lagta hai [D]. Hamesha khud `_id` dena hai |

## 4. Wo settings jo chup-chaap kaam nahi kartin

1. **Pehla switch zaroori hai**
   - `background_color` ke saath `background_background: "classic"` [T]
   - font ki har setting ke saath `typography_typography: "custom"` [T]
   - container ki `width` ke saath `content_width: "full"` [C]; border ke saath `border_border: "solid"` (test baaki)

   Rule har control ki `condition` / `conditions` mein likha hota hai. Hamara tool wahan se parh kar switch khud on karega aur bata dega.
2. **Condition ka muqabla strict (`===`) hai** [C]. `true` aur `"yes"`, ya `2` aur `"2"` alag hain.
3. **Global color custom color par bhari hai** [T]. `__globals__.title_color` maujood ho to naya `title_color` ignore hota hai. Custom value dete waqt us key ka global khali karna hai.
4. **Jo global maujood nahi** uska reference dene se color bilkul nahi lagta, error bhi nahi [T].
5. **Ghalat spelling** (`titel_color`) save ho jati hai, "success" ke saath [T].
6. **Band breakpoint** (`align_laptop` jab sirf tablet/mobile on hon) ignore [T].

Global ka format: `"__globals__": {"title_color": "globals/colors?id=primary", "typography_typography": "globals/typography?id=primary"}`

## 5. Responsive

Desktop: `align`. Tablet: `align_tablet`. Mobile: `align_mobile`. Na dein to oopar wali value chalti hai.
Default breakpoints: mobile 767px, tablet 1024px. Baaki (`mobile_extra`, `tablet_extra`, `laptop`, `widescreen`) site ki setting se on hote hain [T].
Schema mein `align_tablet` alag nahi dikhta, sirf `is_responsive: true` hota hai [T].

## 6. Save: sab se khatarnak hissa

`Document::save()` **hamesha `true` lautata hai** (sirf permission na ho to `false`). Is par bharosa nahi karna.

| Khatra | Kya hota hai | |
|---|---|---|
| **Addon plugin band hai** | Us ke saare widgets page se **mit jate hain**, chahe hum ne unhe chhua bhi na ho | [T] |
| **Widget ke andar widget** (jo nested nahi) | Save error deta hai, lekin kharab data pehle hi likha ja chuka hota hai. Visitor ko **HTTP 500** | [T] |
| **Page ki ek setting save** | Baaki saari page settings mit jati hain | [T] |
| **Kit par `save()` ek setting ke saath** | Site ke custom colors aur theme style mit jate hain | [T] |
| `update_settings()` | Milata hai, lekin lists ko index se jorta hai: list se color **hataana** is se mumkin nahi | [C] |
| Ek jaisi do IDs | Dono elements par doosre ka style | [T] |
| `elType` na ho | Error, save nahi | [T] |
| Anjaan `elType` | Element gayab, "success" | [T] |
| `id` na ho | `null` ID save hoti hai, us par CSS nahi lag sakta | [T] |
| Save ke baad CSS file delete | Cached page bina style ke dikh sakta hai jab tak CSS dobara na bane | [T] |

### Hamara save (`wmc/elementor-*` ke liye lazmi order)

1. Data parho. `_elementor_data` kharab JSON ho to ruk jao.
2. Page kisi ke editor mein unsaved khula ho to ruk jao.
3. **Page ke har purane element ka widget registered hai?** Nahi to mana: "ye addon plugin band hai, pehle on karo".
4. Naye data ki jaanch: IDs unique, `elType` / `widgetType` maujood, widget ke andar children sirf nested widgets mein, andar ke containers par `isInner: true`, control ke naam aur value ki shakal.
5. Settings hamesha poori: purani + nayi mila kar bhejna.
6. `Document::save()` try/catch mein.
7. Wapas parho, saari IDs milao. Kuch gayab ya error: **foran purana data wapas**.
8. CSS dobara banao, page render kar ke dekho. Render fail: purana data wapas.
9. Warnings lautao: "ye setting ka asar nahi hoga kyunki ...".

Published page par draft: `get_autosave(0, true)` par save karne se live page waisa hi rehta hai [T].

## 7. Schema (kaunsi settings maujood hain)

- `get_controls()` normal page load mein **style ki 145 settings chhupa deta hai** (container: 227 dikhti hain, asal 372). Pehle `\Elementor\Core\Frontend\Performance::set_use_style_controls( true )` lagana hai, baad mein wapas `false` [T].
- Free Elementor mein is test site par 83 widgets the; heading ki 277 settings. Poora schema AI ko bhejna bohot bada hai: pehle chhoti catalog, phir maangne par section ke hisaab se.
- Docs addon banane ke liye likhi hain, isliye har addon ke widgets bhi isi registry se mil jate hain. Alag code nahi chahiye.
- `widgetType` ka naam: chhote letters, bina space [D].

## 8. Design system (Kit)

Har kit mein 4 system colors aur 4 system fonts: `primary`, `secondary`, `text`, `accent` [T].

```json
{"_id": "primary", "title": "Primary", "color": "#6EC1E4"}
{"_id": "primary", "title": "Primary", "typography_typography": "custom", "typography_font_family": "Roboto", "typography_font_weight": "600"}
```

Apne colors: `custom_colors`, fonts: `custom_typography`. Jo default hai wo save nahi hota, isliye parhne ke liye `get_settings()`, raw meta nahi [T].
Baaki tabs: typography, buttons, images, form fields, background, layout, lightbox, site identity, custom CSS [C].

Acha page = pehle kit set karo, phir widgets mein `__globals__` use karo. Tab baad mein ek jagah se poori site ka rang badal sakta hai.

## 9. V4 (Atomic Editor)

Docs ke 270 pages mein V4 ka data format **kahin nahi likha**. Ye code aur test se hai.

- 4.0 se **nayi sites par default on**, purani sites par off jab tak malik on na kare [D]. Ek page par V3 aur V4 dono reh sakte hain [D].
- Shakal bilkul alag: values `{"$$type":"string","value":"h1"}`, style alag `styles` hissa jisme class, breakpoint aur hover ke variants [T].
- **Native `elementor/build-composition` sada CSS leta hai**, jaise `padding: 40px; @media(--mobile){ padding: 10px; }` aur khud V4 format banata hai [T]. AI ke liye ye bohot aasan hai.
- **Native tools V3 container, heading, icon-list edit karne se mana karte hain** (`elementor_v3_not_supported`) [T].
- Hamara normal save V4 data ko nuqsan nahi deta [T].

**Is liye:**

| Page | Tool |
|---|---|
| Nayi page, V4 on | native `elementor/build-composition` |
| V4 elements ka edit | native `elementor/manage-elements` |
| V3 page ya V4 off | hamare `wmc/elementor-*` |
| Dono mile hue | element ke hisaab se, `inspect` batayega |

## 10. Elementor Pro (sirf docs se, code dekhna baaki)

- **Free mein dynamic tags nahi chalte**: tag save ho jata hai lekin purana text hi dikhta hai [T]. Format: `"__dynamic__": {"title": "[elementor-tag id=\"abc\" name=\"post-title\" settings=\"%7B%7D\"]"}` [C].
- Dynamic tag wohi control leta hai jiski category mile: text, url, image, media, gallery, number, color, post_meta [D].
- Conditions templates, popups aur custom code teeno par lagti hain. Groups: `general`, `archive`, `singular`; include aur exclude; cache hoti hain, badalne ke baad clear karni hain [D].
- Theme locations: header, footer, single, archive. Theme ka support zaroori [D].
- Form ke fields ek repeater hain: text, email, textarea, url, tel, radio, select, checkbox, acceptance, number, date, time, upload, password, html, hidden, step, recaptcha, recaptcha_v3, honeypot [D].
- Form actions: submissions, email, email 2, redirect, webhook, MailChimp, Drip, ActiveCampaign, GetResponse, ConvertKit, MailerLite, Slack, Discord, popup [D]. Inki API keys kabhi export ya log mein nahi aani chahiyen.

## 11. Kaam ke hooks aur commands

| | |
|---|---|
| `elementor/document/before_save`, `after_save`, `elementor/editor/after_save` | save par sunna |
| `elementor/document/save/data` | save se pehle data dekhna |
| `elementor/widgets/register`, `unregister()` | widgets |
| `files_manager->clear_cache()` | poori site ka CSS dobara |
| `wp elementor replace-urls`, `kit export/import`, `library import` | inke PHP classes hamare tools bhi use kar sakte hain |

Purani cheezein jin par bharosa nahi: Schemes, `elementor-column-wrap`, `.elementor-widget-container`, Swiper 5.

## 12. Stress test se kya pata chala (2026-12-31, 3.17.0)

Sab `[T]`, Elementor 4.4.6 free.

- `SWITCHER` aur `POPOVER_TOGGLE` ka `return_value` aksar control mein nahi likha hota; default `yes` hai.
- Container ki settings `content` tab mein nahi, `layout` tab mein hain.
- Gradient ko dono rang chahiye, warna CSS mein kuch nahi likha jata.
- Animation ke naam control ke `options` mein nahi, control class ke `get_animations()` mein hain. Icon ke naam `assets/lib/font-awesome/json/*.json` ki keys hain.
- Unit `custom` par value jaisi hai waisi likhi jati hai. Alag alag units isi se mumkin hain; sada `0` ke bajaye `0px`, warna `calc()` toot jata hai.
- Container ke `css_filters_*` sirf background overlay par lagte hain.
- Phone par har container 100% chora hai jab tak `width_mobile` na ho.
- Ek hi page par parallel saves: MySQL `GET_LOCK` parhne se pehle, `clean_post_cache` ke saath. Lock save ke baad khulta hai.
- 1,176 elements ka ek save lagbhag 20 second (PHP bina opcache). Is ka aadha hissa Elementor ka apna `Document::save()` hai, is liye tabdeeliyan ek save mein.

## 13. Themes ki block library (2026-12-31, 3.18.0)

- Koi standard list nahi. Zyada tar themes aur addons `Elementor\TemplateLibrary\Source_Base` se apni class banate hain, lekin use `templates_manager` mein register nahi karte: `get_declared_classes()` se milti hai [T].
- Editor ka Insert button Elementor ke ajax actions chalata hai (`elementor/ajax/register_actions`): ek list ke liye, ek block ke liye. Inko pakarne ke liye `WMC_Elementor_Requests` Ajax module ki jagah khara hota hai [T].
- `get_data()` pictures khud media library mein lata hai, aur jo widget site par nahi use **bina bataye** chhor deta hai [C]. Is liye server ka asal jawab `http_response` filter se dekha jata hai.
- SVG tab hi aata hai jab `elementor/files/allow_unfiltered_upload` ijazat de, warna grey placeholder [T].
- Bohot si themes nakaam download ko khaali list ki shakal mein yaad rakhti hain; `get_library_data( true )` dobara lata hai [C].
- Jo addons sirf apni REST ya admin-ajax se block dete hain wo is tareeqe se nahi milte.
- Test script mein `$id`, `$pages`, `$page` global na rakhein: `setup_postdata()` unhe badal deta hai [T].

## 14. Phase 2 ke lazmi tests

Section 3, 4 aur 6 ki har row ka ek test. Khaas taur par:

- addon band kar ke edit: page waisa hi rahe, saaf paigham
- widget ke andar widget: save se pehle mana
- page ki ek setting aur kit ka ek color badalna: baaki sab waisa hi
- `padding: "10px"`: sahi shakal mein badle ya saaf error
- global color wale heading par naya color: asar dikhe
- har edit ke baad page HTTP 200, desktop aur mobile dono
