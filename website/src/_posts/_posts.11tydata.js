import blogData from '../blog.json' with { type: 'json' };

export default {
	...blogData,
	layout: '_blogPost.11ty.tsx',
	permalink: '/blog/{{ page.fileSlug }}.html',
	tags: ['blog'],
};
