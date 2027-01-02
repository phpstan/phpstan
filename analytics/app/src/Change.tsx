import ko from '@tko/build.reference';
import {formatNumber} from './format.ts';

/** The difference from the compared period in percent. */
export function Change(requests: number, previous: number | null): JSX.Element | null {
	if (previous === null) {
		return null;
	}

	const title = `${formatNumber(previous)} before`;
	if (previous === 0) {
		return requests === 0
			? <span class="text-gray-500" title={title}>–</span>
			: <span class="text-green-700" title={title}>new</span>;
	}

	const percent = Math.round((requests - previous) / previous * 100);
	if (percent === 0) {
		return <span class="text-gray-500" title={title}>0%</span>;
	}

	return (
		<span class={`whitespace-nowrap ${percent > 0 ? 'text-green-700' : 'text-red-700'}`} title={title}>
			{percent > 0 ? '↑' : '↓'} {String(Math.abs(percent))}%
		</span>
	);
}
