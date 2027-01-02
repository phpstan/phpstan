import type {Analytics} from './Analytics.ts';
import type {AudienceResponse, CountResponse, RequestedFormat, ReportResponse} from './apiTypes.ts';
import {formatCountry} from './format.ts';
import type {Router} from './Router.ts';
import type {RouteName} from './Analytics.ts';

/** One line of a box. */
export interface Row {
	label: string;
	link: ReturnType<Router<RouteName>['link']>;
	/** The page itself, in a new tab. */
	website?: string;
	/** Background class of the color in front of the label. */
	color?: string;
	badge?: string;
	requests: number;
	previous: number | null;
}

export interface Tab {
	label: string;
	/** What the rows are, above their labels. */
	heading: string;
	rows: (report: ReportResponse) => Row[];
}

const aiReferrers = new Set([
	'chatgpt.com',
	'claude.ai',
	'www.perplexity.ai',
	'gemini.google.com',
	'copilot.microsoft.com',
	'chat.mistral.ai',
]);

export const formatLabels: Record<RequestedFormat, string> = {
	html: 'HTML',
	markdown: 'Markdown',
};

export const referrerLabel = (host: string): string => host === '' ? 'Direct or unknown' : host;

export function pageRows(analytics: Analytics, pages: CountResponse[]): Row[] {
	return pages.map(({value, ...counts}) => ({
		...counts,
		label: value,
		link: analytics.router.link(() => analytics.change({page: value})),
		website: `https://phpstan.org${value}`,
	}));
}

export function referrerRows(analytics: Analytics, referrers: CountResponse[]): Row[] {
	return referrers.map(({value, ...counts}) => ({
		...counts,
		label: referrerLabel(value),
		badge: aiReferrers.has(value) ? 'AI' : undefined,
		link: analytics.router.link(() => analytics.change({referrer: value, audience: 'people'})),
	}));
}

export function countryRows(analytics: Analytics, countries: CountResponse[]): Row[] {
	return countries.map(({value, ...counts}) => ({
		...counts,
		label: formatCountry(value),
		link: analytics.router.link(() => analytics.change({country: value})),
	}));
}

export function formatRows(analytics: Analytics, formats: CountResponse[]): Row[] {
	return formats.map(({value, ...counts}) => ({
		...counts,
		label: formatLabels[value as RequestedFormat],
		link: analytics.router.link(() => analytics.change({format: value})),
	}));
}

export const sumRequests = (rows: Pick<AudienceResponse, 'requests'>[]): number => rows.reduce((sum, row) => sum + row.requests, 0);

/** Null without a comparison. */
export function sumPrevious(rows: Pick<AudienceResponse, 'previous'>[]): number | null {
	return rows.reduce<number | null>((sum, {previous}) => sum === null || previous === null ? null : sum + previous, 0);
}
