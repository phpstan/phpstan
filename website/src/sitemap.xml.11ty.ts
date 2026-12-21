import { SitemapStream, streamToPromise } from 'sitemap';
import type { GlobalData } from './_tsx/eleventy';
import { trimDotHtml } from './_tsx/format';

export const data = {
	permalink: '/sitemap.xml',
	sitemapIgnore: true,
};

export async function render({ collections }: GlobalData) {
	const sitemap = new SitemapStream({
		hostname: 'https://phpstan.org',
		xmlns: { news: false, xhtml: false, image: false, video: false },
	});
	for (const page of collections.all.filter((page) => page.data.sitemapIgnore !== true)) {
		sitemap.write({ url: page.filePathStem === '/index' ? '/' : trimDotHtml(page.url) });
	}
	sitemap.end();

	return (await streamToPromise(sitemap)).toString();
}
