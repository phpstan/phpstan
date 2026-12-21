import { BlogList } from '../_tsx/BlogList';
import type { SidebarPageData } from '../_tsx/eleventy';

export const data = {
	permalink: '/blog/guides.html',
	title: 'Guides',
};

export function render(data: SidebarPageData) {
	return <BlogList data={data} posts={data.collections.guides} />;
}
