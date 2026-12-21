// Types for the packages that ship none.

declare module 'markdown-it-abbr' {
	import type { PluginSimple } from 'markdown-it';

	const abbr: PluginSimple;
	export default abbr;
}
