import type {AnalyticsApi} from './apiTypes.ts';

export class ApiError extends Error {
	constructor(readonly status: number, message: string) {
		super(message);
	}
}

interface Options<Endpoint extends keyof AnalyticsApi> {
	/** Starts with a question mark. */
	query?: string;
	body?: AnalyticsApi[Endpoint]['request'];
	signal?: AbortSignal;
}

/** Calls an endpoint such as GET /api/report. */
export async function callApi<Endpoint extends keyof AnalyticsApi>(
	endpoint: Endpoint,
	{query = '', body, signal}: Options<Endpoint> = {},
): Promise<AnalyticsApi[Endpoint]['response']> {
	const [method, path] = endpoint.split(' ');
	const response = await fetch(path + query, {
		method,
		signal,
		headers: {Accept: 'application/json', ...(body === undefined ? {} : {'Content-Type': 'application/json'})},
		body: body === undefined ? undefined : JSON.stringify(body),
	});
	if (!response.ok) {
		const problem = await response.json().catch(() => ({})) as {detail?: string};
		throw new ApiError(response.status, problem.detail ?? `The API answered with ${response.status}.`);
	}

	return (response.status === 204 ? undefined : await response.json()) as AnalyticsApi[Endpoint]['response'];
}
