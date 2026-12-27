/**
 * External dependencies
 */
import { expect, test } from 'vitest';

const LOCALE = 'nb-NO';
const DATE_OPTIONS = { day: 'numeric', month: 'long', year: 'numeric' };
const PRICE_OPTIONS = { style: 'currency', currency: 'NOK' };

const dateFormatter = new Intl.DateTimeFormat(LOCALE, DATE_OPTIONS);
const priceFormatter = new Intl.NumberFormat(LOCALE, PRICE_OPTIONS);
const collator = new Intl.Collator(LOCALE);

const FIRST_NAMES = ['Åse', 'Øystein', 'Anders', 'Ærlend', 'Zara', 'Bjørn', 'Ørjan', 'Kari', 'Aase', 'Odd'];
const LAST_NAMES = ['Ødegård', 'Aasen', 'Ås', 'Berg', 'Zachariassen', 'Ærø', 'Østby', 'Åkesson', 'Moen'];

const pad = (value) => String(value).padStart(2, '0');

// 100 items is one REST API page at the maximum per_page.
const events = Array.from({ length: 100 }, (_, index) => ({
	organizer: `${FIRST_NAMES[index % FIRST_NAMES.length]} ${LAST_NAMES[(index * 7) % LAST_NAMES.length]}`,
	date: `2027-${pad(1 + (index % 12))}-${pad(1 + ((index * 5) % 28))}T18:00:00`,
	price: 150 + ((index * 37) % 2000) + 0.5,
}));

test('format event dates', async ({ bench }) => {
	const optionsPerCall = () => events.map((event) => new Date(event.date).toLocaleDateString(LOCALE, DATE_OPTIONS));
	const sharedFormatter = () => events.map((event) => dateFormatter.format(new Date(event.date)));

	expect(optionsPerCall()).toEqual(sharedFormatter());

	// The results feed a sink so the engine cannot discard the work as dead code.
	let sink = 0;
	const result = await bench.compare(
		bench('toLocaleDateString(locale, options)', () => {
			sink += optionsPerCall().length;
		}),
		bench('shared Intl.DateTimeFormat', () => {
			sink += sharedFormatter().length;
		}),
		{ time: 500 }
	);

	expect(sink).toBeGreaterThan(0);
	expect(result.get('shared Intl.DateTimeFormat')).toBeFasterThan(result.get('toLocaleDateString(locale, options)'), {
		delta: 0.5,
	});
});

test('format event prices', async ({ bench }) => {
	const optionsPerCall = () => events.map((event) => event.price.toLocaleString(LOCALE, PRICE_OPTIONS));
	const sharedFormatter = () => events.map((event) => priceFormatter.format(event.price));

	expect(optionsPerCall()).toEqual(sharedFormatter());

	let sink = 0;
	const result = await bench.compare(
		bench('toLocaleString(locale, options)', () => {
			sink += optionsPerCall().length;
		}),
		bench('shared Intl.NumberFormat', () => {
			sink += sharedFormatter().length;
		}),
		{ time: 500 }
	);

	expect(sink).toBeGreaterThan(0);
	expect(result.get('shared Intl.NumberFormat')).toBeFasterThan(result.get('toLocaleString(locale, options)'), {
		delta: 0.5,
	});
});

test('sort organizers alphabetically', async ({ bench }) => {
	const organizers = events.map((event) => event.organizer);
	const localeCompare = () => organizers.toSorted((a, b) => a.localeCompare(b, LOCALE));
	const sharedCollator = () => organizers.toSorted(collator.compare);

	expect(localeCompare()).toEqual(sharedCollator());

	let sink = 0;
	const result = await bench.compare(
		bench('localeCompare(name, locale)', () => {
			sink += localeCompare().length;
		}),
		bench('shared Intl.Collator', () => {
			sink += sharedCollator().length;
		}),
		{ time: 500 }
	);

	expect(sink).toBeGreaterThan(0);
	expect(result.get('shared Intl.Collator')).toBeFasterThan(result.get('localeCompare(name, locale)'), {
		delta: 0.25,
	});
});
