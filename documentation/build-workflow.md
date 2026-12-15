# Build workflow
The current Project Base setup is using the [npm workspaces](https://docs.npmjs.com/cli/v7/using-npm/workspaces) concept together with [Turbo](https://turbo.build/repo/docs) to improve performance and cover some edge cases.

This new architecture replaces the previous setup of using the non-standard `entry-files.json` configuration on each package.

## How to start
The Project Base `package.json` root configuration is already prepared to build the packages assets of themes, plugins or mu-plugins, as long as each package have their own `package.json` file containing at least the following configuration:

```json
{
	"name": "@dekode/my-package-name",
	"private": true,
	"version": "1.0.0",
	"scripts": {
		"build": "wp-scripts build --webpack-copy-php",
		"start": "wp-scripts start --webpack-copy-php",
		"clean": "rm -rf node_modules build dist .turbo",
	}
}
```
Note: This will be part of the scaffolding when using any of the [create block routines](create-block.md).

For project development, run `npm run start` from the project root, as before. This task goes through all the packages that have the start script and run them in parallel.

## Different build architectures
The official `@wordpress/scripts` package supports several entry points configuration to build the packages' assets:

* Automatic block.json detection and the source code directory
* Manual list of entry points
* Fallback entry point

### Automatic block.json detection
The source code directory (the default is ./src) and its subdirectories are scanned for the existence of block.json files. If one or more are found, the JavaScript files listed in metadata are treated as entry points and will be output into corresponding folders in the build directory. The script fields in block.json should pass relative paths to block.json in the same folder.

### Manual list of entry points
The simplest way to list JavaScript entry points is to pass them as arguments for the command. This is useful when the package have a fixed list of entry points and don't want to use block.json files (e.g. plugins that are not registering blocks, or the themes assets).

```json
"scripts": {
	...
	"build": "wp-scripts build src/index.js src/another.js",
	...
}
```

### Fallback entry point
The fallback entry point is src/index.js (other supported extensions: .jsx, .ts, and .tsx) in case there is no block.json file found or entry points declared. In that scenario, the output generated will be written to build/index.js. This is useful for simple packages that don't need to declare multiple entry points and are not registering any block.

## Advanced webpack configuration

To learn more about how to extend the default configuration, please refer to the [advanced webpack documentation](advanced-webpack.md).


## Browsersync

To learn more about how to enable browsersync, please refer to the [browsersync documentation](browsersync.md).

## Pre-commit hooks

[Husky](https://typicode.github.io/husky/) runs `lint-staged` before each commit: CSS and JS/TS files are linted (JS/TS is also formatted with Prettier), and PHP files are checked with PHPCS. The hooks are installed by `npm install`.

The checks are skipped with a warning, rather than blocking the commit, when they cannot run on your machine:

- `npm` is not on the hook's `PATH` (all checks are skipped).
- `vendor/bin/phpcs` is missing, `php` is not on `PATH`, or the host PHP is older than the project requires (only PHPCS is skipped).

CI runs the same linters on every pull request, so skipped checks are still caught there.

### Troubleshooting

- **Hooks are skipped because `npm` or `php` is not found**: Git runs hooks through its own `sh`, which may not have the same `PATH` as your terminal (common with Git GUIs, IDE commit buttons, nvm, and on Windows). Husky sources `~/.config/husky/init.sh` before every hook, so you can set up `PATH` or load your Node version manager there.
- **Windows: hook fails with errors mentioning `\r` or a missing script**: the hook file was checked out with CRLF line endings. `.gitattributes` enforces LF, but an existing checkout must be refreshed once: `git rm --cached -r -q . && git reset --hard` (commit or stash your changes first).
- **WSL**: commit from the same environment you ran `npm install` in. `node_modules` installed in WSL does not work from a Windows Git client, and vice versa.
- **Disable the hooks on your machine**: set the environment variable `HUSKY=0`.
