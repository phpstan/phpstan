import { Feed } from 'feed';
import type { GlobalData } from './_tsx/eleventy';
import { trimDotHtml } from './_tsx/format';

export const data = {
	permalink: '/rss.xml',
	eleventyExcludeFromCollections: true,
};

/** The Atom feed of the 10 newest blog posts. */
export function render({ collections }: GlobalData) {
	const posts = [...collections.blog].reverse().slice(0, 10);
	const feed = new Feed({
		title: 'PHPStan Blog',
		description: 'Find Bugs In Your Code Without Writing Tests!',
		id: 'https://phpstan.org/',
		link: 'https://phpstan.org/',
		feedLinks: { atom: 'https://phpstan.org/rss.xml' },
		updated: new Date(Math.max(...collections.blog.map((post) => post.date.getTime()))),
		author: { name: 'Ondřej Mirtes', email: 'ondrej@mirtes.cz' },
		generator: false,
	});
	for (const post of posts) {
		const url = 'https://phpstan.org' + trimDotHtml(post.url);
		feed.addItem({
			title: post.data.title,
			id: url,
			link: url,
			date: post.date,
			content: post.templateContent,
		});
	}

	return feed.atom1();
}
