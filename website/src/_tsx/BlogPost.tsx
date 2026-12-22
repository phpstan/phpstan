import { fixTypos } from 'typopo';
import { Base } from './Base';
import { CategoryBadge } from './BlogList';
import { currentPostMeta } from './blogPosts';
import type { BlogPostData } from './eleventy';
import { Footer } from './Footer';
import { OnThisPage, PrevNext, SearchMeta, SponsorLink, textColumn, wideContainer } from './PageParts';
import { extractToc } from './tableOfContents';

/** A blog post: the text in the middle of the page with its headings beside it. */
export function BlogPost({ data, socialImage }: { data: BlogPostData; socialImage: string }) {
	const { post, older, newer } = currentPostMeta(data);
	// only the h2 headings: a post is read from start to end, the list is for coming back to it
	const toc = extractToc(data.content).map((entry) => ({ ...entry, children: [] }));
	const showToc = toc.length >= 3;

	return <Base
		title={data.title}
		pageType={data.pageType}
		mainMenu={data.mainMenu}
		socialImage={socialImage}
		script="/js/blog.ts"
		containerClass={wideContainer}
	>
		<SearchMeta data={data} />
		<div class="pt-16 xl:grid xl:grid-cols-[minmax(0,1fr)_minmax(0,43rem)_minmax(0,1fr)] xl:gap-x-12">
			<div class="hidden xl:block"></div>

			<article class={`pb-8 pt-10 ${textColumn}`}>
				<div class="flex items-center gap-3 text-sm text-gray-500">
					<a href="/blog" class="touch-target font-medium hover:text-gray-900">&larr; Blog</a>
					<span class="text-gray-300">/</span>
					<a href={post.category.link}><CategoryBadge post={post} /></a>
				</div>
				{/* the search crawler reads the title from .content h1 */}
				<div class="content mt-4">
					<h1 class="!text-[1.75rem] !leading-tight sm:!text-[2.5rem]" safe>{fixTypos(data.title, 'en-us')}</h1>
				</div>
				<div class="mt-4 text-sm text-gray-500"><span class="font-medium text-gray-700">Ondřej Mirtes</span> · <time datetime={post.isoDate} safe>{post.dateText}</time> · <span safe>{post.readingTime}</span></div>

				<div class="content mt-8 border-t border-gray-200 pt-8">{data.content as 'safe'}</div>

				<PrevNext
					prev={older && { title: older.title, link: older.url }}
					next={newer && { title: newer.title, link: newer.url }}
					prevLabel="Older post"
					nextLabel="Newer post"
				/>

				<SponsorLink class={`mt-6 justify-center ${showToc ? 'xl:hidden' : ''}`} />

				<div class="mt-16 border-t border-gray-200">
					<Footer />
				</div>
			</article>

			{showToc
				? <aside class="sticky top-16 hidden h-[calc(100vh-4rem)] w-56 overflow-y-auto overscroll-contain py-10 xl:block" data-toc-scroll>
					<div class="mb-2 text-xs font-semibold uppercase tracking-wider text-gray-900">In this post</div>
					<OnThisPage toc={toc} />
					<SponsorLink class="mt-8" />
				</aside>
				: <div class="hidden xl:block"></div>}
		</div>
	</Base>;
}
