import ko from '@tko/build.reference';
import type {Analytics} from './Analytics.ts';
import type {BotResponse, ReportResponse} from './apiTypes.ts';
import {audienceTexts} from './audiences.ts';
import {Box, RowList} from './Box.tsx';
import {Change} from './Change.tsx';
import {component} from './component.ts';
import {formatCompactNumber, formatNumber, formatShare} from './format.ts';
import {countryRows, formatRows, pageRows, referrerRows, sumRequests, type Row, type Tab} from './rows.ts';
import {Toolbar} from './Toolbar.tsx';
import {Traffic} from './Traffic.tsx';

export function OverviewPage(analytics: Analytics): JSX.Element {
	return (
		<div>
			{Toolbar(analytics)}
			{Traffic(analytics)}
			{Boxes(analytics, [
				[{label: 'Bots', heading: 'Bot', rows: (report) => report.bots.map((bot) => botRow(analytics, bot))}],
				pageTabs(analytics),
				[{label: 'Referrers', heading: 'Where people come from', rows: (report) => referrerRows(analytics, report.referrers)}],
				visitorTabs(analytics),
			])}
		</div>
	);
}

/** Everything about one bot. */
export function BotPage(analytics: Analytics): JSX.Element {
	return (
		<div>
			<a class="text-sm text-gray-500 hover:text-gray-900" {...analytics.router.link(() => analytics.go('bots'))}>← All bots</a>
			<h1 class="mt-1 text-2xl font-semibold tracking-tight">
				{ko.pureComputed(() => shownBot(analytics)?.label ?? analytics.router.currentRoute().params.bot)}
			</h1>
			<p class="mb-4 mt-1 min-h-6 text-gray-600">
				{ko.pureComputed(() => {
					const bot = shownBot(analytics);
					if (bot === undefined) {
						return '';
					}

					const {label, description} = audienceTexts[bot.audience];

					return `${bot.operator === null ? '' : `${bot.operator} · `}${label}: ${description[0].toLowerCase()}${description.slice(1)}`;
				})}
			</p>
			{Toolbar(analytics)}
			{Traffic(analytics)}
			{Boxes(analytics, [pageTabs(analytics), visitorTabs(analytics)])}
		</div>
	);
}

/** All bots, by what they come for. */
export function BotsPage(analytics: Analytics): JSX.Element {
	return (
		<div>
			{Toolbar(analytics)}
			{ko.pureComputed(() => {
				const report = analytics.report();

				return report === null ? null : <div class="space-y-4">{BotGroups(analytics, report)}</div>;
			})}
		</div>
	);
}

function BotGroups(analytics: Analytics, report: ReportResponse): JSX.Element[] {
	const total = sumRequests(report.audiences);

	return report.audiences.filter(({audience}) => audience !== 'people').map(({audience, requests, previous}) => {
		const {label, description, background} = audienceTexts[audience];
		const bots = report.bots.filter((bot) => bot.audience === audience);

		return (
			<section class="grid gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-xs sm:p-5 md:grid-cols-[16rem_1fr] md:gap-8">
				<div>
					<h2 class="flex items-center gap-2 font-semibold"><span class={`size-3 rounded-xs ${background}`} />{label}</h2>
					<p class="mt-1 text-sm text-gray-600">{description}</p>
					<p class="mt-3 text-2xl font-semibold tabular-nums tracking-tight" title={formatNumber(requests)}>{formatCompactNumber(requests)}</p>
					<p class="flex gap-2 text-xs"><span class="text-gray-500">{formatShare(requests, total)} of all requests</span>{Change(requests, previous)}</p>
				</div>
				{bots.length === 0
					? <p class="self-center text-sm text-gray-500">Nothing in this period.</p>
					: RowList('Bot', bots.map((bot) => ({...botRow(analytics, bot), color: undefined, badge: bot.operator ?? undefined})))}
			</section>
		);
	});
}

function Boxes(analytics: Analytics, boxes: [Tab, ...Tab[]][]): JSX.Element {
	return (
		<div class="grid gap-4 md:grid-cols-2">
			{boxes.map((tabs) => <div class="min-w-0" {...component(Box, {report: analytics.report, tabs})} />)}
		</div>
	);
}

function pageTabs(analytics: Analytics): [Tab, ...Tab[]] {
	return [
		{label: 'Pages', heading: 'Page', rows: (report) => pageRows(analytics, report.pages)},
		{label: 'Not found', heading: 'Address answered with 404', rows: (report) => pageRows(analytics, report.missingPages)},
	];
}

function visitorTabs(analytics: Analytics): [Tab, ...Tab[]] {
	return [
		{label: 'Countries', heading: 'Country of the IP address', rows: (report) => countryRows(analytics, report.countries)},
		{label: 'Format', heading: 'Asked for', rows: (report) => formatRows(analytics, report.formats)},
	];
}

function botRow(analytics: Analytics, {bot, label, audience, requests, previous}: BotResponse): Row {
	return {
		label,
		color: audienceTexts[audience].background,
		link: analytics.router.link(() => analytics.go('bot', {bot})),
		requests,
		previous,
	};
}

/** Undefined until its report is loaded, or when it has not come. */
function shownBot(analytics: Analytics): BotResponse | undefined {
	return analytics.report()?.bots.find(({bot}) => bot === analytics.router.currentRoute().params.bot);
}
