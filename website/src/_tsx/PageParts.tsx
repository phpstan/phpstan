// The parts documentation pages and blog posts have in common.

import { escapeHtml } from '@kitajs/html';
import type { SidebarPageData } from './eleventy';
import type { TocEntry } from './tableOfContents';

/** What the Algolia crawler reads from a page; hidden from readers. */
export function SearchMeta({ data, algoliaSectionTitle = data.sectionTitle }: { data: SidebarPageData; algoliaSectionTitle?: string }) {
	return <>
		<span id="sectionTitle" class="hidden" safe>{data.sectionTitle}</span>
		<span id="algoliaSectionTitle" class="hidden" safe>{algoliaSectionTitle}</span>
		{data.searchKeywords && <span id="algoliaSearchKeywords" class="hidden" safe>{data.searchKeywords.join(', ')}</span>}
	</>;
}

export function EditIcon() {
	return <svg fill="currentColor" viewBox="0 0 20 20" class="h-4 w-4" aria-hidden="true"><path d="M17.414 2.586a2 2 0 00-2.828 0L7 10.172V13h2.828l7.586-7.586a2 2 0 000-2.828z"></path><path fill-rule="evenodd" d="M2 6a2 2 0 012-2h4a1 1 0 010 2H4v10h10v-4a1 1 0 112 0v4a2 2 0 01-2 2H4a2 2 0 01-2-2V6z" clip-rule="evenodd"></path></svg>;
}

export function ExternalIcon() {
	return <svg fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" viewBox="0 0 24 24" class="h-3.5 w-3.5" aria-hidden="true"><path d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>;
}

export function HeartIcon({ class: className = 'h-4 w-4' }: { class?: string }) {
	return <svg class={`flex-none ${className}`} viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M3.172 5.172a4 4 0 015.656 0L10 6.343l1.172-1.171a4 4 0 115.656 5.656L10 17.657l-6.828-6.829a4 4 0 010-5.656z" clip-rule="evenodd" /></svg>;
}

/** The button that leads to /sponsor from every documentation page and blog post. */
export function SponsorLink({ class: className = '' }: { class?: string }) {
	return <a href="/sponsor" class={`touch-target flex items-center gap-2 rounded-md bg-gradient-to-b from-blue-500 to-blue-700 px-3 py-2.5 text-sm font-semibold text-white hover:from-blue-600 ${className}`}>
		<HeartIcon />
		Sponsor PHPStan
	</a>;
}

export interface Crumb {
	title: string;
	link?: string;
}

export function Breadcrumbs({ items }: { items: Crumb[] }) {
	return <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-x-2 text-sm text-gray-500">
		{items.map((item, i) => <>
			{i > 0 && <svg class="h-3.5 w-3.5 flex-none text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>}
			{item.link !== undefined
				? <a href={item.link} class="touch-target hover:text-gray-900" safe>{item.title}</a>
				: <span safe>{item.title}</span>}
		</>)}
	</nav>;
}

interface PrevNextProps {
	prev?: Required<Crumb>;
	next?: Required<Crumb>;
	prevLabel?: string;
	nextLabel?: string;
}

/** Links to the page before and the page after, at the end of a page. */
export function PrevNext({ prev, next, prevLabel = 'Previous', nextLabel = 'Next' }: PrevNextProps) {
	if (prev === undefined && next === undefined) {
		return '';
	}
	const card = 'group block rounded-lg border border-gray-200 px-5 py-4 transition duration-150 hover:border-blue-300 hover:shadow-md';
	return <nav class="mt-16 grid gap-4 sm:grid-cols-2">
		{prev !== undefined
			? <a href={prev.link} class={card}>
				<div class="text-xs font-medium text-gray-500" safe>&larr; {prevLabel}</div>
				<div class="mt-1 font-semibold text-gray-900 group-hover:text-blue-700" safe>{prev.title}</div>
			</a>
			: <div></div>}
		{next !== undefined && <a href={next.link} class={`${card} sm:text-right`}>
			<div class="text-xs font-medium text-gray-500" safe>{nextLabel} &rarr;</div>
			<div class="mt-1 font-semibold text-gray-900 group-hover:text-blue-700" safe>{next.title}</div>
		</a>}
	</nav>;
}

/** Escaped text in which a long option name wraps after a dot or before a capital letter, not in the middle of a word. */
function breakable(text: string): string {
	return escapeHtml(text).replace(/([a-z0-9])([A-Z])/g, '$1<wbr>$2').replace(/\.(?=\w)/g, '.<wbr>');
}

function OnThisPageLink({ entry, class: className }: { entry: TocEntry; class: string }) {
	return entry.code
		? <a href={entry.href} class={`${className} font-mono text-xs`}>{breakable(entry.text) as 'safe'}</a>
		: <a href={entry.href} class={className} safe>{entry.text}</a>;
}

/**
 * The headings of the page as links. The script marks the one the reader is in (data-toc, src/js/pageToc.ts).
 * `collapsed` is for a page with a long list: the headings under a heading show only while the reader is in it.
 */
export function OnThisPage({ toc, collapsed = false }: { toc: TocEntry[]; collapsed?: boolean }) {
	const link = 'block py-1 text-[0.8125rem] leading-5 pointer-coarse:py-3 text-gray-500 hover:text-gray-900 aria-[current]:font-medium aria-[current]:text-blue-700';
	return <ul data-toc>
		{toc.map((entry) => <li class="group/toc">
			<OnThisPageLink entry={entry} class={link} />
			{entry.children.length > 0 && <ul class={`ml-3 border-l border-gray-200 pl-3 ${collapsed ? 'hidden group-has-[[aria-current]]/toc:block' : ''}`}>
				{entry.children.map((child) => <li><OnThisPageLink entry={child} class={link} /></li>)}
			</ul>}
		</li>)}
	</ul>;
}

/** The classes of the element around a page whose panes sit at the edges of the window, up to 1920px. The header is this wide on every page, so it does not move between pages. */
export const wideContainer = 'mx-auto max-w-[120rem] px-4 sm:px-6 lg:px-8';

/** The classes of the text column: 43rem of 17px text is about 85 characters per line, however wide the window is. */
export const textColumn = 'mx-auto w-full min-w-0 max-w-[43rem]';
