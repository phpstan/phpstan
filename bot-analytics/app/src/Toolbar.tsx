import ko from '@tko/build.reference';
import {filterNames, type Analytics, type FilterName} from './Analytics.ts';
import type {Audience, Comparison} from './apiTypes.ts';
import {audienceTexts} from './audiences.ts';
import {component} from './component.ts';
import {Dropdown} from './Dropdown.tsx';
import {formatCountry, formatDays} from './format.ts';
import {presets, type Preset} from './periods.ts';
import {formatLabels, referrerLabel} from './rows.ts';

const comparisons: Record<Comparison, string> = {
	previous_period: 'Previous period',
	previous_year: 'Previous year',
	none: 'No comparison',
};

/** Filters on the left, the period and the comparison on the right. */
export function Toolbar(analytics: Analytics): JSX.Element {
	return (
		<div class="relative mb-4 flex flex-wrap items-center gap-2">
			<div class="flex min-w-0 flex-1 basis-full flex-wrap items-center gap-2 sm:basis-0">
				{ko.pureComputed(() => filterNames.map((name) => FilterChip(analytics, name)).filter((chip) => chip !== null))}
			</div>
			<div {...component(Dropdown, {
				title: 'Compare with',
				label: ko.pureComputed(() => analytics.comparison() === 'none' ? 'No comparison' : `vs. ${comparisons[analytics.comparison()]?.toLowerCase()}`),
				content: (close) => (
					<div>
						{Object.entries(comparisons).map(([comparison, label]) => Option(
							analytics,
							label,
							() => analytics.comparison() === comparison,
							{compare: comparison === 'previous_period' ? undefined : comparison},
							close,
						))}
					</div>
				),
			})}
			/>
			<div {...component(Dropdown, {
				title: 'Period',
				label: ko.pureComputed(() => {
					const preset = analytics.preset();
					const {from, to} = analytics.days();

					return preset === null ? customPeriodLabel(from, to) : presets[preset];
				}),
				content: (close) => PeriodOptions(analytics, close),
			})}
			/>
		</div>
	);
}

function PeriodOptions(analytics: Analytics, close: () => void): JSX.Element {
	const from = ko.observable(analytics.days().from);
	const to = ko.observable(analytics.days().to);
	const fieldClass = 'w-full rounded-md border-gray-300 bg-white px-2 py-1 text-sm text-gray-900';

	return (
		<div>
			{(Object.entries(presets) as [Preset, string][]).map(([preset, label]) => Option(
				analytics,
				label,
				() => analytics.preset() === preset,
				{period: preset === '30d' ? undefined : preset, from: undefined, to: undefined},
				close,
			))}
			<form
				class="mt-1 border-t border-gray-200 p-2"
				ko-submit={() => {
					// either order is fine
					const [first, last] = [from(), to()].sort();
					analytics.router.push(analytics.change({from: first, to: last, period: undefined}));
					close();
				}}
			>
				<div class="mb-2 text-xs font-medium text-gray-500">Custom period (UTC)</div>
				<label class="mb-2 flex items-center gap-2 text-sm text-gray-600"><span class="w-10">From</span><input type="date" required="" class={fieldClass} ko-value={from} /></label>
				<label class="mb-2 flex items-center gap-2 text-sm text-gray-600"><span class="w-10">To</span><input type="date" required="" class={fieldClass} ko-value={to} /></label>
				<button type="submit" class="w-full cursor-pointer rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Show</button>
			</form>
		</div>
	);
}

function Option(analytics: Analytics, label: string, isSelected: () => boolean, change: Parameters<Analytics['change']>[0], close: () => void): JSX.Element {
	const link = analytics.router.link(() => analytics.change(change));

	return (
		<a
			href={link.href}
			class={ko.pureComputed(() => `block rounded-md px-3 py-1.5 text-sm hover:bg-gray-100 ${isSelected() ? 'font-semibold text-indigo-600' : 'text-gray-700'}`)}
			aria-current={ko.pureComputed(() => isSelected() ? 'true' : undefined)}
			ko-click={(data, event) => {
				const followedByBrowser = link['ko-click'](data, event);
				close();

				return followedByBrowser;
			}}
		>
			{label}
		</a>
	);
}

function FilterChip(analytics: Analytics, name: FilterName): JSX.Element | null {
	const value = analytics.router.currentRoute().query[name];
	if (value === undefined) {
		return null;
	}

	const [title, label] = filterText(name, value);

	return (
		<span class="flex h-9 max-w-full items-center gap-1 rounded-lg bg-indigo-50 pl-3 pr-1 text-sm text-indigo-700">
			<span class="truncate">{title}: <strong class="font-semibold">{label}</strong></span>
			<a
				class="rounded p-1 hover:bg-indigo-100"
				aria-label={`Remove the filter ${title}: ${label}`}
				{...analytics.router.link(() => analytics.change({[name]: undefined}))}
			>
				<svg class="size-4" viewBox="0 0 20 20" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" d="m6 6 8 8m0-8-8 8" /></svg>
			</a>
		</span>
	);
}

/** The address may hold a value that nobody knows. */
function filterText(name: FilterName, value: string): [string, string] {
	switch (name) {
		case 'audience':
			return ['Who', audienceTexts[value as Audience]?.label ?? value];
		case 'bot':
			return ['Bot', value];
		case 'page':
			return ['Page', value];
		case 'referrer':
			return ['Referrer', referrerLabel(value)];
		case 'country':
			return ['Country', /^[A-Z]{2}$/.test(value) ? formatCountry(value) : value];
		case 'format':
			return ['Asked for', formatLabels[value as keyof typeof formatLabels] ?? value];
	}
}

function customPeriodLabel(from: string, to: string): string {
	const [first, last] = [new Date(from), new Date(to)];

	return isNaN(first.getTime()) || isNaN(last.getTime()) || first > last ? 'Custom period' : formatDays(first, last);
}
