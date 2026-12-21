import type { PageData } from '../_tsx/eleventy';
import { MerchLegalPage } from '../_tsx/MerchLegalPage';

/** For the legal pages of the merchandise sale written in Markdown. */
export function render(data: PageData & { breadcrumb: string; content: string }) {
	return <MerchLegalPage data={data} breadcrumb={data.breadcrumb}>
		{data.content as 'safe'}
	</MerchLegalPage>;
}
