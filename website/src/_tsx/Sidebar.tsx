import { escapeHtml, type Children } from '@kitajs/html';
import { fixTypos } from 'typopo';
import { Base } from './Base';
import type { SidebarGroup, SidebarItem, SidebarPageData } from './eleventy';
import { Footer } from './Footer';
import { trimDotHtml } from './format';

interface Props {
	data: SidebarPageData;
	description?: string;
	noindex?: boolean;
	socialImage?: string;
	script?: string;
	/** Section name Algolia indexes the page under. */
	algoliaSectionTitle?: string;
	/** Defaults to the page title, null leaves the page without one. */
	heading?: string | null;
	/** Defaults to the page's source on GitHub, null hides the edit link. */
	editUrl?: string | null;
	/** Date and reading time of a blog post. */
	postInfo?: string;
	children: Children;
}

/** The pages before and after the current one in the sidebar, skipping external links. */
function prevNextNav(currentUrl: string, items: SidebarItem[]): { prev?: SidebarItem; next?: SidebarItem } {
	const pages = items.filter((item) => item.link.startsWith('/') && !item.external);
	const index = pages.findIndex((item) => item.link === currentUrl);
	if (index === -1) {
		return {};
	}
	return { prev: pages[index - 1], next: pages[index + 1] };
}

function SidebarList({ items, isCurrent }: { items: SidebarItem[]; isCurrent: (item: SidebarItem) => boolean }) {
	return <ul>
		{items.map((item) => {
			if (isCurrent(item)) {
				return <li><a class="flex px-3 py-2 text-sm leading-5 font-medium rounded-md bg-blue-500 dark:bg-blue-400 text-white dark:text-black" href={item.link} safe>{item.title}</a></li>;
			}
			if (item.external) {
				return <li><a target="_blank" class="flex items-center px-3 py-2 text-sm leading-5 font-medium rounded-md hover:bg-gray-50 dark:hover:bg-gray-950 transition ease-in-out duration-150" href={item.link}>
					<span safe>{item.title}</span>
					<svg fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" viewBox="0 0 24 24" class="w-4 h-4 ml-1"><path d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
				</a></li>;
			}
			return <li><a class="flex px-3 py-2 text-sm leading-5 font-medium rounded-md hover:bg-gray-50 dark:hover:bg-gray-950 transition ease-in-out duration-150" href={item.link} safe>{item.title}</a></li>;
		})}
	</ul>;
}

export function Sidebar({
	data,
	description,
	noindex,
	socialImage,
	script,
	algoliaSectionTitle = data.sectionTitle,
	heading = fixTypos(data.title, 'en-us'),
	editUrl = `https://github.com/phpstan/phpstan/edit/${data.git.branch}/website/${data.page.inputPath.replace(/^\.\//, '')}`,
	postInfo,
	children,
}: Props) {
	const { page, pageType, sectionTitle, searchKeywords, sidebarGroups, sidebarItems } = data;
	const currentUrl = trimDotHtml(page.url);
	const isCurrent = (item: SidebarItem) => item.link === page.filePathStem || item.link === currentUrl;
	const groups: SidebarGroup[] = sidebarGroups ?? [{ items: sidebarItems ?? [] }];
	const nav = prevNextNav(currentUrl, groups.flatMap((group) => group.items));

	return <Base title={data.title} pageType={pageType} mainMenu={data.mainMenu} description={description} noindex={noindex} socialImage={socialImage} script={script}>
		<div class="flex">
			<div id="sidebar" class="sidebar w-64 md:block hidden flex-none pr-4 border-r border-gray-200 dark:border-gray-900 fixed bg-white dark:bg-black dark:text-white overflow-y-auto top-0 bottom-0 mt-16 pt-6 pl-4 md:pl-0 z-10 md:z-auto">
				{pageType === 'documentation' && <a href="/documentation" class="flex items-center px-3 py-1 text-sm text-gray-400 dark:text-gray-600 hover:text-gray-600 dark:hover:text-gray-400 transition ease-in-out duration-150">
					<svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 mr-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
					All Documentation
				</a>}

				<div class={pageType === 'documentation' ? 'flex items-center mt-1' : 'flex items-center'}>
					<span id="sectionTitle" class="group flex-grow items-center px-3 py-2 text-lg leading-5 font-bold text-gray-900 dark:text-gray-200" safe>{sectionTitle}</span>
					<span id="algoliaSectionTitle" class="hidden" safe>{algoliaSectionTitle}</span>
					{searchKeywords && <span id="algoliaSearchKeywords" class="hidden" safe>{searchKeywords.join(', ')}</span>}

					<div id="sidebar-close"></div>
				</div>

				{groups.map((group) => <>
					{group.label && <div class="px-3 pt-5 pb-1 text-xs font-semibold text-gray-400 dark:text-gray-600 uppercase tracking-wider" safe>{group.label}</div>}
					<SidebarList items={group.items} isCurrent={isCurrent} />
				</>)}

				<div class="mt-8 pt-6 border-t border-gray-200 dark:border-gray-900">
					<div class="px-3 pb-1 text-xs font-semibold text-gray-400 dark:text-gray-600 uppercase tracking-wider">Other Sections</div>
					<ul>
						{data.sidebarOtherSections.map((item) => <li>
							<a href={item.link} class="flex items-center px-3 py-2 text-sm leading-5 font-semibold text-gray-700 dark:text-gray-300 rounded-md hover:text-blue-600 dark:hover:text-blue-400 hover:bg-blue-50 dark:hover:bg-gray-950 focus:outline-none focus:bg-blue-50 dark:focus:bg-gray-950 transition ease-in-out duration-150">
								<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 mr-2 text-gray-400 dark:text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
								{escapeHtml(item.title)}
							</a>
						</li>)}
					</ul>
				</div>
				<div class="mt-8 rounded-lg bg-gradient-to-b from-blue-400 to-blue-700 to-80% text-white text-center font-semibold flex justify-center items-center text-2xl">
					<a class="px-3 py-3 md:py-10" href="/sponsor">Sponsor PHPStan!</a>
				</div>
			</div>
			<div class="content px-4 pt-4 min-w-0 w-full ml-0 md:ml-64">
				<div id="sidebar-open"></div>

				<div class="flex items-center justify-between gap-4 mb-4">
					{heading !== null && <h1 class="leading-tight !mb-0" safe>{heading}</h1>}
					{editUrl !== null && <a href={editUrl} class="flex-shrink-0 text-gray-300 hover:text-gray-500 transition duration-150" title="Edit this page on GitHub">
						<svg fill="currentColor" viewBox="0 0 20 20" class="w-5 h-5"><path d="M17.414 2.586a2 2 0 00-2.828 0L7 10.172V13h2.828l7.586-7.586a2 2 0 000-2.828z"></path><path fill-rule="evenodd" d="M2 6a2 2 0 012-2h4a1 1 0 010 2H4v10h10v-4a1 1 0 112 0v4a2 2 0 01-2 2H4a2 2 0 01-2-2V6z" clip-rule="evenodd"></path></svg>
					</a>}
				</div>
				{postInfo !== undefined && <p class="text-sm text-gray-500" safe>{postInfo}</p>}

				{children}

				{(nav.prev !== undefined || nav.next !== undefined) && <nav class="mt-12 pt-6 border-t border-gray-200 flex justify-between text-sm">
					<div>
						{nav.prev !== undefined && <a href={nav.prev.link} class="text-gray-400 hover:text-gray-600 transition duration-150" safe>
							&larr; Previous: {nav.prev.title}
						</a>}
					</div>
					<div>
						{nav.next !== undefined && <a href={nav.next.link} class="text-gray-400 hover:text-gray-600 transition duration-150" safe>
							Next: {nav.next.title} &rarr;
						</a>}
					</div>
				</nav>}

				<div class="mt-16">
					<Footer />
				</div>
			</div>
		</div>
	</Base>;
}
