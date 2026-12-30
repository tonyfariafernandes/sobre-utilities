# Sobre Utilities

Small, focused utilities for WordPress in one plugin. Each module can be turned on or off in **Settings > Sobre Utilities**, and only enabled modules are loaded.

| Module | What it does | Default |
|---|---|---|
| **Content duplication** | A “Duplicate” link in content lists and, from WordPress 7.2, a “Duplicate” action in the ⋮ menu of the block editor. The copy made from the list keeps its terms and custom fields. Choose the post types. WooCommerce products keep their own duplication. | on |
| **SVG uploads** | SVG files for the roles you choose. Every file is sanitized on upload with [enshrined/svg-sanitize](https://github.com/darylldoyle/svg-sanitizer) (bundled); a file that cannot be sanitized is rejected. Previews and dimensions in the media library. | off |
| **Code injection** | Code before `</head>`, after `<body>` and before `</body>` on the public site (analytics, pixels, consent scripts). Raw code for users with `unfiltered_html`, sanitized for others. | on |
| **Revisions limit** | A number of revisions to keep for every post type. `WP_POST_REVISIONS` in `wp-config.php` always wins. | off |
| **E-mail obfuscation** | E-mail addresses and `mailto:` links are hidden from harvesters and restored for visitors on the first interaction. The HTML is read with the HTML API of WordPress. | on |
| **IndexNow** | Published or updated public content is sent to Bing and the other IndexNow engines (not Google), at the end of the request, without waiting. Choose the post types. Production sites only; `noindex` content in Yoast SEO or Rank Math is skipped. The key file is served by WordPress, no file on disk. | off |
| **New-tab links** | Links with `target="_blank"` get a `title` repeating their label followed by “(new window)”, editable, as accessibility guidelines require, and a visible arrow ↗ (can be turned off; not after links holding an image). | off |

Modules that change uploads or send data to a third party are **off until you enable them**.

## Requirements

WordPress 6.5 or later, PHP 7.4 or later.

## Installation

1. Copy the `sobre-utilities` folder to `wp-content/plugins/`, or upload the zip in **Plugins > Add New**.
2. Activate it, then open **Settings > Sobre Utilities**.

It also works as a must-use plugin: load `sobre-utilities/sobre-utilities.php` from a file in `wp-content/mu-plugins/`.

Deleting the plugin from the Plugins screen removes its settings. Duplicated posts and uploaded SVG files are kept.

## External service

The IndexNow module, when enabled, sends the URL of each published or updated public content, the site host name and the site's IndexNow key to [api.indexnow.org](https://www.indexnow.org/terms). Nothing is sent while the module is off, or on sites that are not in production.

## For developers

- `sobre_utilities_obfuscate_email( $email, $label = null )`: obfuscated `mailto:` link for templates.
- `\Sobre\Utilities\Modules\IndexNow::send( array $urls )`: sends URLs of the site to IndexNow, returns the HTTP code (200 or 202 = accepted).
- Filter `sobre_utilities_indexnow_skip( bool $skip, WP_Post $post )`: skip a content.
- Options: `sobre_utilities_settings` (modules and settings), `sobre_utilities_code` (injected code), `sobre_utilities_indexnow_key`.

## Translations

English, French (`languages/`). Template: `languages/sobre-utilities.pot`.

## Security

### Serving SVG files safely (recommended)

Uploaded SVG files are sanitized, but an SVG opened directly in the browser runs like a page of your site. As a second line of defense, tell the browser never to run scripts in SVG files of the uploads folder.

nginx, in the `server` block:

```nginx
location ~* ^/wp-content/uploads/.*\.svg$ {
    add_header Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox" always;
    add_header X-Content-Type-Options "nosniff" always;
}
```

Apache, in `wp-content/uploads/.htaccess`:

```apache
<FilesMatch "\.svg$">
    Header always set Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox"
    Header always set X-Content-Type-Options "nosniff"
</FilesMatch>
```

Images displayed with `<img>` are not affected: browsers never run scripts in them.

### Good to know

Every action checks a nonce and the user's capabilities; settings are sanitized on save. SVG files are sanitized by a maintained library (1.1.1, see `lib/svg-sanitize/VERSION`); keep an eye on its [security advisories](https://github.com/darylldoyle/svg-sanitizer/security). Please report vulnerabilities privately through GitHub's security advisories rather than in a public issue.

## Changelog

### 1.2.1
* Settings: the settings of a disabled module are shown disabled, with a link to the Modules tab, and kept as they are when the tab is saved.

### 1.2.0
* New-tab links: a visible arrow ↗ after links opening a new tab, in CSS, also for links added by scripts. On by default, can be turned off in the settings. Decorative (screen readers read the title), not shown after links holding an image.

### 1.1.0
* WordPress 7.2+: the “Duplicate” action of WordPress (Entity Actions API) in the block editor and the site editor, for the post types that can be duplicated, with the script of WordPress. Not added when WordPress already registers it (Gutenberg plugin). The “Duplicate” link of the content lists does not change.

### 1.0.1
* E-mail obfuscation and new-tab links read the HTML with the HTML API of WordPress instead of regular expressions. From WordPress 6.9, e-mail obfuscation uses the template output buffer of WordPress.
* Fixed: an address written with HTML entities is now obfuscated; a `data-href="mailto:..."` attribute is no longer rewritten; a `mailto:` link with a `>` in one of its attributes is now obfuscated; the markup inside a link whose label is the address (bold...) is kept.
* Fixed: links written with `target='_blank'` (single quotes) now get their title; `data-target="_blank"` is no longer taken for a new tab.
* The inline script of new-tab links uses modern JavaScript.

### 1.0.0
* First public version: settings page in tabs, modules on or off, post types for duplication and IndexNow, roles for SVG, revisions limit, editable new-tab warning, French translation.

## License

GPL-2.0-or-later. Bundled library: enshrined/svg-sanitize, GPL-2.0-or-later.

Made by [Tony Faria-Fernandes](https://github.com/tonyfariafernandes), [Adopt'un site](https://adoptunsite.fr/).
