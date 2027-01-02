import ko from '@tko/build.reference';
import type {Analytics} from './Analytics.ts';
import type {AudienceResponse, ReportResponse} from './apiTypes.ts';
import {aiAudiences, audienceTexts} from './audiences.ts';
import {Change} from './Change.tsx';
import {component} from './component.ts';
import {formatCompactNumber, formatNumber, formatPeriod, formatShare} from './format.ts';
import {sumPrevious, sumRequests} from './rows.ts';
import {TrafficChart} from './TrafficChart.tsx';

/** The totals, which turn their audience in the chart on and off, and the chart. */
export function Traffic(analytics: Analytics): JSX.Element {
	return (
		<section class="mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-xs sm:p-5">
			{ko.pureComputed(() => {
				const report = analytics.report();

				return report === null ? null : Totals(analytics, report);
			})}
			<div {...component(TrafficChart, {report: analytics.report, hidden: analytics.hidden})} />
			{ko.pureComputed(() => {
				const compared = analytics.report()?.comparedPeriod;

				return compared === null || compared === undefined
					? null
					: (
							<p class="mt-2 flex items-center gap-2 text-xs text-gray-500">
								<svg class="h-2 w-6 stroke-gray-700" viewBox="0 0 24 8" aria-hidden="true"><path stroke-width="1.5" stroke-dasharray="4 3" d="M0 4h24" /></svg>
								{`Total in ${formatPeriod(compared)}`}
							</p>
						);
			})}
		</section>
	);
}

function Totals(analytics: Analytics, report: ReportResponse): JSX.Element {
	const total = sumRequests(report.audiences);
	// a filter often leaves only one
	const audiences = report.audiences.filter((row) => row.requests > 0 || (row.previous ?? 0) > 0);

	return (
		<div class="mb-5">
			<div class="-mx-2 grid grid-cols-2 gap-1 sm:grid-cols-4 lg:grid-cols-7">
				<div class="px-2 py-1.5">
					<div class="text-sm text-gray-600">All requests</div>
					<div class="text-2xl font-semibold tabular-nums tracking-tight" title={formatNumber(total)}>{formatCompactNumber(total)}</div>
					<div class="text-xs">{Change(total, sumPrevious(report.audiences))}</div>
				</div>
				{audiences.length > 1 ? audiences.map((row) => AudienceTotal(analytics, row, total)) : null}
			</div>
			{audiences.length > 1 ? Ratio(analytics, audiences, total) : null}
		</div>
	);
}

function AudienceTotal(analytics: Analytics, {audience, requests, previous}: AudienceResponse, total: number): JSX.Element {
	const {label, description, background} = audienceTexts[audience];
	const isShown = ko.pureComputed(() => !analytics.hidden().has(audience));

	return (
		<button
			type="button"
			title={description}
			class={ko.pureComputed(() => `cursor-pointer rounded-lg px-2 py-1.5 text-left hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-indigo-500 ${isShown() ? '' : 'opacity-45'}`)}
			aria-pressed={ko.pureComputed(() => String(isShown()))}
			ko-click={() => analytics.toggle(audience)}
		>
			<span class="flex items-center gap-1.5 text-sm text-gray-600">
				<span class={`size-2.5 shrink-0 rounded-xs ${background}`} />
				<span class="truncate">{label}</span>
			</span>
			<span class="block text-2xl font-semibold tabular-nums tracking-tight" title={formatNumber(requests)}>{formatCompactNumber(requests)}</span>
			<span class="flex gap-2 text-xs"><span class="text-gray-500">{formatShare(requests, total)}</span>{Change(requests, previous)}</span>
		</button>
	);
}

/** How many of the requests are by bots. Each part of the bar filters by its audience. */
function Ratio(analytics: Analytics, audiences: AudienceResponse[], total: number): JSX.Element {
	const bots = sumRequests(audiences.filter((row) => row.audience !== 'people'));
	const ai = sumRequests(audiences.filter((row) => aiAudiences.includes(row.audience)));

	return (
		<div class="mt-4">
			<div class="flex h-3 gap-0.5 overflow-hidden rounded-full">
				{audiences.filter((row) => row.requests > 0).map(({audience, requests}) => (
					<a
						class={`min-w-1 hover:opacity-80 ${audienceTexts[audience].background}`}
						style={`flex-grow: ${requests}; flex-basis: 0`}
						title={`${audienceTexts[audience].label}: ${formatShare(requests, total)}`}
						aria-label={`Show only ${audienceTexts[audience].label}, ${formatShare(requests, total)} of requests`}
						{...analytics.router.link(() => analytics.change({audience}))}
					/>
				))}
			</div>
			<p class="mt-2 text-sm text-gray-600">
				<strong class="font-semibold text-gray-900">{formatShare(bots, total)}</strong> of requests come from bots, <strong class="font-semibold text-gray-900">{formatShare(ai, total)}</strong> from AI.
			</p>
		</div>
	);
}
