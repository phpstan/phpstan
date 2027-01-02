// Generated from the classes in bot-analytics/api by its bin/generate-api-types. Do not edit.

export type Audience = 'people' | 'ai_agents' | 'ai_search' | 'ai_training' | 'other_bots' | 'scripts';

export interface AudienceResponse {
	audience: Audience;
	requests: number;
	previous: number | null;
	series: number[];
	previousSeries: number[] | null;
}

export type Bot = 'ChatGPT-User' | 'Claude-User' | 'Perplexity-User' | 'Google-Agent' | 'GoogleAgent-URLContext' | 'MistralAI-User' | 'meta-externalfetcher' | 'Amzn-User' | 'OAI-SearchBot' | 'Claude-SearchBot' | 'PerplexityBot' | 'GPTBot' | 'ClaudeBot' | 'CCBot' | 'meta-externalagent' | 'Amazonbot' | 'Bytespider' | 'Googlebot' | 'bingbot' | 'Applebot' | 'YandexBot' | 'AhrefsBot' | 'SemrushBot' | 'markdown-browser' | 'other-bots' | 'scripts';

export interface BotResponse {
	bot: Bot;
	label: string;
	operator: string | null;
	audience: Audience;
	requests: number;
	previous: number | null;
}

export type Comparison = 'previous_period' | 'previous_year' | 'none';

export interface CountResponse {
	value: string;
	requests: number;
	previous: number | null;
}

export type Interval = 'hour' | 'day' | 'week';

export interface PasskeyPayload {
	challenge: string;
	credential: string;
}

export interface PeriodResponse {
	start: string;
	end: string;
	intervalStarts: string[];
}

export interface RegistrationChallengeResponse {
	challenge: string;
	domain: string;
	user: string;
	algorithms: number[];
}

export interface ReportQuery {
	from: string;
	to: string;
	compare?: Comparison;
	audience?: Audience | null;
	bot?: Bot | null;
	page?: string | null;
	referrer?: string | null;
	country?: string | null;
	format?: RequestedFormat | null;
}

export interface ReportResponse {
	period: PeriodResponse;
	comparedPeriod: PeriodResponse | null;
	interval: Interval;
	audiences: AudienceResponse[];
	bots: BotResponse[];
	pages: CountResponse[];
	missingPages: CountResponse[];
	referrers: CountResponse[];
	countries: CountResponse[];
	formats: CountResponse[];
}

export type RequestedFormat = 'html' | 'markdown';

export interface SessionResponse {
	isSetUp: boolean;
	isSignedIn: boolean;
}

export interface SetupPayload {
	setupCode: string;
}

export interface SignInChallengeResponse {
	challenge: string;
	domain: string;
}

export interface AnalyticsApi {
	'DELETE /api/session': {query: undefined; request: undefined; response: undefined};
	'GET /api/report': {query: ReportQuery; request: undefined; response: ReportResponse};
	'GET /api/session': {query: undefined; request: undefined; response: SessionResponse};
	'POST /api/passkey': {query: undefined; request: PasskeyPayload; response: undefined};
	'POST /api/passkey/challenge': {query: undefined; request: SetupPayload; response: RegistrationChallengeResponse};
	'POST /api/session': {query: undefined; request: PasskeyPayload; response: undefined};
	'POST /api/session/challenge': {query: undefined; request: undefined; response: SignInChallengeResponse};
}
