import type { BlogPostData } from '../_tsx/eleventy';
import { postInfo } from '../_tsx/format';
import { Sidebar } from '../_tsx/Sidebar';
import { socialImageUrl } from '../_tsx/socialImageUrl';

export async function render(data: BlogPostData) {
	return <Sidebar
		data={data}
		socialImage={data.socialImage ?? await socialImageUrl(data.title, data.page)}
		script="/js/blog.ts"
		editUrl={null}
		postInfo={postInfo(data.date, data.content)}
	>
		{data.content as 'safe'}
	</Sidebar>;
}
