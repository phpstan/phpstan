import type { PageData } from '../_tsx/eleventy';
import { LegalPage } from '../_tsx/LegalPage';

/** For the terms of sponsorships, written in Markdown. */
export function render(data: PageData & { breadcrumb: string; content: string }) {
	return <LegalPage data={data} parent={{ title: 'Sponsor PHPStan', href: '/sponsor' }} breadcrumb={data.breadcrumb}>
		{data.content as 'safe'}
	</LegalPage>;
}
