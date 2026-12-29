const fs = require("fs");
const path = require("path");
const { pathToFileURL } = require("url");
const crypto = require("crypto");
const util = require("util");
const { exec } = require("child_process");

process.setMaxListeners(0);

// Templates are written in TypeScript with Kita JSX (src/_tsx), compiled on the fly by tsx.
require('tsx/esm/api').register({ tsconfig: __dirname + '/tsconfig.templates.json' });

const mermaidScriptPath = require.resolve('mermaid/dist/mermaid.min.js');

// Render a line chart (src/js/LineChart.ts) with the same code the browser
// runs, at a fixed width, and return its markup as a static placeholder.
// Only the few styles that affect label measurement are needed here, the
// markup carries its Tailwind classes into the page.
function renderLineChartPlaceholder(withBuildPage, script, fontFace, chartHtml, width) {
	return withBuildPage({ viewport: { width: width + 100, height: 800 } }, async (page) => {
		await page.setContent('<!DOCTYPE html><html><head><style>' + fontFace
			+ ' body { margin: 0; font-family: "Inter Variable", sans-serif; }'
			+ ' .text-xs { font-size: 12px; } .text-\\[11px\\] { font-size: 11px; } .font-semibold { font-weight: 600; }'
			+ '</style></head><body><div style="width: ' + width + 'px">' + chartHtml + '</div></body></html>');
		await page.evaluate(() => document.fonts.load('12px "Inter Variable"'));
		await page.addScriptTag({ type: 'module', content: script + '\ninitLineCharts();\nwindow.lineChartRendered = true;' });
		await page.waitForFunction(() => window.lineChartRendered === true);
		return await page.evaluate(() => {
			const figure = document.querySelector('[data-line-chart-figure]');
			figure.querySelector('[data-line-chart-tooltip]').remove();
			const svg = figure.querySelector('svg');
			svg.removeAttribute('width');
			svg.removeAttribute('height');
			svg.removeAttribute('tabindex');
			svg.removeAttribute('role');
			svg.removeAttribute('aria-label');
			svg.setAttribute('class', 'block h-auto w-full select-none text-xs tabular-nums');
			figure.removeAttribute('data-line-chart-figure');
			return figure.outerHTML;
		});
	});
}

// The mermaid library is injected from node_modules, so no network is needed.
function renderMermaid(withBuildPage, definition) {
	return withBuildPage({}, async (page) => {
		await page.setContent('<!DOCTYPE html><html><body></body></html>');
		await page.addScriptTag({ path: mermaidScriptPath });
		return await page.evaluate(async (def) => {
			// Mermaid 12 defaults to the ELK layout, the new "neo" look and
			// wider minimum flowchart nodes; keep the classic dagre rendering
			// (and Mermaid 11 node sizes) the existing diagrams were drawn for.
			window.mermaid.initialize({
				startOnLoad: false,
				layout: 'dagre',
				theme: 'default',
				look: 'classic',
				flowchart: { minNodeWidth: 0, wrappingWidth: 200 },
			});
			const { svg } = await window.mermaid.render('mermaid-diagram', def);
			return svg;
		}, definition);
	});
}

module.exports = async function (eleventyConfig) {
	const { markdown } = await import('./src/_tsx/markdown.ts');
	const { withBuildPage, closeBuildBrowser, interFontFace } = await import('./src/_tsx/buildBrowser.ts');
	eleventyConfig.addExtension(['11ty.tsx', '11ty.ts'], { key: '11ty.js' });
	eleventyConfig.addTemplateFormats(['11ty.tsx', '11ty.ts']);
	eleventyConfig.ignores.add("src/_posts/CLAUDE.md");
	if (!process.env.SPONSOR_API_URL) {
		// built together with the form on /sponsor (see sponsor.11ty.tsx)
		eleventyConfig.ignores.add("src/sponsor-terms.md");
	}
	eleventyConfig.addPassthroughCopy('src/images');
	eleventyConfig.addPassthroughCopy('src/images-emails');
	eleventyConfig.addPassthroughCopy('src/images-emails-2');
	eleventyConfig.addPassthroughCopy('src/js');
	eleventyConfig.addPassthroughCopy('src/errorsIdentifiers.json');
	eleventyConfig.addPassthroughCopy('src/app.pcss');
	eleventyConfig.addPassthroughCopy('src/palette.pcss');
	eleventyConfig.addPassthroughCopy('src/robots.txt');
	eleventyConfig.addPassthroughCopy('src/llms.txt');
	eleventyConfig.addPassthroughCopy('src/release.txt');
	eleventyConfig.setDataDeepMerge(true);
	eleventyConfig.setLibrary("md", markdown);
	// Global data files in TypeScript (src/_data/*.ts) export a function that returns the data.
	eleventyConfig.addDataExtension('ts', {
		read: false,
		parser: async (filePath) => (await import(pathToFileURL(path.resolve(filePath)).href)).default(),
	});

	eleventyConfig.addPairedShortcode('mermaid', async (content) => {
		const svg = await renderMermaid(withBuildPage, content);
		const id = crypto.createHash('sha256').update(svg).digest('hex');
		const name = 'tmp/images/mermaid-' + id + '.svg';
		fs.writeFileSync(name, svg);

		// Drawn in Mermaid's light theme with a transparent background; the dark page shows its negative.
		return '<img class="mb-8 dark:invert dark:hue-rotate-180" src="/images/mermaid-' + id + '.svg" />'
	});

	// Close the shared build browser once the build (or each watch rebuild)
	// finishes, so the process can exit cleanly.
	eleventyConfig.on('eleventy.after', closeBuildBrowser);

	// Line charts are rendered in the browser from the Markdown table inside
	// <div class="line-chart"> (see src/js/LineChart.ts). So that readers do
	// not see the bare table until the script loads, put a static placeholder
	// of the chart before it - rendered for the mobile and the desktop content
	// width - and hide the table (it stays for screen readers).
	const lineChartPlaceholders = new Map();
	eleventyConfig.addTransform('lineChartPlaceholders', async function (content) {
		if (!this.page.outputPath || !this.page.outputPath.endsWith('.html') || !content.includes('<div class="line-chart">')) {
			return content;
		}

		const script = require('typescript').transpileModule(fs.readFileSync('./src/js/LineChart.ts', 'utf8'), {
			compilerOptions: { target: 'ES2022', module: 'ESNext' },
		}).outputText;
		let result = '';
		let lastIndex = 0;
		for (const match of content.matchAll(/<div class="line-chart">([\s\S]*?)<\/div>/g)) {
			const id = crypto.createHash('sha256').update(script).update('\0').update(match[0]).digest('hex');
			let placeholders = lineChartPlaceholders.get(id);
			if (placeholders === undefined) {
				const mobile = await renderLineChartPlaceholder(withBuildPage, script, interFontFace, match[0], 343);
				const desktop = await renderLineChartPlaceholder(withBuildPage, script, interFontFace, match[0], 688);
				placeholders = '<div class="sm:hidden" data-line-chart-placeholder aria-hidden="true">' + mobile + '</div>'
					+ '<div class="hidden sm:block" data-line-chart-placeholder aria-hidden="true">' + desktop + '</div>';
				lineChartPlaceholders.set(id, placeholders);
			}
			result += content.slice(lastIndex, match.index)
				+ '<div class="line-chart">' + placeholders + match[1].replace('<table>', '<table class="sr-only">') + '</div>';
			lastIndex = match.index + match[0].length;
		}

		return result + content.slice(lastIndex);
	});

	const { stdout: branchStdout } = await util.promisify(exec)('git rev-parse --abbrev-ref HEAD');
	const gitBranch = branchStdout.trim();
	eleventyConfig.addTransform("replaceBranch", function(content) {
		if (this.page.outputPath && (this.page.outputPath.endsWith(".html") || this.page.outputPath.endsWith(".xml"))) {
			return content.replaceAll("__BRANCH__", gitBranch);
		}
		return content;
	});

	const { default: errorIdentifiers } = await import('./src/_data/errorIdentifiers.ts');
	eleventyConfig.on('eleventy.after', async ({ results, runMode }) => {
		const identifiers = await errorIdentifiers();
		const excluded = identifiers.filter(({ doc }) => doc !== undefined && (!doc.feasible || doc.unlikely)).map(({ identifier }) => identifier);
		fs.writeFileSync(__dirname + '/tmp/excludedErrorIdentifiers.json', JSON.stringify(excluded));

		// Broken links and interactive examples whose data does not fit their code fail the build.
		const { checkPages } = await import('./src/_tsx/contentChecks.ts');
		const problems = checkPages(results, 'tmp', new Set(identifiers.map(({ identifier }) => identifier)));
		if (problems.length > 0) {
			const message = `${problems.length} problems in the content:\n${problems.join('\n')}`;
			if (runMode !== 'build') {
				console.warn(message);
				return;
			}
			throw new Error(message);
		}
	});

	return {
		dir: {
			input: "src",
			output: "tmp",
			layouts: "_layouts"
		}
	};
};
