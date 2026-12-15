/**
 * Runs PHPCS on staged PHP files from lint-staged (pre-commit hook).
 *
 * Calling `./vendor/bin/phpcs` directly from lint-staged blocks commits in several setups:
 *
 * - `composer install` has not been run, so `vendor/bin/phpcs` does not exist
 *   (e.g. frontend-only developers).
 * - No `php` binary on the host, e.g. developers who only run PHP inside Docker/wp-env.
 *   Git GUIs and IDE commit buttons may also run hooks without `php` on PATH.
 * - Host PHP is older than the project's platform version. Composer's
 *   `vendor/composer/platform_check.php` is loaded by PHPCS and fatals on older PHP.
 * - Windows cannot execute the extensionless `vendor/bin/phpcs` proxy directly.
 *
 * This wrapper skips the check with a warning in those cases instead of blocking the commit.
 * CI (`lint-php.yml`) still runs PHPCS on every pull request, so nothing slips through.
 * Invoking PHPCS as `php vendor/bin/phpcs` also makes it work the same on all platforms.
 */

/**
 * External dependencies
 */
const { spawnSync } = require('node:child_process');
const { existsSync } = require('node:fs');
const path = require('node:path');

// Keep in sync with `config.platform.php` in composer.json.
const MIN_PHP_VERSION_ID = 80500;
const MIN_PHP_VERSION = '8.5';

const root = path.resolve(__dirname, '../..');
const phpcs = path.join(root, 'vendor', 'bin', 'phpcs');
const files = process.argv.slice(2);

const skip = (reason) => {
	process.stderr.write(`\n⚠ Skipping PHPCS: ${reason}\n  PHP files will still be checked in CI.\n\n`);
	process.exit(0);
};

if (files.length === 0) {
	process.exit(0);
}

if (!existsSync(phpcs)) {
	skip('vendor/bin/phpcs not found. Run `composer install` to enable PHP linting on commit.');
}

const version = spawnSync('php', ['-r', 'echo PHP_VERSION_ID;'], { encoding: 'utf8' });

if (version.error || version.status !== 0) {
	skip('`php` was not found on PATH.');
}

if (Number(version.stdout.trim()) < MIN_PHP_VERSION_ID) {
	skip(`PHP ${MIN_PHP_VERSION} or newer is required (PHP_VERSION_ID ${version.stdout.trim()} found).`);
}

const result = spawnSync('php', [phpcs, ...files], { cwd: root, stdio: 'inherit' });

process.exit(result.status ?? 1);
