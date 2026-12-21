import { escapeHtml } from '@kitajs/html';
import type { ErrorIdentifier, SidebarPageData } from '../_tsx/eleventy';
import { markdown } from '../_tsx/markdown';
import { CodeBlock, H2 } from '../_tsx/Prose';
import { Sidebar } from '../_tsx/Sidebar';

type Data = SidebarPageData & { errorIdentifier: ErrorIdentifier };

export const data = {
	pagination: {
		data: 'errorIdentifiers',
		size: 1,
		alias: 'errorIdentifier',
	},
	permalink: (data: Data) => `/error-identifiers/${data.errorIdentifier.identifier}.html`,
	pageType: 'documentation',
	layout: null,
	eleventyComputed: {
		title: (data: Data) => data.errorIdentifier.identifier,
	},
	sectionTitle: 'User Guide',
};

function metaDescription({ identifier, doc }: ErrorIdentifier): string {
	if (doc?.shortDescription) {
		return `PHPStan error identifier ${identifier} — ${doc.shortDescription}`;
	}
	if (doc) {
		return `PHPStan error identifier ${identifier} — learn what this error means and how to fix it in your PHP code.`;
	}
	return `PHPStan error identifier ${identifier} — use @phpstan-ignore to ignore this error in your PHP code.`;
}

/** How to ignore the error in a comment and in the configuration file. */
function IgnoringExamples({ identifier }: { identifier: string }) {
	return <>
		<CodeBlock language="php" code={`// @phpstan-ignore ${identifier}
codeThatProducesTheError();
`} />
		<p>You can also use only the <code>identifier</code> key to ignore all errors of the same type in your <a href="/config-reference">configuration file</a> in the <code>ignoreErrors</code> parameter:</p>
		<CodeBlock language="yaml" code={`parameters:
	ignoreErrors:
		-
			identifier: ${identifier}
`} />
	</>;
}

export function render(data: Data) {
	const { errorIdentifier } = data;
	const { identifier, doc } = errorIdentifier;
	return <Sidebar
		data={data}
		heading={`Error Identifier: ${identifier}`}
		editUrl={doc ? `https://github.com/phpstan/phpstan/edit/${data.git.branch}/website/errors/${identifier}.md` : null}
		algoliaSectionTitle="Error Identifiers"
		description={metaDescription(errorIdentifier)}
		noindex={doc?.feasible === false}
		script="/js/error-identifier-detail.ts"
	>
		<p class="mb-4"><a href={`/error-identifiers/${errorIdentifier.prefix}`} safe>&larr; Back to {errorIdentifier.prefix}.*</a></p>

		<p>Every error reported by PHPStan has an error identifier. Here’s <a href="/error-identifiers">a list of all error identifiers</a>. In <a href="/blog/introducing-phpstan-pro" class="phpstan-pro-label">PHPStan Pro</a> you can see the error identifier next to each error and filter errors by their identifiers.</p>

		{doc ? <>
			{!doc.feasible && <div class="bg-blue-100 border-l-4 border-blue-500 text-blue-700 p-4 mb-4" role="alert">
				This error is not likely to ever be reported in practice. The identifier exists because of an entirely theoretical possible combination of inputs when calling <code>RuleErrorBuilder::identifier()</code>.
			</div>}
			{doc.feasible && doc.unlikely && <div class="bg-blue-100 border-l-4 border-blue-500 text-blue-700 p-4 mb-4" role="alert">
				This error can be reported by PHPStan, but only under circumstances where a more severe error about the code is already reported.
			</div>}

			{markdown.render(doc.content) as 'safe'}

			{doc.autofixable && <div class="bg-green-100 border-l-4 border-green-500 text-green-800 p-4 mb-4" role="note">
				<p class="!mb-2"><strong>🔧 This error is auto-fixable.</strong> PHPStan can fix it for you. Run the analysis with the <code class="whitespace-nowrap">--fix</code> option to rewrite the affected code:</p>
				<pre class="!my-2"><code>vendor/bin/phpstan analyse --fix</code></pre>
				<p class="!mb-0">{doc.ignorable && <>To also fix the errors you have ignored, use <code class="whitespace-nowrap">--fix-ignored</code>. </>}<a href="/user-guide/command-line-usage#--fix%2C---fix-ignored">Learn more about <code class="whitespace-nowrap">--fix</code> »</a></p>
			</div>}

			{doc.ignorable ? <>
				<H2>How to ignore this error</H2>
				<p>You can use the identifier <strong safe>{identifier}</strong> to ignore this error using a comment:</p>
				<IgnoringExamples identifier={identifier} />
			</> : <>
				<H2>Non-ignorable error</H2>
				<p>This error cannot be ignored using <code>@phpstan-ignore</code> or the <code>ignoreErrors</code> configuration. Non-ignorable errors indicate code that would cause a crash or a fatal error at runtime, or a fundamental problem in the analysed code that must be addressed.</p>
			</>}
		</> : <>
			<p>Error identifiers like <strong safe>{identifier}</strong> in PHPStan can be used to ignore errors locally using a comment:</p>
			<IgnoringExamples identifier={identifier} />
		</>}

		<H2>Rules that report this error</H2>

		<ul>
			{errorIdentifier.rules.map((rule) => <li>
				{escapeHtml(rule.ruleName)}
				{rule.links.map((ruleLinks) => <>
					{ruleLinks.links.map((link, i) => <> <a target="_blank" href={link}>[{i + 1}]</a></>)}
					{ruleLinks.repo !== 'phpstan/phpstan-src' && <> <span class="inline-block whitespace-nowrap text-xs bg-gray-400 text-white font-semibold rounded py-1 px-2" safe>{ruleLinks.repo}</span></>}
				</>)}
			</li>)}
		</ul>
	</Sidebar>;
}
