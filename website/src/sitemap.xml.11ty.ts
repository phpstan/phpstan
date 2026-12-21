import { escapeHtml } from '@kitajs/html';
import type { GlobalData } from './_tsx/eleventy';
import { trimDotHtml } from './_tsx/format';

export const data = {
	permalink: '/sitemap.xml',
	sitemapIgnore: true,
};

export function render({ collections }: GlobalData) {
	const urls = collections.all
		.filter((page) => page.data.sitemapIgnore !== true)
		.map((page) => 'https://phpstan.org' + (page.filePathStem === '/index' ? '/' : trimDotHtml(page.url)));

	return `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
${urls.map((url) => `	<url>
		<loc>${escapeHtml(url)}</loc>
	</url>
`).join('')}</urlset>
`;
}
