import type { Children } from '@kitajs/html';
import { fixTypos } from 'typopo';
import { Base } from './Base';
import { docsSections, locateDocsPage, type DocsLocation, type DocsSection } from './docsNavigation';
import type { SidebarItem, SidebarPageData } from './eleventy';
import { Footer } from './Footer';
import { trimDotHtml } from './format';
import { Breadcrumbs, EditIcon, ExternalIcon, OnThisPage, PrevNext, SearchMeta, SponsorLink, textColumn, wideContainer, type Crumb } from './PageParts';
import { extractToc } from './tableOfContents';

interface Props {
	data: SidebarPageData;
	description?: string;
	noindex?: boolean;
	socialImage?: string;
	script?: string;
	/** Section name Algolia indexes the page under. */
	algoliaSectionTitle?: string;
	/** Defaults to the page title. */
	heading?: string;
	/** Defaults to the page's source on GitHub, null hides the edit link. */
	editUrl?: string | null;
	children: Children;
}

// The navigation is rendered twice: in the pane beside the text and in the menu of the header.

const sectionIconPaths: Record<DocsSection['key'], string> = {
	'user-guide': 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253',
	'config-reference': 'M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4',
	'writing-php-code': 'M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4',
	'developing-extensions': 'M11 4a2 2 0 114 0v1a1 1 0 001 1h3a1 1 0 011 1v3a1 1 0 01-1 1h-1a2 2 0 100 4h1a1 1 0 011 1v3a1 1 0 01-1 1h-3a1 1 0 01-1-1v-1a2 2 0 10-4 0v1a1 1 0 01-1 1H7a1 1 0 01-1-1v-3a1 1 0 00-1-1H4a2 2 0 110-4h1a1 1 0 001-1V7a1 1 0 011-1h3a1 1 0 001-1V4z',
	'error-identifiers': 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
};

/** The five sections of the documentation, the current one marked. */
function SectionList({ current }: { current: DocsLocation }) {
	return <ul class="space-y-0.5">
		{docsSections.map((section) => {
			const isCurrent = section === current.section;
			const color = isCurrent
				? `bg-blue-50 font-semibold text-blue-700`
				: `text-gray-700 hover:bg-gray-100`;
			return <li>
				<a href={section.link} aria-current={isCurrent ? (section.singlePage ? 'page' : 'true') : undefined} class={`flex items-center gap-2.5 rounded-md px-2.5 py-1.5 text-sm pointer-coarse:py-3 ${color}`}>
					<svg xmlns="http://www.w3.org/2000/svg" class={`h-4 w-4 flex-none ${isCurrent ? '' : 'text-gray-400'}`} fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d={sectionIconPaths[section.key]} /></svg>
					<span safe>{section.title}</span>
				</a>
			</li>;
		})}
	</ul>;
}

/** The classes of a link in a list with a line down its left side, on which the current link is marked. */
function navLinkColor(isCurrent: boolean): string {
	return isCurrent
		? `border-blue-600 font-medium text-blue-700`
		: `border-transparent text-gray-600 hover:border-gray-300 hover:text-gray-900`;
}

function NavLink({ item, isCurrent }: { item: SidebarItem; isCurrent: boolean }) {
	return <li>
		<a href={item.link} target={item.external ? '_blank' : undefined} aria-current={isCurrent ? 'page' : undefined} class={`-ml-px flex items-center gap-1 border-l py-1 pl-4 text-sm leading-6 pointer-coarse:py-2.5 ${navLinkColor(isCurrent)}`}>
			<span safe>{item.title}</span>
			{item.external && <ExternalIcon />}
		</a>
	</li>;
}

/**
 * The navigation within the current section: its pages or the groups of error identifiers. A single-page section has none.
 * `filter` adds a field that filters the groups (src/js/MainMenu.tsx); only one navigation on the page can have it.
 */
function SectionNav({ data, current, filter = false }: { data: SidebarPageData; current: DocsLocation; filter?: boolean }) {
	const { section } = current;
	const url = trimDotHtml(data.page.url);
	const label = `mb-1 mt-6 text-xs font-semibold uppercase tracking-wider text-gray-900`;
	const list = `border-l border-gray-200`;

	if (section.singlePage) {
		return '';
	}

	if (section.key === 'error-identifiers') {
		const currentPrefix = url.match(/^\/error-identifiers\/([^.]+)/)?.[1];
		return <>
			<ul class={`${list} mt-6`}>
				<NavLink item={{ title: 'All error identifiers', link: '/error-identifiers' }} isCurrent={url === '/error-identifiers'} />
			</ul>
			<div class={label}>Groups</div>
			{filter && <>
				{/* stays in view above the groups, because the menu opens scrolled to the current one */}
				<div class="sticky top-0 z-10 bg-white py-2">
					<input id="identifier-group-filter" type="search" aria-label="Filter groups of error identifiers" placeholder="Filter, e.g. argument.type" autocomplete="off" autocapitalize="off" spellcheck="false" class="h-11 w-full rounded-md border-gray-400 text-base" />
				</div>
				<p id="identifier-group-no-match" role="status" class="py-2 text-sm text-gray-500" style="display: none">No group matches.</p>
			</>}
			<ul class={list}>
				{data.errorIdentifierGroups.map((group) => {
					const isCurrent = group.prefix === currentPrefix;
					return <li data-identifier-group={group.prefix}>
						<a href={`/error-identifiers/${group.prefix}`} aria-current={isCurrent ? 'page' : undefined} class={`-ml-px flex items-baseline justify-between gap-2 border-l py-0.5 pl-4 font-mono text-[0.8125rem] leading-6 pointer-coarse:py-2.5 ${navLinkColor(isCurrent)}`}>
							<span safe>{group.prefix}.*</span>
							<span class="text-xs text-gray-500">{group.count}</span>
						</a>
					</li>;
				})}
			</ul>
		</>;
	}

	return <>
		{section.groups.map((group) => <>
			{group.label !== undefined
				? <div class={label} safe>{group.label}</div>
				: <div class="mt-6"></div>}
			<ul class={list}>
				{group.items.map((item) => <NavLink item={item} isCurrent={item === current.item} />)}
			</ul>
		</>)}
	</>;
}

/** The way to the page: the documentation, its section, the group of pages, and for an error identifier its group. */
function breadcrumbs(data: SidebarPageData, current: DocsLocation): Crumb[] {
	const { section } = current;
	const items: Crumb[] = [
		{ title: 'Documentation', link: '/documentation' },
		{ title: section.title, link: section.link === trimDotHtml(data.page.url) ? undefined : section.link },
	];
	if (current.group?.label !== undefined) {
		items.push({ title: current.group.label });
	}
	const prefix = trimDotHtml(data.page.url).match(/^\/error-identifiers\/([^.]+)\../)?.[1];
	if (prefix !== undefined) {
		items.push({ title: `${prefix}.*`, link: `/error-identifiers/${prefix}` });
	}
	return items;
}

/**
 * A page of the documentation: the sections and the pages of the current one on the left,
 * the text in the middle, and the headings of the page on the right.
 */
export function DocsPage({
	data,
	description,
	noindex,
	socialImage,
	script,
	algoliaSectionTitle,
	heading = fixTypos(data.title, 'en-us'),
	editUrl = `https://github.com/phpstan/phpstan/edit/${data.git.branch}/website/${data.page.inputPath.replace(/^\.\//, '')}`,
	children,
}: Props) {
	// Kita renders children to strings; the headings are read from the page's HTML
	const content = [children].flat(Infinity as 1).join('');
	const current = locateDocsPage(data);
	const toc = extractToc(content);
	const showToc = toc.length >= 2;
	// a single-page section is long: the headings under a heading show while the reader is in it
	const collapsedToc = current.section.singlePage;

	return <Base
		title={data.title}
		pageType={data.pageType}
		mainMenu={data.mainMenu}
		description={description}
		noindex={noindex}
		socialImage={socialImage}
		script={script}
		containerClass={wideContainer}
		skipTo="page-text"
		mobilePanel={<div class="border-t border-gray-200 px-3 pb-6 pt-4">
			<div class="mb-2 px-2.5 text-xs font-semibold uppercase tracking-wider text-gray-500">Documentation</div>
			<SectionList current={current} />
			<div class="px-2.5">
				<SectionNav data={data} current={current} filter />
				<SponsorLink class="mt-8" />
			</div>
		</div>}
	>
		<SearchMeta data={data} algoliaSectionTitle={algoliaSectionTitle} />
		<div class="pt-16 md:grid md:grid-cols-[14rem_minmax(0,1fr)] md:gap-x-8 lg:grid-cols-[16rem_minmax(0,1fr)] lg:gap-x-12 xl:grid-cols-[16rem_minmax(0,1fr)_14rem]">
			{/* the padding on the left leaves room for the focus ring of the links, which the scrolling pane would cut off */}
			<aside class="sticky top-16 -ml-1 hidden h-[calc(100vh-4rem)] overflow-y-auto overscroll-contain border-r border-gray-200 py-8 pl-1 pr-6 md:block" data-nav-scroll>
				<SectionList current={current} />
				{!current.section.singlePage && <div class="mt-5 border-t border-gray-200">
					<SectionNav data={data} current={current} />
				</div>}
				<SponsorLink class="mt-10" />
			</aside>

			<div id="page-text" tabindex="-1" class={`pb-8 pt-8 outline-none ${textColumn}`}>
				<div class="flex items-start justify-between gap-4">
					<Breadcrumbs items={breadcrumbs(data, current)} />
					{editUrl !== null && <a href={editUrl} class="touch-target flex flex-none items-center gap-1.5 text-sm text-gray-500 hover:text-gray-900" title="Edit this page on GitHub">
						<EditIcon />
						<span class="hidden sm:inline">Edit</span>
					</a>}
				</div>
				{/* the search crawler reads the title from .content h1 and the text from .content, so the lists of links stay outside */}
				<div class="content mt-3">
					<h1 safe>{heading}</h1>
				</div>

				{showToc && <details class="mt-6 rounded-lg border border-gray-200 xl:hidden" data-close-on-nav>
					<summary class="cursor-pointer select-none px-4 py-2.5 pointer-coarse:py-3 text-sm font-medium text-gray-700">On this page</summary>
					<div class="border-t border-gray-200 px-4 py-3">
						<OnThisPage toc={toc} collapsed={collapsedToc} />
					</div>
				</details>}

				<div class="content mt-6">{content as 'safe'}</div>

				<PrevNext prev={current.prev} next={current.next} />

				<div class="mt-16 border-t border-gray-200">
					<Footer />
				</div>
			</div>

			{showToc && <aside class="sticky top-16 hidden h-[calc(100vh-4rem)] overflow-y-auto overscroll-contain py-8 xl:block" data-toc-scroll>
				<div class="mb-2 text-xs font-semibold uppercase tracking-wider text-gray-900">On this page</div>
				<OnThisPage toc={toc} collapsed={collapsedToc} />
			</aside>}
		</div>
	</Base>;
}
