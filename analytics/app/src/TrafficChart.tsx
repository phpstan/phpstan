import ko from '@tko/build.reference';
import type {Audience, AudienceResponse, ReportResponse} from './apiTypes.ts';
import {audienceTexts} from './audiences.ts';
import type {ComponentAttributes} from './component.ts';
import {formatCompactNumber, formatInterval, formatIntervalShort, formatNumber} from './format.ts';

interface TrafficChartParams {
	report: ko.Subscribable<ReportResponse | null>;
	hidden: ko.Subscribable<ReadonlySet<Audience>>;
}

/** From the bottom. Bots have a common base line, and people on top of them show their share. */
const stack: Audience[] = ['ai_agents', 'ai_search', 'ai_training', 'other_bots', 'scripts', 'people'];

const HEIGHT = 300;
const MARGIN = {top: 12, right: 4, bottom: 28, left: 44};

interface Layout {
	report: ReportResponse;
	/** Visible audiences in the order of the stack. */
	audiences: AudienceResponse[];
	width: number;
	count: number;
	slot: number;
	bar: number;
	ticks: number[];
	y: (value: number) => number;
	/** Sum of the visible audiences in each interval. */
	totals: number[];
	previousTotals: number[] | null;
}

/** Stacked columns of the audiences, with a dashed line of their sum in the compared period. */
export class TrafficChart extends ko.Component {
	static override readonly customElementName = 'x-traffic-chart';

	private readonly width = ko.observable(0);

	private readonly selected = ko.observable<number | null>(null);

	private readonly observer = new ResizeObserver(([entry]) => this.width(Math.floor(entry.contentRect.width)));

	private readonly layout = ko.pureComputed((): Layout | null => {
		const report = this.params.report();
		const width = this.width();
		if (report === null || width === 0) {
			return null;
		}

		const withRequests = stack
			.map((audience) => report.audiences.find((row) => row.audience === audience)!)
			.filter((row) => row.requests > 0 || (row.previous ?? 0) > 0);
		// the only one has no button that would show it again
		const audiences = withRequests.length === 1 ? withRequests : withRequests.filter((row) => !this.params.hidden().has(row.audience));
		const count = report.period.intervalStarts.length;
		const sum = (values: (row: AudienceResponse) => number[]): number[] => Array.from(
			{length: count},
			(_, i) => audiences.reduce((total, row) => total + (values(row)[i] ?? 0), 0),
		);
		const totals = sum((row) => row.series);
		const previousTotals = report.comparedPeriod === null ? null : sum((row) => row.previousSeries ?? []);

		const step = niceStep(Math.max(4, ...totals, ...previousTotals ?? []) / 4);
		const ticks = [0];
		while (ticks.at(-1)! < Math.max(...totals, ...previousTotals ?? [], 1)) {
			ticks.push(ticks.length * step);
		}
		const plotHeight = HEIGHT - MARGIN.top - MARGIN.bottom;
		const slot = (width - MARGIN.left - MARGIN.right) / Math.max(1, count);

		return {
			report,
			audiences,
			width,
			count,
			slot,
			bar: Math.max(1, Math.min(56, slot * 0.76)),
			ticks,
			y: (value) => MARGIN.top + plotHeight * (1 - value / ticks.at(-1)!),
			totals,
			previousTotals,
		};
	});

	private readonly params: TrafficChartParams;

	constructor({'ko-component': {params}}: ComponentAttributes<TrafficChartParams>) {
		super();
		this.params = params;
		this.subscribe(params.report, () => this.selected(null));
	}

	override dispose(): void {
		this.observer.disconnect();
		super.dispose();
	}

	koDescendantsComplete(node: Node): void {
		this.observer.observe(node as HTMLElement);
	}

	get template(): JSX.Element {
		return (
			<div class="relative" style={`height: ${HEIGHT}px`}>
				{ko.pureComputed(() => {
					const layout = this.layout();

					return layout === null ? null : this.chart(layout);
				})}
				{ko.pureComputed(() => {
					const layout = this.layout();
					const selected = this.selected();

					return layout === null || selected === null || selected >= layout.count ? null : Tooltip(layout, selected);
				})}
			</div>
		);
	}

	private chart(layout: Layout): JSX.Element {
		const {report, audiences, width, count, slot, bar, ticks, y, previousTotals} = layout;
		const center = (i: number): number => MARGIN.left + slot * (i + 0.5);
		const labelEvery = Math.max(1, Math.ceil(64 / slot));
		const base = Array.from({length: count}, () => 0);
		const columns = audiences.map(({audience, series}) => {
			const path = series.map((value, i) => {
				const [bottom, top] = [y(base[i]), y(base[i] + value)];
				base[i] += value;
				// a gap of the background between two audiences
				const height = Math.max(0, bottom - top - (bottom - top > 3 ? 1 : 0));

				return value === 0 ? '' : `M${round(center(i) - bar / 2)},${round(top)}h${round(bar)}v${round(height)}h${round(-bar)}z`;
			}).join('');

			return <path class={audienceTexts[audience].fill} d={path} />;
		});

		return (
			<svg
				width={width}
				height={HEIGHT}
				viewBox={`0 0 ${width} ${HEIGHT}`}
				class="block touch-pan-y overflow-visible select-none text-xs tabular-nums focus:outline-none focus-visible:outline-2 focus-visible:outline-indigo-500"
				role="img"
				tabindex={0}
				aria-label={`Requests by ${report.interval}. Use the arrow keys to go through them.`}
				ko-event={{
					pointermove: (_, event) => this.select(layout, event),
					pointerdown: (_, event) => this.select(layout, event),
					pointerleave: () => this.selected(null),
					blur: () => this.selected(null),
					keydown: (_, event) => this.onKeyDown(layout, event),
				}}
			>
				<g class="fill-gray-500">
					{ticks.map((tick) => (
						<g>
							<path class="stroke-gray-200" d={`M${MARGIN.left},${Math.round(y(tick)) + 0.5}H${width - MARGIN.right}`} />
							<text x={MARGIN.left - 8} y={y(tick) + 4} text-anchor="end">{formatCompactNumber(tick)}</text>
						</g>
					))}
					{report.period.intervalStarts.map((start, i) => i % labelEvery === 0
						? <text x={center(i)} y={HEIGHT - 8} text-anchor="middle">{formatIntervalShort(start, report.interval)}</text>
						: null)}
				</g>
				<rect
					class="fill-gray-500"
					fill-opacity="0.12"
					y={MARGIN.top}
					width={slot}
					height={HEIGHT - MARGIN.top - MARGIN.bottom}
					ko-attr={{
						x: ko.pureComputed(() => MARGIN.left + slot * (this.selected() ?? 0)),
						visibility: ko.pureComputed(() => this.selected() === null ? 'hidden' : 'visible'),
					}}
				/>
				{columns}
				{previousTotals === null || count < 2
					? null
					: <path class="stroke-gray-700" fill="none" stroke-width="1.5" stroke-dasharray="4 3" stroke-linejoin="round" d={previousTotals.map((value, i) => `${i === 0 ? 'M' : 'L'}${round(center(i))},${round(y(value))}`).join('')} />}
			</svg>
		);
	}

	private select({slot, count}: Layout, event: PointerEvent): boolean {
		const position = event.clientX - (event.currentTarget as Element).getBoundingClientRect().left - MARGIN.left;
		const index = Math.floor(position / slot);
		this.selected(index >= 0 && index < count ? index : null);

		return true;
	}

	private onKeyDown({count}: Layout, event: KeyboardEvent): boolean {
		const selected = this.selected();
		if (event.key === 'ArrowLeft') {
			this.selected(Math.max(0, (selected ?? count) - 1));
		} else if (event.key === 'ArrowRight') {
			this.selected(Math.min(count - 1, (selected ?? -1) + 1));
		} else {
			return true;
		}

		return false;
	}
}

function Tooltip({report, audiences, width, slot, totals, previousTotals}: Layout, index: number): JSX.Element {
	const isOnRight = index * slot > width / 2;
	const center = MARGIN.left + slot * (index + 0.5);
	const position = isOnRight ? `right: ${width - center + slot / 2 + 8}px` : `left: ${center + slot / 2 + 8}px`;
	const previousStart = report.comparedPeriod?.intervalStarts[index];

	return (
		<div class="pointer-events-none absolute top-3 z-10 w-max rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm shadow-lg" style={position}>
			<div class="mb-1 font-semibold">{formatInterval(report.period.intervalStarts[index], report.interval, report.period)}</div>
			{[...audiences].reverse().map(({audience, series}) => (
				<div class="flex items-center gap-2">
					<span class={`size-2.5 rounded-xs ${audienceTexts[audience].background}`} />
					<span class="mr-4 text-gray-600">{audienceTexts[audience].label}</span>
					<span class="ml-auto font-medium tabular-nums">{formatNumber(series[index])}</span>
				</div>
			))}
			<div class="mt-1 flex gap-4 border-t border-gray-200 pt-1 font-semibold">
				<span>Total</span>
				<span class="ml-auto tabular-nums">{formatNumber(totals[index])}</span>
			</div>
			{previousTotals === null || previousStart === undefined || report.comparedPeriod === null
				? null
				: (
						<div class="flex gap-4 text-xs text-gray-500">
							<span>{formatInterval(previousStart, report.interval, report.comparedPeriod)}</span>
							<span class="ml-auto tabular-nums">{formatNumber(previousTotals[index])}</span>
						</div>
					)}
		</div>
	);
}

/** The nearest higher 1, 2 or 5 times a power of ten. */
function niceStep(rough: number): number {
	const magnitude = 10 ** Math.floor(Math.log10(rough));

	return ([1, 2, 5].find((multiplier) => multiplier * magnitude >= rough) ?? 10) * magnitude;
}

const round = (value: number): number => Math.round(value * 10) / 10;
