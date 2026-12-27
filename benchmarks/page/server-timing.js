/**
 * Times how long WordPress takes to answer a URL: the time to first byte and, when the response has a Server-Timing
 * header (the Performance Lab plugin sends one), each metric in it.
 *
 * Usage: npm run bench:page -- [--runs=100] [--save=<name>] [--compare=<name>] [path or URL ...]
 */

/**
 * External dependencies
 */
const { mkdirSync, readFileSync, writeFileSync } = require('node:fs');
const { join } = require('node:path');
const { parseArgs } = require('node:util');

const WARMUP_RUNS = 5;
const RESULTS_DIR = join(__dirname, 'results');

const { values: options, positionals } = parseArgs({
	allowPositionals: true,
	options: {
		runs: { type: 'string', default: '100' },
		save: { type: 'string' },
		compare: { type: 'string' },
	},
});

const baseUrl = process.env.WP_BASE_URL ?? 'http://localhost:8888';
const paths = positionals.length ? positionals : ['/'];
const runs = Number.parseInt(options.runs, 10);

const round = (value) => Math.round(value * 10) / 10;

function median(values) {
	const sorted = values.toSorted((a, b) => a - b);
	const middle = Math.floor(sorted.length / 2);

	return sorted.length % 2 ? sorted[middle] : (sorted[middle - 1] + sorted[middle]) / 2;
}

function parseServerTiming(header) {
	const metrics = {};

	for (const entry of (header ?? '').split(',')) {
		const [name, ...params] = entry.trim().split(';');
		const duration = params.find((param) => param.trim().startsWith('dur='));

		if (name && duration) {
			metrics[name] = Number.parseFloat(duration.split('=')[1]);
		}
	}

	return metrics;
}

async function request(url) {
	const start = performance.now();
	const response = await fetch(url, { redirect: 'manual' });
	const ttfb = performance.now() - start;

	await response.arrayBuffer();

	if (!response.ok) {
		throw new Error(`${url} answered ${response.status}`);
	}

	return { ttfb, ...parseServerTiming(response.headers.get('server-timing')) };
}

async function measure(path) {
	const url = new URL(path, baseUrl).href;
	const samples = {};

	for (let i = 0; i < WARMUP_RUNS + runs; i++) {
		const timings = await request(url);

		if (i < WARMUP_RUNS) {
			continue;
		}

		for (const [metric, value] of Object.entries(timings)) {
			(samples[metric] ??= []).push(value);
		}
	}

	return Object.fromEntries(
		Object.entries(samples).map(([metric, values]) => [
			metric,
			{ min: round(Math.min(...values)), median: round(median(values)) },
		])
	);
}

async function main() {
	const baseline = options.compare
		? JSON.parse(readFileSync(join(RESULTS_DIR, `${options.compare}.json`), 'utf8'))
		: undefined;
	const results = {};
	const rows = [];

	for (const path of paths) {
		results[path] = await measure(path);

		for (const [metric, timing] of Object.entries(results[path])) {
			const row = { path, metric, 'min (ms)': timing.min, 'median (ms)': timing.median };
			const before = baseline?.[path]?.[metric]?.min;

			// Other work on the machine only ever adds time, so the fastest sample moves far less between identical
			// runs than the median does. That makes it the figure to compare.
			if (before !== undefined) {
				row[`${options.compare} min (ms)`] = before;
				row['diff (ms)'] = round(timing.min - before);
				row['diff (%)'] = round(((timing.min - before) / before) * 100);
			}

			rows.push(row);
		}
	}

	// eslint-disable-next-line no-console
	console.table(rows);

	if (options.save) {
		mkdirSync(RESULTS_DIR, { recursive: true });
		writeFileSync(join(RESULTS_DIR, `${options.save}.json`), JSON.stringify(results, null, '\t'));
	}
}

main();
