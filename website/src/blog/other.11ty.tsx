import { BlogList } from '../_tsx/BlogList';
import type { SidebarPageData } from '../_tsx/eleventy';

export const data = {
	permalink: '/blog/other.html',
	title: 'Other',
};

export function render(data: SidebarPageData) {
	return <BlogList data={data} posts={data.collections.other} />;
}
