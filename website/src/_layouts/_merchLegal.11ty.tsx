import type { PageData } from '../_tsx/eleventy';
import { LegalPage } from '../_tsx/LegalPage';

/** For the legal pages of the merchandise sale written in Markdown. */
export function render(data: PageData & { breadcrumb: string; content: string }) {
	return <LegalPage data={data} parent={{ title: 'Merchandise Sale', href: '/merch' }} breadcrumb={data.breadcrumb}>
		{data.content as 'safe'}
	</LegalPage>;
}
