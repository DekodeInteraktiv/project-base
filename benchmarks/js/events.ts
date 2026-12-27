export interface EventPost {
	id: number;
	title: string;
	date: string;
}

export type EventsByMonth = Partial<Record<string, EventPost[]>>;

const monthKey = (event: EventPost): string => event.date.slice(0, 7);

export function sortByParsedDate(events: EventPost[]): EventPost[] {
	return events.toSorted((a, b) => new Date(a.date).getTime() - new Date(b.date).getTime());
}

// REST API dates are ISO 8601 strings in one timezone, so they order chronologically as plain strings.
export function sortByDateString(events: EventPost[]): EventPost[] {
	return events.toSorted((a, b) => {
		if (a.date < b.date) {
			return -1;
		}

		return a.date > b.date ? 1 : 0;
	});
}

export function groupByMonthWithSpread(events: EventPost[]): EventsByMonth {
	return events.reduce<EventsByMonth>((groups, event) => {
		const key = monthKey(event);

		return { ...groups, [key]: [...(groups[key] ?? []), event] };
	}, {});
}

export function groupByMonthWithPush(events: EventPost[]): EventsByMonth {
	const groups: EventsByMonth = {};

	for (const event of events) {
		(groups[monthKey(event)] ??= []).push(event);
	}

	return groups;
}

export function groupByMonth(events: EventPost[]): EventsByMonth {
	return Object.groupBy(events, monthKey);
}
