import { BlogPost } from '../_tsx/BlogPost';
import type { BlogPostData } from '../_tsx/eleventy';
import { socialImageUrl } from '../_tsx/socialImageUrl';

export async function render(data: BlogPostData) {
	return <BlogPost data={data} socialImage={data.socialImage ?? await socialImageUrl(data.title, data.page)} />;
}
