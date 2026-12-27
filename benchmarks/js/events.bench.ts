/**
 * External dependencies
 */
import { expect, test } from 'vitest';

/**
 * Internal dependencies
 */
import {
	groupByMonth,
	groupByMonthWithPush,
	groupByMonthWithSpread,
	sortByDateString,
	sortByParsedDate,
	type EventPost,
} from './events';

const SIZES = [20, 200, 2000];

const pad = (value: number): string => String(value).padStart(2, '0');

function createEvents(count: number): EventPost[] {
	return Array.from({ length: count }, (_, index) => {
		const seed = (index * 7919) % 9973;
		const date = [2026 + (seed % 2), pad(1 + (seed % 12)), pad(1 + (seed % 28))].join('-');

		return { id: index + 1, title: `Event ${index + 1}`, date: `${date}T${pad(seed % 24)}:00:00` };
	});
}

test.for(SIZES)('sort %i events by date', async (size, { bench }) => {
	const events = createEvents(size);

	expect(sortByDateString(events)).toEqual(sortByParsedDate(events));

	// Both subjects copy before sorting: an in-place sort would leave every later iteration with sorted input.
	let sink = 0;
	const result = await bench.compare(
		bench('new Date() in the comparator', () => {
			sink += sortByParsedDate(events).length;
		}),
		bench('ISO string comparison', () => {
			sink += sortByDateString(events).length;
		}),
		{ time: 250 }
	);

	expect(sink).toBeGreaterThan(0);
	expect(result.get('ISO string comparison')).toBeFasterThan(result.get('new Date() in the comparator'), {
		delta: 0.5,
	});
});

test.for(SIZES)('group %i events by month', async (size, { bench }) => {
	const events = createEvents(size);

	expect(groupByMonth(events)).toEqual(groupByMonthWithSpread(events));
	expect(groupByMonthWithPush(events)).toEqual(groupByMonthWithSpread(events));

	let sink = 0;
	const result = await bench.compare(
		bench('reduce with spread', () => {
			sink += Object.keys(groupByMonthWithSpread(events)).length;
		}),
		bench('loop with push', () => {
			sink += Object.keys(groupByMonthWithPush(events)).length;
		}),
		bench('Object.groupBy', () => {
			sink += Object.keys(groupByMonth(events)).length;
		}),
		{ time: 250 }
	);

	expect(sink).toBeGreaterThan(0);
	expect(result.get('Object.groupBy')).toBeFasterThan(result.get('reduce with spread'));
});
