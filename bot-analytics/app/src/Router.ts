import ko from '@tko/build.reference';
import {buildPath, buildQuery, matchPath, type RouteRecord} from './routes.ts';

export interface Route<Name extends string> {
	/** Null when nothing is at the address. */
	name: Name | null;
	params: Record<string, string>;
	query: Record<string, string>;
}

export interface RouteLocation<Name extends string> {
	name: Name;
	params?: Record<string, string>;
	query?: Record<string, string | undefined>;
}

/**
 * Keeps the current route in an observable, like Vue Router. Everything that
 * depends on the address reads currentRoute, so the back and forward buttons
 * change the page in the same way as a link does.
 */
export class Router<Name extends string> {
	readonly currentRoute: ko.Observable<Route<Name>>;

	constructor(private readonly records: readonly RouteRecord<Name>[]) {
		this.currentRoute = ko.observable(this.read());
		window.addEventListener('popstate', () => this.currentRoute(this.read()));
	}

	/** The address of the location, for href. */
	resolve({name, params = {}, query = {}}: RouteLocation<Name>): string {
		const record = this.records.find((candidate) => candidate.name === name);
		if (record === undefined) {
			throw new Error(`There is no route "${name}".`);
		}

		return buildPath(record.path, params) + buildQuery(query);
	}

	/** Adds an entry to the history. */
	push(location: RouteLocation<Name>): void {
		const address = this.resolve(location);
		if (address === window.location.pathname + window.location.search) {
			return;
		}

		const isAnotherPage = address.split('?')[0] !== window.location.pathname;
		history.pushState(null, '', address);
		this.currentRoute(this.read());
		if (isAnotherPage) {
			window.scrollTo(0, 0);
		}
	}

	/** Attributes of a link, which stays an ordinary one for a new tab or a new window. */
	link(location: () => RouteLocation<Name>): {href: ko.PureComputed<string>; 'ko-click': (data: unknown, event: MouseEvent) => boolean} {
		return {
			href: ko.pureComputed(() => this.resolve(location())),
			'ko-click': (_, event) => {
				if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
					return true; // lets the browser follow it
				}

				this.push(location());
				return false;
			},
		};
	}

	private read(): Route<Name> {
		const match = matchPath(this.records, window.location.pathname);

		return {
			name: match?.name ?? null,
			params: match?.params ?? {},
			query: Object.fromEntries(new URLSearchParams(window.location.search)),
		};
	}
}
