# Benchmarking

Benchmarks answer one question: is this code fast enough, or did my change make it slower? They live in `benchmarks/`, outside the packages, and are never deployed. They are not tests: nothing runs them in CI, and they do not check behaviour.

| Level | Command | Tool | Needs wp-env | Answers |
|---|---|---|---|---|
| JS/TS functions | `npm run bench:js` | [Vitest](https://vitest.dev/guide/benchmarking) 5 | No | Which way of writing this logic is faster, and from what data size does it matter? |
| PHP against WordPress | `npm run bench:php` | [PHPBench](https://phpbench.readthedocs.io/) 1.7 | Yes | What does this template, block or filter cost on the server? |
| Whole page | `npm run bench:page` | Node script | Yes | Did the response time of this URL change? |

`npm run bench` runs the JS and PHP benchmarks one after the other.

## Before you measure

- Compare on one machine, in one sitting. Numbers from a colleague's laptop or from last week say nothing about your change.
- Run the unchanged code twice first. The difference between two identical runs is your noise floor; a change smaller than that is not a result.
- Close what you can. A build, a video call or a game in the background moves PHP timings by 20% or more.
- For PHP and page benchmarks, turn the debug constants off. wp-env enables `WP_DEBUG` and `SCRIPT_DEBUG` by default, which slows every request and loads unminified scripts. Put this in `.wp-env.override.json` (git-ignored) and run `npm run wp-env start`:

```json
{
	"config": {
		"WP_DEBUG": false,
		"SCRIPT_DEBUG": false
	}
}
```

## JS and TypeScript

Files: `benchmarks/js/*.bench.js` or `*.bench.ts`. TypeScript needs no configuration.

```bash
npm run bench:js                 # everything
npm run bench:js -- events       # files whose path contains "events"
```

The examples:

- `intl-formatting.bench.js`: formatting Norwegian dates and prices, and sorting names, with options passed on every call against one shared `Intl` formatter. A shared formatter is 30 to 50 times faster on a list of 100 items.
- `events.bench.ts` with `events.ts`: sorting and grouping events from the REST API, at 20, 200 and 2000 items. It shows a typed module under test, and how a difference can be constant (sorting) or grow with the list (grouping).

To benchmark your own code, import it from the package, for example `import { groupEvents } from '../../packages/plugins/events/src/group-events';`, and compare the variants in one test:

```js
/**
 * External dependencies
 */
import { expect, test } from 'vitest';

test('describe what is compared', async ({ bench }) => {
	let sink = 0;
	const result = await bench.compare(
		bench('current', () => {
			sink += current(data).length;
		}),
		bench('candidate', () => {
			sink += candidate(data).length;
		}),
		{ time: 500 }
	);

	expect(sink).toBeGreaterThan(0);
	expect(result.get('candidate')).toBeFasterThan(result.get('current'), { delta: 0.5 });
});
```

- Build the data outside the benchmarked function, so you time the work and not the setup.
- Use the result (the `sink` above). An engine may skip work whose result nobody reads.
- Check that the variants return the same thing before you time them. A faster wrong answer is not a win.
- `toBeFasterThan` compares the mean time. `delta` is a fraction: `0.5` means at least twice as fast. Only assert differences that large; small ones fail at random.
- Test several sizes with `test.for([20, 200, 2000])` when the list can grow. Some results flip with size: `Object.groupBy` is slower than a loop at 20 items and equal from 200.
- The numbers come from Node (V8). Other browsers differ in size, rarely in direction. Code that touches the DOM, layout or the Interactivity API cannot be measured here: measure it in the browser.

To check a refactor against the code before it, store a result and compare the next run with it:

```js
const BASELINE = './benchmarks/js/.baseline/sort-events.json'; // Git-ignored.

if (!existsSync(BASELINE)) {
	await bench('current', { writeResult: BASELINE }, run).run();
	return;
}

const result = await bench.compare(bench('current', run), bench.from('baseline', BASELINE));
expect(result.get('current')).not.toBeSlowerThan(result.get('baseline'), { delta: 0.2 });
```

## PHP

Files: `benchmarks/php/class-*-bench.php`. PHPBench runs inside the wp-env `cli` container with WordPress, the theme and all active plugins loaded (`bootstrap.php`), so benchmarks use the real `WP_Query`, block rendering and database. Start the environment first: `npm run wp-env start`.

```bash
npm run bench:php                              # everything, about a minute
npm run bench:php -- --filter=Template_Render  # one class or subject
npm run bench:php -- --group=cpu               # skip the database benchmarks
```

The examples:

- `class-template-render-bench.php`: what the theme's own templates and template parts cost to render. It measures your project as it grows; tag it on `main` and compare a branch to see what a new block, pattern or `render_block` filter added.
- `class-post-list-bench.php`: a dynamic block that lists posts, on a cold object cache. It compares a loop that loads each featured image on its own (55 queries for 24 posts) with one that primes the cache first (9 queries). Replace `core/latest-posts` with your own block to measure it.
- `class-render-block-filter-bench.php`: three ways to change block markup in a `render_block` filter. `WP_HTML_Tag_Processor` costs about 14 µs per image block; it is the safe default, and the benchmark shows what that safety costs. It also shows a budget assertion that fails the run when a subject gets too slow.

### Before and after

```bash
git switch main
npm run bench:php -- --tag=main    # store a run
git switch my-branch
npm run bench:php -- --ref=main    # compare with it
```

Read the `fastest` column: the quickest of the ten iterations, with its change from the stored run. Other work on the machine only ever adds time, so the fastest iteration moves far less between identical runs than `mode` (the most likely time) does. `rstdev` shows how much the iterations of one run disagree; above 10% the machine was busy.

Expect identical code to differ by about 5% for benchmarks that only compute, and 10 to 15% for those that query the database, on a quiet machine. Stored runs are in `benchmarks/php/.phpbench` (git-ignored).

### Writing one

Copy the example closest to your question. The rules they follow:

- One class per question, in the namespace `ProjectBase\Benchmarks`. Subjects are public methods that start with `bench_`.
- Configure with attributes (`use PhpBench\Attributes as Bench;`), not annotations.
- Create posts and terms in a `BeforeMethods` method that starts with `START TRANSACTION`, and `ROLLBACK` in `AfterMethods`. The benchmarks run against your development database, and rendering writes to it too (the navigation block creates a menu).
- Check the result once in the set-up method and throw when it is wrong. A benchmark that renders an empty list is fast and meaningless.
- Set `Revs` by how long one call takes: 1000 for microseconds, 10 to 20 for milliseconds. Each of the 10 iterations boots WordPress in a new process, which takes longer than most subjects.
- Use `ParamProviders` to run a subject at several sizes.
- Call `wp_cache_flush()` in the subject when you want the cost of an uncached request. wp-env has no persistent object cache, so benchmarks cannot tell you what Redis saves in production.

## Whole page

`benchmarks/page/server-timing.js` requests a URL 100 times and reports the time to first byte.

```bash
npm run bench:page -- --save=before / /sample-page/
# switch branch or make the change
npm run bench:page -- --compare=before / /sample-page/
```

- Paths need their trailing slash; a redirect is reported as an error.
- Compare `min`, for the same reason as `fastest` above. A difference under 5% is noise.
- `--runs=200` changes the number of requests. `WP_BASE_URL=https://project.local` measures another site.
- Results are saved in `benchmarks/page/results` (git-ignored).

Time to first byte finds a regression of about 20 ms. To see smaller ones, and where the time goes, install the Performance Lab plugin locally. It adds a `Server-Timing` header that the script reports per metric, and it can time single hooks:

```bash
npm run wp-env -- run cli wp plugin install performance-lab --activate
npm run wp-env -- run cli wp option update perflab_server_timing_settings '{"output_buffering":true,"benchmarking_actions":["wp_head"],"benchmarking_filters":["the_content"]}' --format=json
```

To find which hook or query is responsible, profile one request:

```bash
npm run wp-env -- run cli wp package install wp-cli/profile-command:@stable
npm run wp-env -- run cli wp profile stage --url=http://localhost:8888/sample-page/
npm run wp-env -- run cli wp profile hook wp_head --url=http://localhost:8888/sample-page/ --spotlight
```

For a call-level profile, start wp-env with `npm run wp-env start -- --spx`.

## What is not included, and why

- **Benchmarks in CI.** Timings on shared runners vary too much to gate a pull request on. Bundle size is the one performance figure that is exact there.
- **Browser metrics (Playwright, Lighthouse).** Locally, Largest Contentful Paint did not detect a 20 ms server regression or 540 KB of extra JavaScript, and Lighthouse scored 100 with the regression in place. Measure interaction cost in the browser with `performance.measure()` when a view script needs it.
- **Benchmarks without WordPress.** Code that cannot call `WP_Query` or `do_blocks()` is not the code that is slow.
- **Micro-benchmarks of DOM code under jsdom or happy-dom.** They measure the emulator, not a browser.
