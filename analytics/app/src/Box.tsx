import ko from '@tko/build.reference';
import type {ReportResponse} from './apiTypes.ts';
import {Change} from './Change.tsx';
import type {ComponentAttributes} from './component.ts';
import {formatCompactNumber, formatNumber} from './format.ts';
import {sumRequests, type Row, type Tab} from './rows.ts';

interface BoxParams {
	report: ko.Subscribable<ReportResponse | null>;
	tabs: [Tab, ...Tab[]];
}

const COLLAPSED_ROWS = 8;

/** A list of what has the most requests, with tabs over it. */
export class Box extends ko.Component {
	static override readonly customElementName = 'x-box';

	private readonly tab: ko.Observable<Tab>;

	private readonly isExpanded = ko.observable(false);

	private readonly params: BoxParams;

	constructor({'ko-component': {params}}: ComponentAttributes<BoxParams>) {
		super();
		this.params = params;
		this.tab = ko.observable(params.tabs[0]);
	}

	get template(): JSX.Element {
		return (
			<section class="flex h-full flex-col rounded-xl border border-gray-200 bg-white p-4 shadow-xs sm:p-5">
				<div class="mb-3 flex gap-4 border-b border-gray-200">
					{this.params.tabs.map((tab) => (
						<button
							type="button"
							class={ko.pureComputed(() => `-mb-px cursor-pointer border-b-2 pb-2 text-sm font-semibold ${this.tab() === tab ? 'border-indigo-500 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-700'}`)}
							aria-pressed={ko.pureComputed(() => String(this.tab() === tab))}
							ko-click={() => {
								this.tab(tab);
								this.isExpanded(false);
							}}
						>
							{tab.label}
						</button>
					))}
				</div>
				{ko.pureComputed(() => {
					const report = this.params.report();

					return report === null ? null : this.rows(this.tab(), this.tab().rows(report));
				})}
			</section>
		);
	}

	private rows(tab: Tab, rows: Row[]): JSX.Element {
		if (rows.length === 0) {
			return <p class="py-8 text-center text-sm text-gray-500">Nothing in this period.</p>;
		}

		const shown = this.isExpanded() ? rows : rows.slice(0, COLLAPSED_ROWS);

		return (
			<div class="flex flex-1 flex-col">
				{RowList(tab.heading, shown, Math.max(...rows.map((row) => row.requests)))}
				{rows.length > COLLAPSED_ROWS
					? (
							<button type="button" class="mt-auto cursor-pointer pt-3 text-left text-sm font-medium text-indigo-600 hover:text-indigo-800" ko-click={() => this.isExpanded(!this.isExpanded())}>
								{this.isExpanded() ? 'Show less' : `Show all ${rows.length}`}
							</button>
						)
					: null}
			</div>
		);
	}
}

/** The bar behind a label compares its requests with the most requested row. */
export function RowList(heading: string, rows: Row[], max = Math.max(1, sumRequests(rows))): JSX.Element {
	return (
		<table class="w-full table-fixed self-start text-sm">
			<thead class="text-left text-xs text-gray-500">
				<tr>
					<th class="pb-1 font-medium">{heading}</th>
					<th class="w-18 pb-1 text-right font-medium">Requests</th>
					{rows[0]?.previous === null ? null : <th class="w-16 pb-1 text-right font-medium">Change</th>}
				</tr>
			</thead>
			<tbody>
				{rows.map((row) => (
					<tr class="group">
						<td class="py-0.5">
							<div class="relative flex h-8 items-center">
								<div class="absolute inset-y-0 left-0 rounded bg-gray-100 group-hover:bg-indigo-50" style={`width: ${row.requests / max * 100}%`} />
								<a class="relative flex min-w-0 items-center gap-2 px-2 text-gray-800 hover:text-indigo-700 hover:underline" title={row.label} {...row.link}>
									{row.color === undefined ? null : <span class={`size-2.5 shrink-0 rounded-xs ${row.color}`} />}
									<span class="truncate">{row.label}</span>
									{row.badge === undefined ? null : <span class="rounded bg-indigo-100 px-1 text-xs font-medium text-indigo-700">{row.badge}</span>}
								</a>
								{row.website === undefined ? null : WebsiteLink(row.website)}
							</div>
						</td>
						<td class="text-right font-medium tabular-nums" title={formatNumber(row.requests)}>{formatCompactNumber(row.requests)}</td>
						{row.previous === null ? null : <td class="text-right text-xs tabular-nums">{Change(row.requests, row.previous)}</td>}
					</tr>
				))}
			</tbody>
		</table>
	);
}

function WebsiteLink(address: string): JSX.Element {
	return (
		<a class="relative shrink-0 rounded p-1 text-gray-400 opacity-0 hover:text-gray-700 focus-visible:opacity-100 group-hover:opacity-100" href={address} target="_blank" rel="noopener" aria-label={`Open ${address}`}>
			<svg class="size-3.5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 5H5v10h10v-3M11 4h5v5m0-5-7 7" /></svg>
		</a>
	);
}
