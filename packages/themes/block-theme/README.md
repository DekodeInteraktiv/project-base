# Block Theme

Minimal block theme base for Dekode projects (WordPress 7.2, PHP 8.5+). Built with core blocks; T2 extensions are enabled through `t2.json`, T2 blocks are not used.

## Structure

- `theme.json`: design tokens (palette, DPE spacing, radius and font size presets) and block styles.
- `styles/`: style variations, e.g. `dark.json`.
- `templates/`, `parts/`: block templates and the header and footer template parts.
- `src/`: sources compiled by webpack. `view.css`/`editor.css` are the main stylesheets; `src/blocks/<namespace>/<block>.css` holds per-block styles, one webpack entry per file.
- `includes/`: PHP, auto-loaded by `functions.php`.

## Development

Run from the repository root:

```bash
npm run start   # watch and build
npm run build   # production build
npm run lint    # lint all packages
composer lint   # PHPCS
```

## Notes

- The footer copyright uses the `block-theme/copyright` Block Bindings source (`includes/block-bindings.php`).
- Uploading SVGs needs the Safe SVG plugin; `includes/mods-safe-svg.php` limits it to editors and above by default.
- No logo is set by default, so the site title shows in the header.
