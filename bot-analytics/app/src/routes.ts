/** The part of the router that does not touch the browser. */

export interface RouteRecord<Name extends string = string> {
	name: Name;
	/** Such as /bots/:bot */
	path: string;
}

export interface RouteMatch<Name extends string = string> {
	name: Name;
	params: Record<string, string>;
}

/** Null when no record has the path. */
export function matchPath<Name extends string>(records: readonly RouteRecord<Name>[], path: string): RouteMatch<Name> | null {
	const segments = path.split('/');
	for (const {name, path: pattern} of records) {
		const parts = pattern.split('/');
		if (parts.length !== segments.length) {
			continue;
		}

		const params: Record<string, string> = {};
		const matches = parts.every((part, i) => {
			if (!part.startsWith(':')) {
				return part === segments[i];
			}

			params[part.slice(1)] = decode(segments[i]);
			return segments[i] !== '';
		});
		if (matches) {
			return {name, params};
		}
	}

	return null;
}

export function buildPath(pattern: string, params: Record<string, string>): string {
	return pattern.replace(/:(\w+)/g, (_, name: string) => {
		if (!(name in params)) {
			throw new Error(`The path ${pattern} needs the parameter "${name}".`);
		}

		return encodeURIComponent(params[name]);
	});
}

/** Parameters set to undefined are left out. An empty string stays, because it means something else. */
export function buildQuery(query: Record<string, string | undefined>): string {
	const search = new URLSearchParams(
		Object.entries(query).filter((entry): entry is [string, string] => entry[1] !== undefined),
	).toString();

	return search === '' ? '' : `?${search}`;
}

/** Somebody may edit the address into an invalid one. */
function decode(segment: string): string {
	try {
		return decodeURIComponent(segment);
	} catch {
		return segment;
	}
}
