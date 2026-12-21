import type { CollectionItem, SidebarPageData } from './eleventy';
import { postInfo, trimDotHtml } from './format';
import { Sidebar } from './Sidebar';

/** A page listing blog posts, newest first. */
export function BlogList({ data, posts }: { data: SidebarPageData; posts: CollectionItem[] }) {
	return <Sidebar data={data} heading={null} editUrl={null} script="/js/blog.ts">
		<div class="pt-4">
			{[...posts].reverse().map((post, i) => <div class={i === 0 ? 'text-xl' : 'text-xl mt-8'}>
				<a class="flex" href={trimDotHtml(post.url)} safe>{post.data.title}</a>
				<span class="text-sm text-gray-500" safe>{postInfo(post.date, post.templateContent)}</span>
			</div>)}
		</div>
	</Sidebar>;
}
