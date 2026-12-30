# Abilities in the older files

For `abilities.php`, `advanced-abilities.php`, `seo-abilities.php`, `woocommerce-extended.php` and `import-abilities.php`. New groups use a module instead, see `CLAUDE.md`.

## MANDATORY RULE — Settings Page Must Always Be Updated

**Every time a new ability is added to the plugin, the settings page (`includes/settings.php`) MUST also be updated.**

### What to update in settings.php:

**1. Add the ability to `get_sections()` array**

Each ability needs an entry in the correct section (or a new section if it's a new category):

```php
array(
    'id'    => 'section_id',       // unique snake_case ID
    'title' => 'Section Title',
    'icon'  => '🔗',
    'abilities' => array(
        array(
            'label' => 'Human readable label',
            'slug'  => 'wmc/ability-name',          // ability name(s) shown on card
            'desc'  => 'What this ability does.',
            'badge' => 'read',                       // read | write | danger | moderate
            'key'   => array( 'resource', 'operation' ),  // used for enable/disable
        ),
    ),
),
```

**2. Add the key to `get_default_config()`**

```php
'resource' => array( 'operation' => 1 ),  // 1 = enabled by default
```

**3. Give a new section its place** in `WMC_Admin::PLACES` (`includes/admin/class-wmc-admin.php`).

---

## MANDATORY RULE — Every Callback Must Check is_enabled()

**Every ability callback must check if it is enabled before running.**

### In seo-abilities.php (uses WMC_SEO_Abilities helper):

```php
public static function my_callback( $params ) {
    if ( ! self::is_enabled( 'resource', 'operation' ) ) {
        return self::disabled( 'Human Label', 'resource', 'operation' );
    }
    // ... rest of callback
}
```

### In advanced-abilities.php (uses WMC_Advanced_Abilities helper):

```php
public static function my_callback( $params ) {
    if ( ! self::permalink_is_enabled( 'operation' ) ) {
        return self::permalink_disabled( 'Human Label', 'operation' );
    }
    // ... rest of callback
}
```

### In abilities.php (uses WMC_Abilities helper):

```php
if ( ! self::is_enabled( 'resource', 'operation' ) ) {
    return self::get_disabled_error( 'operation' );
}
```

The disabled response tells Claude exactly where to go to enable the ability:
```
'[Ability Name]' is currently DISABLED on your WordPress site.
How to enable: Go to WordPress Admin → MCP Connector → Enable '[Ability Name]' → Save Changes
Settings URL: https://site.com/wp-admin/admin.php?page=wmc-settings
```
