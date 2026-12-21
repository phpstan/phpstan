import { BlogList } from '../_tsx/BlogList';
import type { SidebarPageData } from '../_tsx/eleventy';

export const data = {
	permalink: '/blog/releases.html',
	title: 'Releases',
};

export function render(data: SidebarPageData) {
	return <BlogList data={data} posts={data.collections.releases} />;
}
