import type { LayoutData } from '../_tsx/eleventy';
import { DocsPage } from '../_tsx/DocsPage';

export function render(data: LayoutData) {
	return <DocsPage data={data} script="/js/writing-php-code.ts">
		{data.content as 'safe'}
	</DocsPage>;
}
