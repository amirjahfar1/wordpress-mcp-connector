# Themes kaise kaam karti hain: theme module ke liye reference

Tareekh: 2026-12-31. `[T]` = chala kar dekha, `[C]` = source code mein dekha.

Design do agents ki behas se nikla (khud pehchan banam likha hua ilm). Nateeja: maloomat site se khud nikalti hai, tareeqa skill sikhati hai, aur jo code se pata nahi chal sakta wo notes mein.

## Usool

- Kisi ek theme ke liye code nahi. Sirf option **framework** ke hisaab se: Codestar, Redux, Customizer.
- Jo store pehchana nahi jata us par likhte nahi.
- Tabdeeli ke baad public page aur us ki CSS files dobara dekhi jati hain. "Save ho gaya" kaafi nahi.
- Guide `active-theme` parhte waqt banti hai, is liye purani nahi hoti.

## Theme options

- Codestar apne objects ki list nahi rakhta; wo `admin_menu` aur `save_post` hooks par milte hain [T].
- Codestar ka apna form handler har na bheji gayi field ko khaali kar deta hai [C]. Is liye poora set khud mila kar `save_options()`.
- Bohot si themes CSS file sirf `csf_{id}_saved` par likhti hain. `update_option()` se rang nahi badalta [T]. Undo aur `patch-option` bhi is liye `WMC_Theme_Options::announce()` bulate hain.
- Customizer ko REST mein khud banana parta hai, aur WordPress ki apni settings theme se pehle register honi chahiyen [T].

## Page kis cheez se bana hai

- `WMC_Theme_Trace` page ko ek dafa token ke saath load karta hai aur options, templates aur Elementor documents likh leta hai [T]. Token ke baghair kuch nahi chalta.
- Page ki apni options (Codestar metabox) aksar theme options par bhari hoti hain [C].

## Child theme

- NexSas `dynamic-style.css` ko `get_stylesheet_directory()` mein likhta hai lekin parent se load karta hai: aam child theme mein rang badalna band ho jata hai [T]. `split_styles()` ye pakarta hai aur child theme apni copy load karti hai.
- Kuch themes block library ke liye theme ke naam mein chhota "child" dhoondti hain [T].

## Demo import (One Click Demo Import)

- Sirf `is_admin()` mein tayyar hota hai [C]. Is liye site khud apne `admin-ajax.php` ko bulati hai, ek dafa chalne wale token ke saath [T].
- Har tukra JSON de kar request khatam karta hai; WordPress ka `wp_ob_end_flush_all` us se pehle chal kar jawab nikal deta hai, use hatana parta hai [T].
- Options cache: tukre doosri request mein database badalte hain. Nateeja parhne se pehle `alloptions` aur runtime cache saaf karna lazmi hai [T].
- Token ka naam har dafa alag ho: transient doosri request mita de to purane naam par `set_transient()` kuch save nahi karta [T].
- Theme baqi kaam (front page, Elementor kit, SVG ijazat) agli request par karti hai [C]. Is liye import ke baad ek request, phir muqabla.
- Import ka state 6 minute mein khatam hota hai [C]; hum ek din karte hain. State gum ho to dobara shuru nahi karte, warna content double.
- Poora undo mumkin nahi: importer purani terms dobara istemal karta hai aur theme saare header templates badalti hai [C]. Sirf badli hui settings wapas ho sakti hain.
- NexSas options file na mile to PHP crash karta hai [T].
