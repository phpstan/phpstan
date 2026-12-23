import { escapeHtml } from '@kitajs/html';
import { ErrorIdentifierBadges } from '../_tsx/ErrorIdentifierBadges';
import type { ErrorIdentifierGroup, SidebarPageData } from '../_tsx/eleventy';
import { CodeBlock, H2 } from '../_tsx/Prose';
import { DocsPage } from '../_tsx/DocsPage';

export const data = {
	title: 'Error Identifiers',
	permalink: '/error-identifiers.html',
	layout: null,
	pageType: 'documentation',
	sectionTitle: 'User Guide',
	searchKeywords: [
		'error identifiers',
		'error identifier',
		'identifier',
		'identifiers',
	],
};

/** Groups by the first letter of their prefix, in their order. */
function byLetter(groups: ErrorIdentifierGroup[]): [string, ErrorIdentifierGroup[]][] {
	const letters = new Map<string, ErrorIdentifierGroup[]>();
	for (const group of groups) {
		const letter = group.prefix[0]!.toUpperCase();
		letters.set(letter, [...letters.get(letter) ?? [], group]);
	}
	return [...letters];
}

export function render(data: SidebarPageData) {
	return <DocsPage
		data={data}
		description="Complete list of all PHPStan error identifiers. Error identifiers categorize errors reported by PHPStan and can be used to ignore specific errors in your PHP code."
		script="/js/error-identifiers.ts"
	>
		Every error reported by PHPStan is associated with an error identifier. The identifier is printed alongside each error in the analysis output:
		<img src="/images/error-identifiers-output.png" alt="PHPStan error output showing error identifiers" class="my-6 rounded-lg shadow-lg" loading="lazy" />
		Error identifiers are also visible when browsing errors with <a href="/blog/introducing-phpstan-pro" class="phpstan-pro-label">PHPStan Pro</a>.

		<H2>Ignoring errors using identifiers</H2>
		<p>Error identifiers can be used to ignore specific errors. Some errors are non-ignorable because they indicate code that would cause a crash or a fatal error at runtime.</p>
		<p>You can ignore errors using inline comments in all PHP comment styles:</p>
		<CodeBlock language="php" code={`// @phpstan-ignore argument.type
$this->foo->doSomethingWithString(1);
`} />
		<p>You can also ignore errors in your <a href="/config-reference">configuration file</a> using the <code>identifier</code> key:</p>
		<CodeBlock language="yaml" code={`parameters:
	ignoreErrors:
		-
			identifier: argument.type
`} />
		<p>Or with the <code>identifiers</code> key to ignore multiple identifiers at once:</p>
		<CodeBlock language="yaml" code={`parameters:
	ignoreErrors:
		-
			identifiers:
				- argument.type
				- argument.named
`} />
		<p>See the <a href="/user-guide/ignoring-errors">Ignoring Errors</a> documentation for the full list of options.</p>

		<H2>Filtering errors by identifier</H2>
		<p>When you want to fix errors of one kind at a time, filter them by their identifier in <a href="/blog/introducing-phpstan-pro" class="phpstan-pro-label">PHPStan Pro</a>:</p>
		<video class="w-full aspect-[1656/1080] mb-8 border border-gray-200 rounded-lg overflow-hidden" autoplay muted loop playsinline poster="/images/phpstan-pro-filter-poster.jpg">
			<source src="/images/phpstan-pro-filter.mp4" type="video/mp4" />
		</video>
		<p>Try out <a href="/blog/introducing-phpstan-pro" class="phpstan-pro-label">PHPStan Pro</a> by running PHPStan with <code>--pro</code> or by going to <a href="https://account.phpstan.com/">account.phpstan.com</a> and creating an account.</p>

		<H2>Error identifier detail pages</H2>
		<p>Each error identifier has its own detail page with information about why the error is reported, example code that triggers it, and examples of how to fix it.</p>

		<div class="mt-6 mb-8">
			<label for="identifier-search" class="text-sm font-medium text-gray-700 mb-2 block">Search error identifiers:</label>
			<div id="identifier-search-widget"></div>
		</div>

		<H2>All error identifier groups</H2>

		<div id="auto-fixable">
			<div id="identifier-groups-filter" class="h-10 mb-6"></div>
		</div>

		<div id="identifier-groups" class="group mb-8">
			<div class="group-[.autofixable-only]:hidden">
				{byLetter(data.errorIdentifierGroups).map(([letter, groups]) => <div class="flex gap-4 py-3 border-t border-gray-200">
					<div class="w-6 flex-shrink-0 text-lg font-bold text-gray-400 leading-7" safe>{letter}</div>
					<div class="flex min-w-0 flex-wrap gap-2">
						{groups.map((group) => <a href={`/error-identifiers/${group.prefix}`} class="inline-flex max-w-full items-center gap-1.5 break-all rounded-full border border-gray-200 bg-white pl-3 pr-1 py-0.5 font-mono text-sm text-gray-800 !no-underline hover:border-blue-400 hover:text-blue-700 transition duration-150">
							{escapeHtml(group.prefix)}.*
							{group.autofixableCount > 0 && <span class="font-sans text-xs" title={`${group.autofixableCount} auto-fixable`}>🔧</span>}
							<span class="font-sans text-xs tabular-nums text-gray-500 bg-gray-100 rounded-full px-1.5">{group.count}</span>
						</a>)}
					</div>
				</div>)}
			</div>

			<div class="hidden group-[.autofixable-only]:block">
				<p>These errors can be fixed automatically by running PHPStan with the <a href="/user-guide/fixing-errors-automatically"><code class="whitespace-nowrap">--fix</code></a> option.</p>
				{data.errorIdentifierGroups.filter((group) => group.autofixableCount > 0).map((group) => <div class="mb-6">
					<h3 class="!mt-0 !mb-2 font-mono text-sm"><a href={`/error-identifiers/${group.prefix}`} class="!no-underline hover:!underline" safe>{group.prefix}.*</a></h3>
					<ul class="!ml-0 !mb-0 !list-none space-y-3 border-l-2 border-green-500 pl-4">
						{group.identifiers.filter((item) => item.autofixable).map((item) => <li>
							<div>
								<a href={`/error-identifiers/${item.identifier}`} safe>{item.identifier}</a>
								<ErrorIdentifierBadges item={item} />
							</div>
							{item.shortDescription !== null && <div class="text-sm text-gray-500" safe>{item.shortDescription}</div>}
						</li>)}
					</ul>
				</div>)}
			</div>
		</div>
	</DocsPage>;
}
