# PHPStan Website (phpstan.org)

Static website for PHPStan - PHP Static Analysis Tool.

## Tech Stack

- **Static site generator:** Eleventy (11ty) v2
- **Bundler:** Vite
- **Styling:** TailwindCSS v3 with PostCSS and autoprefixer
- **Templating:** TypeScript with Kita Html JSX (`*.11ty.tsx` pages and layouts, components in `src/_tsx/`), Markdown (content pages, blog posts)
- **Client-side JS:** TKO (Technical Knockout 4, the Knockout.js successor) with TSX templates, TypeScript (ES6 target), jQuery
- **Code editor:** CodeMirror 6 (playground)
- **Syntax highlighting:** Shiki, at build time (`src/_tsx/markdown.ts`) and in the browser for widgets (`src/js/highlight.ts`), with its own rules for PHPDocs (`src/js/phpDocGrammar.ts`, extend it when phpdoc-parser gets a new tag or syntax) and GitHub's light and dark themes; the CodeMirror editors use the same colors (`src/js/editor/githubTheme.ts`)
- **Search:** Algolia DocSearch
- **Markdown:** markdown-it with plugins (anchors, footnotes, abbreviations, attrs)

## Build Pipeline

The build is a two-stage process:

1. **`npm run build:11ty`** — Eleventy compiles templates and content from `src/` into `tmp/`
2. **`npm run build:vite`** — Vite bundles and optimizes everything from `tmp/` into `dist/`

The final deployable output is the `dist/` directory.

### Key Directories

- `src/` — Source files (templates, content, styles, TypeScript)
- `tmp/` — Intermediate build output from Eleventy (gitignored)
- `dist/` — Final build output from Vite (gitignored)

### Scripts

- `npm run build` — Full production build (11ty + Vite)
- `npm run watch` — Dev mode (runs 11ty watch + Vite dev server in parallel)
- `npm run check` — TypeScript type-check (browser code and page templates), XSS scan of the page templates, ESLint
- `npm run fix` — ESLint auto-fix
- `npm run test:visual` — Run Playwright visual regression tests
- `npm run test:visual:update` — Update visual test snapshots

### Deployment

Built on GitHub Actions, deployed to AWS S3 (`web-phpstan.org` bucket) with CloudFront CDN invalidation. Triggered by pushes to `2.4.x` branch affecting `website/**`.

## Source Structure

- `src/_layouts/` — Layouts of the Markdown pages (`*.11ty.tsx`)
- `src/_tsx/` — Server-side template components (`Base`, `DocsPage`, `BlogList`, `BlogPost`, `Footer`, …), the helpers templates import (`format.ts`, `markdown.ts`, `socialImageUrl.ts`), and the types of Eleventy's data (`eleventy.ts`)
- `src/_data/` — 11ty global data files, in TypeScript (`errorIdentifiers.ts` validates the front matter of `errors/*.md` and fails the build on a mistake)
- `src/_posts/` — Blog posts (Markdown)
- `src/js/` — TypeScript source files
- `src/user-guide/` — User guide documentation (Markdown)
- `src/developing-extensions/` — Extension development docs
- `src/writing-php-code/` — PHP writing guide
- `src/app.pcss` — Main stylesheet (Tailwind + custom CSS)
- `src/palette.pcss` — The dark values of the color palette, imported by `app.pcss`
- `visual-tests/` — Playwright visual regression tests and baseline screenshots

## Page Templates

Pages and layouts are TypeScript rendered at build time with [Kita Html](https://html.kitajs.org/), a JSX runtime that produces HTML strings. They are a separate JSX dialect from the browser TSX below and are checked with their own `tsconfig.templates.json`:

- A template is `*.11ty.tsx` (or `*.11ty.ts` for XML and other text). It exports `data` (what front matter used to hold) and `function render(data)`. Eleventy needs the name `render` when the module also exports `data`. `src/package.json` makes everything under `src/` an ES module.
- Templates import what they need as ordinary modules: formatting from `src/_tsx/format.ts`, the Markdown renderer from `src/_tsx/markdown.ts` (the same one Eleventy uses for `.md` pages), and so on. Eleventy filters are not used. The data cascade is typed by hand in `src/_tsx/eleventy.ts`; in a layout, use `data.page`.
- Components take data as props, such as `<DocsPage data={data} script="/js/user-guide.ts" description="…">`, and the page content as children.
- A documentation page is `DocsPage`: the five sections and the pages of the current one on the left (`docsNavigation.ts`, read from the `sidebarGroups` and `sidebarItems` of the sections' directory data files), the text in a column of at most 43rem, and the page's headings on the right (`tableOfContents.ts`, followed in the browser by `src/js/pageToc.ts`). The blog is `BlogList` and `BlogPost`. A page listed in no sidebar still renders, without a highlighted entry, so add new pages to the section's JSON file.
- The search crawler (`.github/workflows/algolia-crawler-config.json`) reads titles and text from `.content`. Keep the `h1` and the text inside an element with that class, and navigation lists outside of it.
- Dark mode gives the colors of Tailwind's palette dark values (`html.dark` in `src/palette.pcss`); nothing is inverted. Markup uses the plain color classes and needs no `dark:` variants: `text-gray-700`, `bg-white`, `border-gray-200` and `bg-blue-100` adapt on their own. Three rules to know:
  - Inside a `dark:` variant a color has its dark value too, so `dark:text-gray-200` is dark text. A `dark:` variant is for what is not a palette color (`dark:invert`, `dark:hidden`).
  - `text-white` stays white and a dark shade used as a background (`bg-blue-600`) keeps its color, so a solid button reads on both pages. `bg-white` is the page's surface, which is dark on the dark page; `stroke-surface` and `fill-surface` are the same color for SVG.
  - A part that must look the same on both pages, such as the white card under the sponsors' logos, writes its colors as values: `bg-[#fff] text-[#101828]`.
- What does not take its colors from the palette has its own dark rules in `src/app.pcss`: DocSearch, littlefoot footnotes, form fields, Shiki code blocks. The editors pick their theme in `src/js/editor/githubTheme.ts`. After a change of colors, look at the page in both themes.
- Documentation text written in a template uses `H2` and `CodeBlock` from `src/_tsx/Prose.tsx`, which render like Markdown headings and fenced code. Longer prose belongs in a `.md` page with a layout (see `src/merch-terms.md`).
- In JavaScript templates, permalinks with `{{ }}` are not rendered; use a function such as ``permalink: (data: Data) => `/error-identifiers/${data.group.prefix}.html` ``. The directory data files give Markdown pages `{{ page.filePathStem }}` permalinks, because Markdown renders them.
- **Kita does not escape text.** Put `safe` on the element around dynamic text, use `escapeHtml()` where an element also contains other elements, and `{html as 'safe'}` for trusted HTML such as rendered Markdown. Attributes are escaped. `npm run check` runs `xss-scan`, which reports any dynamic text left unescaped.
- JSX drops whitespace at line breaks, so write a space that renders, such as between words or inline badges, as `{' '}`. Spaces next to icons, images, and items of flex containers render nothing and are left out.

## TSX Templates

Interactive UI is written as TSX in `src/js/*.tsx` and rendered by TKO's `@tko/build.reference` (`ko.jsx`), never as `data-bind` strings in page templates:

- Each widget is a component: a `ko.Component` subclass that is its own view model, with a `get template()` returning TSX and a `static override readonly customElementName` (set it explicitly: minification renames classes). Subscribe with `this.subscribe(observable, callback)` and create computeds that read other components' state with `this.computed()`, so they are disposed with the component; `koDescendantsComplete()` runs once the template is in the document. Large view models keep the template in a function in a separate `.tsx` file (`PlaygroundViewModel` → `playgroundTemplate()` in `Playground.tsx`).
- The page template renders a placeholder element; `mountComponent(id, Component, params)` from `src/js/tsx.ts` replaces it with the component (the placeholder stays if the constructor throws). `mount(id, template)` does the same for a template without its own state. Never apply bindings to the whole page: `@tko/build.reference` would turn `{{ … }}` in documentation text into bindings.
- Bindings are `ko-*` attributes whose values are TypeScript expressions, e.g. `ko-text={vm.title}`, `ko-click={() => vm.save()}`. Pass observables, not their values; derived values need a `ko.pureComputed`. Use `when(condition, template)` for conditional parts and a `ko.pureComputed` that maps an array for lists.
- `src/js/jsx.d.ts` types the allowed attributes and bindings, so `npm run check` (tsc) rejects wrong values; the `tko/known-bindings` ESLint rule rejects misspelled binding names. Custom binding handlers declare their binding by augmenting `KoCustomBindings`.
- Server-rendered content that only needs to be shown or hidden (the mobile menu) stays in the page templates and gets typed bindings through `bindElement(id, bindings)`.
- Images used in TSX must be imported so that Vite fingerprints them (see `src/js/Merch.tsx`).

## Eleventy Configuration

Configured in `.eleventy.js`:
- Input: `src/`, Output: `tmp/`, Layouts dir: `_layouts`
- Markdown renderer (`src/_tsx/markdown.ts`) with Shiki syntax highlighting. Code blocks name their language, or `diff-<language>` for a change whose lines start with `+`, `-` or a space; an unknown language or a non-breaking space in code fails the build. NEON has its own grammar in `src/_tsx/neon.ts`.
- After the build, `src/_tsx/contentChecks.ts` checks the generated pages: internal links and their anchors, and the configuration of the interactive code examples (identifier explorer, type inference demo). A problem fails `npm run build` and is a warning in `npm run watch`.
- Mermaid diagram rendering and line chart placeholders, in the build-time browser shared with social image generation (`src/_tsx/buildBrowser.ts`)
- The RSS feed (`src/rss.xml.11ty.ts`) is an Atom feed generated with the `feed` package

## Verifying Changes

Run `npm run test:visual` to execute Playwright visual regression tests. These tests compare screenshots against baseline snapshots stored in `visual-tests/`. If changes are intentional, update snapshots with `npm run test:visual:update`.

When making changes, build with `npm run build` and compare the `dist/` directory before and after. Some differences are expected (hashed filenames, minor whitespace) but:
- No whole sections of generated HTML should disappear
- The website should still look the same visually
- Check that pages render correctly, not just that the build succeeds

### Playwright Screenshots for UI Development

When working on visual UI changes (especially the playground), use Playwright to take screenshots and iterate on the design. The dev server runs at `http://localhost:5173` (started via `npm run watch`). Use Node.js scripts with `@playwright/test` (installed in the project) like this:

```js
node -e "
const { chromium } = require('@playwright/test');
(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  await page.goto('http://localhost:5173/try');
  await page.waitForTimeout(2000);
  // Interact with the page (click buttons, open dialogs, etc.)
  await page.click('button:has-text(\"Options\")');
  await page.waitForTimeout(500);
  await page.screenshot({ path: '/tmp/screenshot.png' });
  await browser.close();
})();
"
```

Also check the browser console for errors:

```js
page.on('console', msg => { if (msg.type() === 'error') console.log(msg.text()); });
page.on('pageerror', err => console.log(err.message));
```

Take screenshots at multiple viewport sizes (desktop 1280x900, mobile 375x812) to verify responsive layouts. Read the screenshot images to visually inspect the result, then adjust code and re-screenshot as needed.
