import type { ErrorIdentifierGroupItem } from './eleventy';

/** Badges shown after an error identifier wherever identifiers are listed, each preceded by a space. */
export function ErrorIdentifierBadges({ item }: { item: ErrorIdentifierGroupItem }) {
	return <>
		{item.extensions.map((extension) => <>
			{' '}
			<span class="inline-block whitespace-nowrap text-xs bg-gray-100 text-gray-600 ring-1 ring-inset ring-gray-200 font-medium rounded-full py-0.5 px-2" safe>{extension}</span>
		</>)}
		{item.autofixable && <>
			{' '}
			<span class="inline-block whitespace-nowrap text-xs bg-green-600 text-white font-semibold rounded py-1 px-2">auto-fixable</span>
		</>}
		{!item.ignorable && <>
			{' '}
			<span class="inline-block whitespace-nowrap text-xs bg-red-500 text-white font-semibold rounded py-1 px-2">non-ignorable</span>
		</>}
	</>;
}
