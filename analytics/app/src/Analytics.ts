import ko from '@tko/build.reference';
import {ApiError, callApi} from './api.ts';
import type {Audience, Comparison, ReportQuery, ReportResponse} from './apiTypes.ts';
import {daysOf, defaultPreset, isPreset, type Days, type Preset} from './periods.ts';
import {Router, type RouteLocation} from './Router.ts';
import {buildQuery} from './routes.ts';

export type RouteName = 'overview' | 'bots' | 'bot';

/** Parameters of the address that narrow the report down. */
export const filterNames = ['audience', 'bot', 'page', 'referrer', 'country', 'format'] as const satisfies (keyof ReportQuery)[];

export type FilterName = typeof filterNames[number];

/** Values come from the address, so the API has to check them. */
type ReportParameters = Record<keyof ReportQuery, string | undefined>;

type QueryChange = Partial<Record<FilterName | 'period' | 'from' | 'to' | 'compare', string | undefined>>;

/** For how long going to the same report again does not ask the API. */
const FRESH_FOR = 60_000;

/** The state of the dashboard. What can be linked to is in the address, the rest is here. */
export class Analytics {
	readonly router = new Router<RouteName>([
		{name: 'overview', path: '/'},
		{name: 'bots', path: '/bots'},
		{name: 'bot', path: '/bots/:bot'},
	]);

	/** Stays until the next one is loaded. */
	readonly report = ko.observable<ReportResponse | null>(null);
	readonly isLoading = ko.observable(false);
	readonly error = ko.observable<string | null>(null);

	/** Audiences that the chart does not show. */
	readonly hidden = ko.observable<ReadonlySet<Audience>>(new Set<Audience>());

	readonly days = ko.pureComputed(() => daysIn(this.router.currentRoute().query));

	/** Null for a custom period. */
	readonly preset = ko.pureComputed(() => presetIn(this.router.currentRoute().query));

	readonly comparison = ko.pureComputed(() => this.router.currentRoute().query.compare as Comparison | undefined ?? 'previous_period');

	private readonly loaded = new Map<string, {report: ReportResponse; at: number}>();

	private request: AbortController | null = null;

	/** @param onSessionOver called when the API no longer knows this browser */
	constructor(private readonly onSessionOver: () => void) {
		this.router.currentRoute.subscribe(() => void this.load());
		void this.load();
	}

	/** The same route with a changed period, comparison or filter. */
	change(change: QueryChange): RouteLocation<RouteName> {
		const {name, params, query} = this.router.currentRoute();

		return {name: name ?? 'overview', params, query: {...query, ...change}};
	}

	/** Another route for the same period. These pages choose the audience and the bot themselves. */
	go(name: RouteName, params: Record<string, string> = {}): RouteLocation<RouteName> {
		return {name, params, query: {...this.router.currentRoute().query, audience: undefined, bot: undefined}};
	}

	toggle(audience: Audience): void {
		const hidden = new Set(this.hidden());
		if (!hidden.delete(audience)) {
			hidden.add(audience);
		}
		this.hidden(hidden);
	}

	async load(): Promise<void> {
		this.request?.abort();
		this.request = null;
		this.isLoading(false);
		this.error(null);
		if (this.router.currentRoute().name === null) {
			return;
		}

		const query = buildQuery(this.parameters());
		const known = this.loaded.get(query);
		if (known !== undefined) {
			// right away, so that the browser can restore the scroll position after going back
			this.report(known.report);
			if (Date.now() - known.at < FRESH_FOR) {
				return;
			}
		}

		const request = new AbortController();
		this.request = request;
		this.isLoading(true);
		try {
			const report = await callApi('GET /api/report', {query, signal: request.signal});
			this.loaded.set(query, {report, at: Date.now()});
			if (this.request === request) {
				this.report(report);
			}
		} catch (e) {
			if (e instanceof ApiError && e.status === 401) {
				this.onSessionOver();
			} else if (this.request === request) {
				this.error(e instanceof Error ? e.message : String(e));
			}
		} finally {
			if (this.request === request) {
				this.isLoading(false);
			}
		}
	}

	/** Only from the route. A computed may still have its old value when the route notifies load(). */
	private parameters(): ReportParameters {
		const {name, params, query} = this.router.currentRoute();

		return {
			...daysIn(query),
			compare: query.compare,
			audience: query.audience,
			bot: name === 'bot' ? params.bot : query.bot,
			page: query.page,
			referrer: query.referrer,
			country: query.country,
			format: query.format,
		};
	}
}

function presetIn({from, to, period = defaultPreset}: Record<string, string>): Preset | null {
	if (from !== undefined && to !== undefined) {
		return null;
	}

	return isPreset(period) ? period : defaultPreset;
}

function daysIn(query: Record<string, string>): Days {
	const preset = presetIn(query);

	return preset === null ? {from: query.from, to: query.to} : daysOf(preset, new Date());
}
