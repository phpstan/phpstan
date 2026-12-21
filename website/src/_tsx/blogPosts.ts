// What the blog index and a blog post show about a post besides its text.

import { DomUtils, parseDocument } from 'htmlparser2';
import type { BlogPostData, CollectionItem, SidebarPageData } from './eleventy';
import { formatDate, readingTime, trimDotHtml } from './format';

/** The categories of posts, each a tag in the front matter and a page listing its posts. */
export const postCategories = [
	{ key: 'releases', title: 'Releases', singular: 'Release', link: '/blog/releases' },
	{ key: 'guides', title: 'Guides', singular: 'Guide', link: '/blog/guides' },
	{ key: 'other', title: 'Other', singular: 'Other', link: '/blog/other' },
] as const;

export type PostCategory = (typeof postCategories)[number];

export interface PostMeta {
	title: string;
	url: string;
	/** Such as "2026-12-21". */
	isoDate: string;
	/** Such as "December 21, 2026". */
	dateText: string;
	year: number;
	/** Such as "5 min read". */
	readingTime: string;
	category: PostCategory;
	/** The start of the post's first paragraph as plain text, to be escaped. */
	excerpt: string;
}

function firstParagraph(html: string, maxLength: number): string {
	const paragraph = DomUtils.findOne((element) => element.name === 'p', parseDocument(html).children);
	// without the markers of footnotes
	const text = paragraph === null ? '' : DomUtils.textContent(paragraph).replace(/\[\d+\]/g, '').replace(/\s+/g, ' ').trim();
	if (text.length <= maxLength) {
		return text;
	}
	return text.slice(0, text.lastIndexOf(' ', maxLength)).replace(/[,.;:!?]$/, '') + '…';
}

function postMeta(title: string, url: string, date: Date, tags: string | string[] | undefined, html: string): PostMeta {
	const tagList = [tags ?? []].flat();
	return {
		title,
		url: trimDotHtml(url),
		isoDate: date.toISOString().slice(0, 10),
		dateText: formatDate(date),
		year: date.getUTCFullYear(),
		readingTime: readingTime(html),
		category: postCategories.find((category) => tagList.includes(category.key)) ?? postCategories[2],
		excerpt: firstParagraph(html, 200),
	};
}

/** Metadata of the posts in a collection, newest first. */
export function postsMeta(posts: CollectionItem[]): PostMeta[] {
	return [...posts].reverse().map((post) => postMeta(post.data.title, post.url, post.date, post.data.tags, post.templateContent));
}

/** Metadata of the post a blog post layout renders, with the posts published before and after it. */
export function currentPostMeta(data: BlogPostData): { post: PostMeta; older?: PostMeta; newer?: PostMeta } {
	const posts = data.collections.blog;
	const index = posts.findIndex((post) => post.url === data.page.url);
	const neighbor = (item: CollectionItem | undefined) => item === undefined
		? undefined
		: postMeta(item.data.title, item.url, item.date, item.data.tags, '');
	return {
		post: postMeta(data.title, data.page.url, data.date, data.tags, data.content),
		older: index === -1 ? undefined : neighbor(posts[index - 1]),
		newer: index === -1 ? undefined : neighbor(posts[index + 1]),
	};
}

/** The category whose posts a blog index page lists; undefined on /blog, which lists all of them. */
export function blogIndexCategory(data: SidebarPageData): PostCategory | undefined {
	const url = trimDotHtml(data.page.url);
	return postCategories.find((category) => category.link === url);
}
