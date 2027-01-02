/** What the User-Agent of each bot contains. bot-analytics/api/src/Traffic/Bot.php has the same names. */
const bots = {
	// fetch a page because their user has just asked about something
	ai_agents: [
		'ChatGPT-User',
		'Claude-User',
		'Perplexity-User',
		'GoogleAgent-URLContext',
		'Google-Agent',
		'MistralAI-User',
		'meta-externalfetcher',
		'Amzn-User',
	],
	// index pages for the answers of AI assistants
	ai_search: ['OAI-SearchBot', 'Claude-SearchBot', 'PerplexityBot'],
	// collect pages to train models on
	ai_training: ['GPTBot', 'ClaudeBot', 'CCBot', 'meta-externalagent', 'Amazonbot', 'Bytespider'],
	other_bots: ['Googlebot', 'bingbot', 'Applebot', 'YandexBot', 'AhrefsBot', 'SemrushBot'],
};

const audiences = Object.entries(bots)
	.map(([audience, names]) => `WHEN regexp_like(user_agent, '(?i)${names.join('|')}') THEN '${audience}'`)
	.join('\n\t\t\t');

// In the same order as the audiences, so that a User-Agent with two names gets a bot of its audience.
const botNames = Object.values(bots)
	.flat()
	.map((name) => `WHEN regexp_like(user_agent, '(?i)${name}') THEN '${name}'`)
	.join('\n\t\t\t');

// Starts every query: the requests for pages in the last days, with who made them.
// Assets, redirects, robots.txt and feeds are left out. The path is the one before the
// rewrites of the edge function; cs-uri-stem is only a fallback, because AWS does not
// document which of the two it holds.
function pageRequests(days: number): string {
	return `WITH decoded AS (
	SELECT
		"date",
		"time",
		c_ip,
		c_country,
		asn,
		sc_status,
		cs_method,
		cs_uri_stem,
		cs_uri_query,
		coalesce(try(url_decode(cs_user_agent)), cs_user_agent) AS user_agent,
		url_extract_host(try(url_decode(cs_referer))) AS referrer,
		try(json_parse(url_decode(viewer_request_log_data))) AS headers
	FROM phpstan_org.access_logs
	WHERE day >= date_format(current_date - INTERVAL '${days}' DAY, '%Y/%m/%d')
), requests AS (
	SELECT
		*,
		regexp_replace(coalesce(json_extract_scalar(headers, '$.uri'), cs_uri_stem), '^/r/.*$', '/r/*') AS page,
		coalesce(json_extract_scalar(headers, '$.accept'), '') LIKE '%text/markdown%' AS wants_markdown,
		json_extract_scalar(headers, '$["sec-fetch-mode"]') IS NOT NULL AS has_browser_headers
	FROM decoded
	WHERE cs_method = 'GET' AND sc_status >= 200 AND (sc_status < 300 OR sc_status = 304 OR sc_status >= 400)
), page_requests AS (
	SELECT
		*,
		CASE
			${audiences}
			-- OpenCode and Cursor; browsers don't ask for Markdown
			WHEN wants_markdown THEN 'ai_agents'
			WHEN regexp_like(user_agent, '(?i)bot|crawl|spider|slurp') THEN 'other_bots'
			WHEN has_browser_headers AND user_agent LIKE 'Mozilla/%' THEN 'people'
			ELSE 'scripts'
		END AS audience,
		CASE
			${botNames}
			WHEN wants_markdown THEN 'markdown-browser'
		END AS bot
	FROM requests
	WHERE NOT regexp_like(page, '(?i)^/robots\\.txt$|\\.(avif|css|gif|ico|jpe?g|js|json|map|mp4|pdf|png|svg|wasm|webmanifest|webp|woff2?|xml)$')
)
`;
}

/**
 * Counts the requests of yesterday and today again and saves them in phpstan_org.page_requests,
 * which the dashboard in bot-analytics/ reads. Logs may come hours late, so a count that is already
 * there is replaced. Older days stay as they are, also after their logs are deleted.
 *
 * A file may hold requests from the end of the previous day. Without the condition on "date",
 * the few from the day before yesterday would replace the whole count of their hour.
 */
export const updatePageRequests = `MERGE INTO phpstan_org.page_requests AS saved
USING (
	${pageRequests(1)}	SELECT
		date_add('hour', CAST(substr("time", 1, 2) AS integer), CAST("date" AS timestamp(6))) AS hour,
		audience,
		CASE audience
			WHEN 'people' THEN ''
			WHEN 'scripts' THEN 'scripts'
			ELSE coalesce(bot, 'other-bots')
		END AS bot,
		page,
		sc_status = 404 AS not_found,
		-- a host without a dot is made up or local
		IF(referrer LIKE '%.%', referrer, '') AS referrer,
		coalesce(c_country, '') AS country,
		IF(wants_markdown, 'markdown', 'html') AS format,
		count(*) AS requests
	FROM page_requests
	WHERE "date" >= current_date - INTERVAL '1' DAY
	GROUP BY 1, 2, 3, 4, 5, 6, 7, 8
) AS counted
ON saved.hour = counted.hour
	AND saved.audience = counted.audience
	AND saved.bot = counted.bot
	AND saved.page = counted.page
	AND saved.not_found = counted.not_found
	AND saved.referrer = counted.referrer
	AND saved.country = counted.country
	AND saved.format = counted.format
WHEN MATCHED AND saved.requests <> counted.requests THEN UPDATE SET requests = counted.requests
WHEN NOT MATCHED THEN INSERT (hour, audience, bot, page, not_found, referrer, country, format, requests)
	VALUES (counted.hour, counted.audience, counted.bot, counted.page, counted.not_found, counted.referrer, counted.country, counted.format, counted.requests)`;

interface Query {
	readonly name: string;
	readonly description: string;
	readonly sql: string;
}

/** Saved queries over the access logs, offered by the Athena console. */
export const accessLogsQueries: Query[] = [
	{
		name: 'What each client sends',
		description: 'Which parts of a request tell clients apart: referrers, headers, networks and status codes of each bot in the last 30 days. Without IP addresses.',
		sql: `${pageRequests(30)}SELECT
	audience,
	coalesce(bot, '') AS bot,
	count(*) AS requests,
	count(DISTINCT user_agent) AS user_agents,
	max_by(user_agent, length(user_agent)) AS longest_user_agent,
	count(DISTINCT page) AS pages,
	count(DISTINCT c_ip) AS ip_addresses,
	count(DISTINCT asn) AS networks,
	map_entries(approx_most_frequent(20, asn, 1000)) AS top_networks,
	count_if(referrer <> '') AS with_referrer,
	count_if(regexp_like(referrer, '(^|\\.)phpstan\\.(org|com|dev)$')) AS from_own_websites,
	map_entries(approx_most_frequent(20, NULLIF(referrer, ''), 1000)) AS top_referrers,
	count_if(cs_uri_query <> '-') AS with_query_string,
	map_entries(histogram(sc_status)) AS requests_by_status,
	map_entries(histogram(json_extract_scalar(headers, '$["sec-fetch-mode"]'))) AS requests_by_sec_fetch_mode,
	map_entries(histogram(json_extract_scalar(headers, '$["signature-agent"]'))) AS requests_by_signature_agent,
	map_entries(approx_most_frequent(20, json_extract_scalar(headers, '$.accept'), 1000)) AS top_accepts,
	map_entries(histogram(c_country)) AS requests_by_country,
	map_entries(histogram(substr("time", 1, 2))) AS requests_by_hour
FROM page_requests
GROUP BY audience, bot
ORDER BY audience, requests DESC`,
	},
	{
		name: 'Audiences by day',
		description: 'People, AI agents, AI search, AI training, other bots and unknown scripts in the last 30 days.',
		sql: `${pageRequests(30)}SELECT
	"date",
	count(*) AS requests,
	count_if(audience = 'people') AS people,
	count_if(audience = 'ai_agents') AS ai_agents,
	count_if(audience = 'ai_search') AS ai_search,
	count_if(audience = 'ai_training') AS ai_training,
	count_if(audience = 'other_bots') AS other_bots,
	count_if(audience = 'scripts') AS scripts,
	round(100e0 * count_if(audience IN ('ai_agents', 'ai_search', 'ai_training')) / count(*), 1) AS ai_percent
FROM page_requests
GROUP BY "date"
ORDER BY "date" DESC`,
	},
	{
		name: 'AI agents by day',
		description: 'Which AI agents, search indexers and training crawlers came in the last 30 days.',
		sql: `${pageRequests(30)}SELECT
	"date",
	audience,
	bot,
	count(*) AS requests,
	count(DISTINCT c_ip) AS ip_addresses,
	count_if(wants_markdown) AS asked_for_markdown,
	count_if(sc_status = 404) AS not_found
FROM page_requests
WHERE audience IN ('ai_agents', 'ai_search', 'ai_training')
GROUP BY "date", audience, bot
ORDER BY "date" DESC, requests DESC`,
	},
	{
		name: 'Pages read by AI agents',
		description: 'What the agents of our users looked up in the last 30 days. Without indexing and training.',
		sql: `${pageRequests(30)}SELECT
	page,
	count(*) AS requests,
	count(DISTINCT bot) AS agents,
	count(DISTINCT c_ip) AS ip_addresses
FROM page_requests
WHERE audience = 'ai_agents' AND sc_status <> 404
GROUP BY page
ORDER BY requests DESC
LIMIT 200`,
	},
	{
		name: 'Pages AI agents did not find',
		description: 'Addresses that agents made up or remember from old versions of the website. Candidates for redirects.',
		sql: `${pageRequests(30)}SELECT
	page,
	count(*) AS requests,
	array_join(array_sort(array_agg(DISTINCT bot)), ', ') AS agents
FROM page_requests
WHERE audience IN ('ai_agents', 'ai_search') AND sc_status = 404
GROUP BY page
ORDER BY requests DESC
LIMIT 200`,
	},
	{
		name: 'Agents posing as a browser',
		description: 'Clients that ask for Markdown but do not say who they are, by User-Agent.',
		sql: `${pageRequests(30)}SELECT
	user_agent,
	count(*) AS requests,
	count(DISTINCT c_ip) AS ip_addresses,
	count(DISTINCT page) AS pages
FROM page_requests
WHERE bot = 'markdown-browser'
GROUP BY user_agent
ORDER BY requests DESC
LIMIT 200`,
	},
	{
		name: 'Unrecognized clients',
		description: 'User-Agents that no rule names. Look here for new bots to add to the list.',
		sql: `${pageRequests(30)}SELECT
	audience,
	user_agent,
	count(*) AS requests,
	count(DISTINCT c_ip) AS ip_addresses
FROM page_requests
WHERE audience IN ('scripts', 'other_bots') AND bot IS NULL
GROUP BY audience, user_agent
ORDER BY requests DESC
LIMIT 200`,
	},
	{
		name: 'People sent by AI assistants',
		description: 'Visits of people who followed a link in an answer of an AI assistant, in the last 30 days.',
		sql: `${pageRequests(30)}SELECT
	referrer,
	page,
	count(*) AS requests
FROM page_requests
WHERE audience = 'people'
	AND regexp_like(referrer, '(^|\\.)(chatgpt\\.com|claude\\.ai|perplexity\\.ai|gemini\\.google\\.com|copilot\\.microsoft\\.com|chat\\.mistral\\.ai)$')
GROUP BY referrer, page
ORDER BY requests DESC
LIMIT 200`,
	},
];
