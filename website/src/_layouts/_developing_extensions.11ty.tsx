import type { LayoutData } from '../_tsx/eleventy';
import { Sidebar } from '../_tsx/Sidebar';

export function render(data: LayoutData) {
	return <Sidebar data={data} script="/js/developing-extensions.ts">
		{data.content as 'safe'}
	</Sidebar>;
}
