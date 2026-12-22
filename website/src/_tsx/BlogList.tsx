import { Base } from './Base';
import { blogIndexCategory, postCategories, postsMeta, type PostMeta } from './blogPosts';
import type { CollectionItem, SidebarPageData } from './eleventy';
import { Footer } from './Footer';
import { SearchMeta, SponsorLink } from './PageParts';

const badgeColors: Record<PostMeta['category']['key'], string> = {
	releases: 'bg-blue-50 text-blue-700 ring-blue-200',
	guides: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
	other: 'bg-gray-100 text-gray-600 ring-gray-200',
};

/** The category of a post as a small colored label. */
export function CategoryBadge({ post }: { post: PostMeta }) {
	return <span class={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${badgeColors[post.category.key]}`}>{post.category.singular}</span>;
}

/** The category, date and reading time under a post in the list. The visual tests find a post by the `time` in it. */
function PostInfo({ post }: { post: PostMeta }) {
	return <>
		<CategoryBadge post={post} />
		<span><time datetime={post.isoDate} safe>{post.dateText}</time> · <span safe>{post.readingTime}</span></span>
	</>;
}

/** A page listing blog posts, newest first: all of them with the latest one on top, or those of one category. */
export function BlogList({ data, posts }: { data: SidebarPageData; posts: CollectionItem[] }) {
	const category = blogIndexCategory(data);
	const allPosts = postsMeta(posts);
	const featured = category === undefined ? allPosts[0] : undefined;
	const listed = featured === undefined ? allPosts : allPosts.slice(1);
	const years = [...new Set(listed.map((post) => post.year))];
	const filters = [{ title: 'All posts', link: '/blog' }, ...postCategories];
	const currentFilter = category?.link ?? '/blog';

	return <Base title={data.title} pageType={data.pageType} mainMenu={data.mainMenu} script="/js/blog.ts" containerClass="max-w-5xl mx-auto px-4 sm:px-6">
		<SearchMeta data={data} />
		<div class="pb-8 pt-24">
			<h1 class="text-3xl font-extrabold tracking-tight text-gray-900 sm:text-4xl">Blog</h1>
			<p class="mt-3 max-w-2xl text-lg text-gray-500">Release announcements, guides to static analysis, and news from PHPStan’s development.</p>
			<div class="mt-6 flex flex-wrap items-center justify-between gap-4">
				<div class="flex flex-wrap items-center gap-2">
					{filters.map((filter) => <a
						href={filter.link}
						aria-current={filter.link === currentFilter ? 'page' : undefined}
						class="touch-target rounded-full bg-gray-100 px-3.5 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-200 aria-[current]:bg-gray-900 aria-[current]:text-white"
						safe
					>{filter.title}</a>)}
				</div>
				<div class="flex items-center gap-4">
					<a href="/rss.xml" class="touch-target flex items-center gap-1.5 text-sm font-medium text-gray-500 hover:text-gray-900">
						<svg class="h-3.5 w-3.5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M6.503 20.752c0 1.794-1.456 3.248-3.251 3.248-1.796 0-3.252-1.454-3.252-3.248 0-1.794 1.456-3.248 3.252-3.248 1.795.001 3.251 1.454 3.251 3.248zm-6.503-12.572v4.811c6.05.062 10.96 4.966 11.022 11.009h4.817c-.062-8.71-7.118-15.758-15.839-15.82zm0-3.368c10.58.046 19.152 8.594 19.183 19.188h4.817c-.03-13.231-10.755-23.954-24-24v4.812z" /></svg>
						RSS
					</a>
					<SponsorLink class="!py-1.5" />
				</div>
			</div>

			{featured !== undefined && <a href={featured.url} class="group mt-10 block rounded-xl border border-gray-200 bg-gray-50 p-6 transition duration-150 hover:border-blue-300 hover:shadow-md sm:p-8" data-post>
				<div class="flex items-center gap-3 text-sm text-gray-500">
					<span class="font-semibold text-blue-700">Latest</span>
					<PostInfo post={featured} />
				</div>
				<h2 class="mt-3 text-2xl font-extrabold tracking-tight text-gray-900 group-hover:text-blue-700 sm:text-3xl" safe>{featured.title}</h2>
				<p class="mt-3 max-w-[40rem] text-gray-600" safe>{featured.excerpt}</p>
			</a>}

			{years.map((year) => <section class="mt-12 md:grid md:grid-cols-[7rem_minmax(0,1fr)] md:gap-x-8">
				<h2 class="text-sm font-semibold text-gray-500 md:sticky md:top-24 md:self-start md:pt-1 md:text-base">{year}</h2>
				<ul class="mt-4 divide-y divide-gray-100 border-t border-gray-100 md:mt-0 md:border-t-0">
					{listed.filter((post) => post.year === year).map((post) => <li class="py-5 first:md:pt-0" data-post>
						<a href={post.url} class="group block">
							<h3 class="text-xl font-semibold tracking-tight text-gray-900 group-hover:text-blue-700" safe>{post.title}</h3>
							<p class="mt-1.5 max-w-[40rem] text-gray-600" safe>{post.excerpt}</p>
						</a>
						<div class="mt-2.5 flex items-center gap-3 text-sm text-gray-500">
							<PostInfo post={post} />
						</div>
					</li>)}
				</ul>
			</section>)}

			<div class="mt-16 border-t border-gray-200">
				<Footer />
			</div>
		</div>
	</Base>;
}
