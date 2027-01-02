/** Periods offered by the dashboard. Days are in UTC, as in the access logs. */

export interface Days {
	from: string;
	to: string;
}

export const presets = {
	today: 'Today',
	yesterday: 'Yesterday',
	'7d': 'Last 7 days',
	'30d': 'Last 30 days',
	'90d': 'Last 90 days',
	month: 'This month',
	last_month: 'Last month',
	year: 'This year',
	last_year: 'Last year',
} as const;

export type Preset = keyof typeof presets;

export const defaultPreset: Preset = '30d';

export function isPreset(value: string): value is Preset {
	return Object.hasOwn(presets, value);
}

export function daysOf(preset: Preset, now: Date): Days {
	const year = now.getUTCFullYear();
	const month = now.getUTCMonth();
	const day = now.getUTCDate();
	const days = (from: number, to = Date.UTC(year, month, day)): Days => ({from: isoDay(from), to: isoDay(to)});

	switch (preset) {
		case 'today':
			return days(Date.UTC(year, month, day));
		case 'yesterday':
			return days(Date.UTC(year, month, day - 1), Date.UTC(year, month, day - 1));
		case '7d':
			return days(Date.UTC(year, month, day - 6));
		case '30d':
			return days(Date.UTC(year, month, day - 29));
		case '90d':
			return days(Date.UTC(year, month, day - 89));
		case 'month':
			return days(Date.UTC(year, month, 1));
		case 'last_month':
			return days(Date.UTC(year, month - 1, 1), Date.UTC(year, month, 0));
		case 'year':
			return days(Date.UTC(year, 0, 1));
		case 'last_year':
			return days(Date.UTC(year - 1, 0, 1), Date.UTC(year - 1, 11, 31));
	}
}

function isoDay(time: number): string {
	return new Date(time).toISOString().slice(0, 10);
}
