# Agent Instructions

Bedrock-inspired WordPress monorepo. Follow these conventions when generating code.

## Project Structure

```
benchmarks/      # Performance benchmarks: js/ (Vitest), php/ (PHPBench in wp-env), page/ (response time)
documentation/   # Documentation of custom functionality
packages/
  plugins/       # WordPress plugins (npm workspace)
  themes/        # WordPress themes (npm workspace)
  mu-plugins/    # Must-use plugins (npm workspace)
  translations/  # Translation files
public/
  wp/            # WordPress core (managed by Composer, do not edit)
  content/       # wp-content equivalent (plugins, themes, mu-plugins, languages)
  wp-config.php
tools/           # Local development utilities
```

New plugins go in `packages/plugins/<plugin-name>/`, themes in `packages/themes/<theme-name>/`, and mu-plugins in `packages/mu-plugins/<plugin-name>/`. They must be required by Composer which symlinks these into `public/content/` automatically.

## Tech Stack

- **PHP**: 8.5+ - use modern PHP features (typed properties, enums, readonly, match expressions, named arguments, fibers where appropriate)
- **WordPress**: 7.2 with Full Site Editing (FSE/block themes)
- **T2 framework**: `t2/t2` - WordPress framework (extensions, utilities, editor tooling; its blocks are not used - build with core blocks)
- **Node.js**: 24+ via `.nvmrc`
- **Package manager**: npm 11+ (not yarn or pnpm)
- **Monorepo orchestration**: Turbo (`turbo.json` at root)
- **PHP coding standard**: `dekode/coding-standards` (extends WordPress Coding Standards)
- **JS/CSS linting**: ESLint extends `@wordpress/eslint-plugin/recommended`; StyleLint extends `@wordpress/stylelint-config/scss`; Prettier extends `@wordpress/prettier-config` with `printWidth: 120`

## Namespace Conventions

| Package type | Namespace pattern | Example |
|---|---|---|
| Block plugin | `{Project}\BlockLibrary\Blocks\{BlockName}` | `ProjectBase\BlockLibrary\Blocks\HeroBanner` |
| Block plugin feature | `{Project}\BlockLibrary\{Feature}` | `ProjectBase\BlockLibrary\DonationForms` |
| Integration plugin | `{Project}\Integrations\{Feature}` | `ProjectBase\Integrations\Member` |
| Theme | `{Project}\Theme\{Feature}` | `ProjectBase\Theme\PostTypes\Event` |
| MU-plugin | `{Project}\{PluginName}` | `ProjectBase\WinOrg` |

- Sub-namespaces reflect feature/domain grouping, not file structure
- Helper functions live in the same namespace as their feature

## Block Theme Structure

```
packages/themes/<theme-name>/
  theme.json          # Design tokens, settings, styles (version 3)
  t2.json             # T2-specific feature flags and block configuration
  style.css           # Theme header comment (minimal styles here)
  functions.php       # Theme setup - auto-loads includes/ and build/*/block.php via glob
  templates/          # Full-page block templates (.html)
  parts/              # Reusable template parts (.html)
  styles/             # Style variations (theme.json fragments), e.g. dark.json
  webpack.config.js   # Extends the root config (if present) with an entry per src/blocks/*/*.css file
  src/                # Source assets (compiled by webpack)
    editor.css / editor.js   # Block editor styles/scripts
    view.css / view.js       # Frontend styles/scripts
    blocks/<namespace>/<block>.css  # Per-block styles, e.g. blocks/core/group.css; each file is a webpack entry
  includes/           # PHP includes (auto-loaded via glob in functions.php)
  languages/          # Translation files
```

**`functions.php` pattern** - always auto-load via glob; never require files individually:
```php
defined( 'ABSPATH' ) || exit;

\array_map( fn( $f ) => require_once $f, \glob( __DIR__ . '/includes/*.php' ) );
\array_map( fn( $f ) => require_once $f, \glob( __DIR__ . '/build/*/block.php' ) );
```

**`includes/` organisation** - split by concern, one file per feature:
- `setup-theme.php` - menus, theme supports, image sizes
- `post-type-{slug}.php` - one file per custom post type
- `taxonomies.php` - taxonomy registrations
- `blocks.php` - block-related setup and allowed blocks
- `block-bindings.php` - Block Bindings sources (e.g. `block-theme/copyright`)
- `wordpress-cleanup.php` - removes unneeded WordPress head output and headers
- `mods-{plugin}.php` - tweaks to a third-party plugin, one file per plugin (e.g. `mods-safe-svg.php`)
- `t2-*.php` - T2 framework integration hooks

## CSS

- Design tokens (colours, font sizes, spacing, radius) live in `theme.json`; use the presets (`var(--wp--preset--spacing--40)`) instead of raw values.
- Block styling goes in `theme.json` first, then in `src/blocks/<namespace>/<block>.css` for what `theme.json` cannot express.
- Plugin block CSS is structural only (layout, positioning, resets, `fill: currentColor`). Colour, typography, spacing, gaps, padding and radius belong to the theme. A theme may know about a plugin; a plugin must never assume a theme.

## T2 Framework & Webpack

`@t2/*` packages are declared as webpack **externals** — never bundled. The root `webpack.config.js` handles this via `DependencyExtractionWebpackPlugin`:

```js
requestToHandle: ( request ) => request.startsWith( '@t2/' ) ? `t2-${ request.substring( 4 ) }` : undefined,
requestToExternal: ( request ) => request.startsWith( '@t2/' ) ? [ 't2', request.substring( 4 ) ] : undefined,
```

- Always import from `@t2/editor` in JS — never reference `window.t2` directly
- Do not add `@t2/*` to `package.json` dependencies — they are provided at runtime
- `t2.json` in the theme controls which T2 extensions are active (T2 blocks are disabled)

## Build & Development Commands

| Command | Description |
|---|---|
| `npm run build` | Build all packages via Turbo |
| `npm run start` | Start all package watchers via Turbo |
| `npm run start-sync` | Start watchers + BrowserSync |
| `npm run lint` | Run all linters in parallel (`lint:css`, `lint:js`, `lint:format`, ...) |
| `npm run lint:css:fix` / `lint:js:fix` | Auto-fix Stylelint / ESLint |
| `npm run format` | Auto-format with Prettier |
| `npm run create-block` | Scaffold a new Gutenberg block plugin |
| `composer lint` | PHP CodeSniffer check |
| `composer lint-fix` | PHP CodeSniffer auto-fix |
| `composer build` | Install PHP dependencies |
| `npm run wp-env start` | Start local WordPress environment (Docker) |
| `npm run bench:js` | Run JS/TS benchmarks (Vitest) |
| `npm run bench:php` | Run PHP benchmarks against WordPress (PHPBench, needs wp-env running) |
| `npm run bench:page -- <path>` | Time the response of a URL (needs wp-env running) |

## Internationalization

- **Write all strings in English** — never write Norwegian (or any other language) directly in source code; leave translation to the `.pot`/`.po` workflow.
- Primary translation target: **Norwegian Bokmål** (`nb_NO`).
- Run `npm run i18n:make-pot` to extract translation strings.

## Testing

No test infrastructure exists. Do not scaffold tests.

## Benchmarking

`benchmarks/` holds performance benchmarks, not tests: they do not check behaviour and nothing runs them in CI. See `documentation/benchmarking.md`.

- JS/TS: `benchmarks/js/*.bench.{js,ts}`, using the Vitest 5 `bench` fixture (`test('...', async ({ bench }) => { await bench.compare(...) })`). The top-level `bench()` of Vitest 4 no longer exists.
- PHP: `benchmarks/php/class-*-bench.php`, namespace `ProjectBase\Benchmarks`, configured with `PhpBench\Attributes`. WordPress is loaded, so use real APIs and never stub them. Wrap anything that writes to the database in `START TRANSACTION` / `ROLLBACK`.
- PHP benchmarks only run inside wp-env (`npm run bench:php`); the host PHP has no WordPress to load.
- `vitest`, `vite` and `phpbench/phpbench` are root dev dependencies. Do not add them to packages.
- Never report a timing difference without running the unchanged code twice first: the difference between identical runs is the noise floor.

## Agent Workflow

After code changes, run linters and fix all errors before finishing:

```bash
npm run format && npm run lint
composer lint-fix && composer lint
```

## Dependency Versioning

- **Composer**: always use `~` (tilde) — never `^`
- **npm**: always use `^` (caret)
- **Never use `*` or `latest`**
- To upgrade to a new major version, update the constraint explicitly and review the changelog

## Important Constraints

- Do not modify anything inside `public/wp/` or `vendor/` (managed by Composer).
- Do not commit secrets (`.env`, credentials). Use `.env.example` as the template.
- All packages must be registered in their local `composer.json` and/or `package.json` before use.
