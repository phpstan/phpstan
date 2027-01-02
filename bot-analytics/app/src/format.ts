import type {Interval, PeriodResponse} from './apiTypes.ts';

const number = new Intl.NumberFormat('en');
const compactNumber = new Intl.NumberFormat('en', {notation: 'compact', maximumSignificantDigits: 3});
const countries = new Intl.DisplayNames('en', {type: 'region'});

const dateFormat = (options: Intl.DateTimeFormatOptions): Intl.DateTimeFormat => new Intl.DateTimeFormat('en-GB', {timeZone: 'UTC', ...options});
const dayAndMonth = dateFormat({day: 'numeric', month: 'short'});
const wholeDate = dateFormat({day: 'numeric', month: 'short', year: 'numeric'});
const weekday = dateFormat({weekday: 'short', day: 'numeric', month: 'short', year: 'numeric'});
const hour = dateFormat({hour: '2-digit', minute: '2-digit'});

const DAY = 24 * 3600 * 1000;

export const formatNumber = (value: number): string => number.format(value);

export const formatCompactNumber = (value: number): string => value < 10_000 ? number.format(value) : compactNumber.format(value);

export const formatCountry = (code: string): string => countries.of(code) ?? code;

export function formatShare(part: number, whole: number): string {
	if (whole === 0 || part === 0) {
		return '0%';
	}

	const percent = part / whole * 100;
	return percent < 1 ? '<1%' : `${Math.round(percent)}%`;
}

export function formatDays(from: Date, to: Date): string {
	return from.getTime() === to.getTime() ? wholeDate.format(from) : wholeDate.formatRange(from, to);
}

/** The end of a period is not a part of it. */
export function formatPeriod({start, end}: PeriodResponse): string {
	return formatDays(new Date(start), new Date(Math.max(Date.parse(start), Date.parse(end) - 1)));
}

/** Under the chart */
export function formatIntervalShort(start: string, interval: Interval): string {
	return interval === 'hour' ? hour.format(new Date(start)) : dayAndMonth.format(new Date(start));
}

/** In the tooltip of the chart */
export function formatInterval(start: string, interval: Interval, period: PeriodResponse): string {
	const date = new Date(start);
	switch (interval) {
		case 'hour':
			return `${dayAndMonth.format(date)}, ${hour.format(date)} UTC`;
		case 'day':
			return weekday.format(date);
		case 'week':
			return formatDays(date, new Date(Math.min(date.getTime() + 6 * DAY, Date.parse(period.end) - 1)));
	}
}
