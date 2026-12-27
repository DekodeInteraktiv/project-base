# Project name

If you are looking for instructions on how to use and install project-base, please refer to the file [INSTALLATION.md](./INSTALLATION.md)

Short summary of the main functionality and purpose of the project.

## Made by

 List the people who have been extensively involved in creating this website

## How to build

The project requires PHP 8.5+, [Composer](https://getcomposer.org/) and Node.js 24 with npm 11 (the exact Node.js version is in `.nvmrc`). Run the following in the project root:

```bash
composer install
npm ci && npm run build
```

- `composer install` installs WordPress core, plugins and PHP dependencies, and symlinks everything in `packages/` into `public/content/`.
- `npm run build` compiles the JS and CSS of all packages with `wp-scripts` (webpack and PostCSS), orchestrated by Turbo. Use `npm run start` to watch for changes during development.

See [INSTALLATION.md](./INSTALLATION.md) for the full local setup (Local, wp-env, BrowserSync) and [documentation/build-workflow.md](./documentation/build-workflow.md) for how the build works.

List any project-specific steps or quirks here, for example required environment variables, private Composer repositories or extra build steps.

## Benchmarking

Performance benchmarks live in `benchmarks/` and are never deployed. See [documentation/benchmarking.md](./documentation/benchmarking.md) for how to write one and how to compare a change with the code before it.

```bash
npm run bench:js     # JS/TS functions (Vitest)
npm run bench:php    # PHP against WordPress (PHPBench, needs wp-env running)
npm run bench:page -- /sample-page/    # response time of a URL (needs wp-env running)
```

## Custom wp-cli commands
List and document any custom-made wp-cli commands on this site.

## Third party integrations
List any third-party integrations which are included in the project. Each entry should include:

**Where in the project the integration is used**
What purpose the integration serves. Is it used when the user performs a special page query, or is it an import routine which runs at specific intervals?

**How the integration is configured**
Any constants be it PHP or Javascript that need to be set, and whether these constants are different on stage and production.

**Link to documentation**
Add a link to any relevant documentation, and specify which version of an API we use.

**Authorization**
Add some words about how the third-party server authenticates incoming requests and add any API-keys necessary.

**Any terminal commands that could be useful**
Any custom made wp-cli commands which communicate with the third party, should be documented here. Also a link to any commands included in plugins which communicate with the third-party, should be included.

## Cronjobs
List all non-standard cronjobs on the site and say a few words about the purpose of each of them.

## Anonymization
Project data is anonymized using a config file, `anonymize.config.json`, where the developer is expected to declare any Personally Identifiable Information (PII) for the project in a data structure relating to database tables and entries.

This anonymization is performed using the [anonymize-mysqldump project](https://github.com/DekodeInteraktiv/anonymize-mysqldump), where you can also see the [structure of the config file](https://github.com/DekodeInteraktiv/anonymize-mysqldump#config-file).

The default configuration file provides support for a vanilla WordPress installation, with just data relating to comments and usermeta accounted for.

## AI agents
Agent instructions live in `AGENTS.md`, and shared skills, rules and settings in `.claude/`.
