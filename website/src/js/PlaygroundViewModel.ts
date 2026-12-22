import ko from '@tko/build.reference';
import {PHPStanError} from './PHPStanError';
import $ from 'jquery';
import {PlaygroundTabViewModel} from './PlaygroundTabViewModel';
import linkifyStr from 'linkify-string';
import {slugify} from './utils';
import {EditorView} from '@codemirror/view';
import {diff} from '@codemirror/merge';
import {historyField} from '@codemirror/commands';
import {XRayData} from './XRayData';
import defaultCode from './data/playground-default.php?raw';
import defaultResponse from './data/playground-default.json';
import {goToLine} from './editor/goToLine';
import {isXRayAvailable, xrayUnavailable} from './editor/xray';
import {playgroundTemplate} from './Playground';

declare const __PAGES_JSON__: Record<string, string>;
const pages = __PAGES_JSON__;

const optionDefaults = {
	// legacy options that existed for a long time
	strictRules: false,
	bleedingEdge: false,
	treatPhpDocTypesAsCertain: true,

	// new options - we made the options modal dialog for them
	inferPrivatePropertyTypeFromConstructor: true,
	rememberPossiblyImpureFunctionValues: true,
	checkBenevolentUnionTypes: false,
	projectType: 'open',
	// replaced by projectType, shown only while it is on (in older shared snippets)
	checkTooWideTypesInProtectedAndPublicMethods: false,
	implicitThrows: true,
	missingCheckedExceptionInThrows: false,
	reportUncheckedExceptionDeadCatch: true,
	uncheckedExceptionClasses: '',
	checkedExceptionClasses: '',
	tooWideImplicitThrowType: false,
	reportUnsafeArrayStringKeyCasting: 'null',
};

type OptionName = keyof typeof optionDefaults;
const optionKeys = Object.keys(optionDefaults) as OptionName[];
const defaultValues = Object.values(optionDefaults);

// The code in a saved playground state.
function docOf(saved: any): string {
	return Array.isArray(saved.editorState.doc) ? saved.editorState.doc.join('\n') : saved.editorState.doc;
}

export const apiBaseUrl: string = import.meta.env.VITE_PLAYGROUND_API ?? 'https://api.phpstan.org';

// A result tab as the API returns it and as it is saved in the history state.
interface TabData {
	errors: PHPStanError[];
	title: string;
	xray?: XRayData;
	fixedCode?: string;
}

// A snippet with a URL: loaded from /r/… or shared. Its URL is shown whenever
// the code and the settings are these again, with its stored result.
interface Snippet {
	code: string;
	settings: string;
	tabs: PlaygroundTabViewModel[];
	upToDateTabs: PlaygroundTabViewModel[] | null;
}

// The playground on /try and /r/…: the editor, the options and the results.
// Shows a spinner until the code and results to start with are loaded.
export class PlaygroundViewModel extends ko.Component {
	static override readonly customElementName = 'playground';

	readonly loaded: ko.Observable<boolean>;

	code: ko.Observable<string>;
	codeDelayed: ko.Computed<string>;
	shareText: ko.Observable<string>;
	legacyResult: ko.Observable<string | null>;

	tabs: ko.ObservableArray<PlaygroundTabViewModel>;
	currentTabIndex: ko.Observable<number | null>;
	currentTab: ko.PureComputed<PlaygroundTabViewModel | null>;
	// The PHP version of the tab the visitor chose, which stays shown when another result
	// groups the versions differently. The newest one while null.
	private phpVersion: string | null;

	upToDateTabs: ko.Observable<PlaygroundTabViewModel[] | null>;

	// The code with the fixable errors of the shown result fixed, null when there is nothing to fix.
	fixedCode: ko.PureComputed<string | null>;
	// The code before and after the fix, while the fix dialog is open.
	fixDiff: ko.Observable<{original: string; fixed: string} | null>;

	level: ko.Observable<string>;
	strictRules: ko.Observable<boolean>;
	bleedingEdge: ko.Observable<boolean>;
	treatPhpDocTypesAsCertain: ko.Observable<boolean>;
	inferPrivatePropertyTypeFromConstructor: ko.Observable<boolean>;
	rememberPossiblyImpureFunctionValues: ko.Observable<boolean>;
	checkBenevolentUnionTypes: ko.Observable<boolean>;
	projectType: ko.Observable<string>;
	checkTooWideTypesInProtectedAndPublicMethods: ko.Observable<boolean>;
	// Keeps the checkbox shown when it is turned off in the open options dialog.
	showCheckTooWideTypes: ko.Observable<boolean>;
	implicitThrows: ko.Observable<boolean>;
	missingCheckedExceptionInThrows: ko.Observable<boolean>;
	reportUncheckedExceptionDeadCatch: ko.Observable<boolean>;
	uncheckedExceptionClasses: ko.Observable<string>;
	checkedExceptionClasses: ko.Observable<string>;
	tooWideImplicitThrowType: ko.Observable<boolean>;
	reportUnsafeArrayStringKeyCasting: ko.Observable<string>;

	changedOptionsCount: ko.PureComputed<number>;
	isNotDefaults: ko.PureComputed<boolean>;

	isLoading: ko.Observable<boolean>;
	isSharing: ko.Observable<boolean>;
	xhr: JQuery.jqXHR | null;
	shareXhr: JQuery.jqXHR | null;
	resultXhr: JQuery.jqXHR | null;

	// AST X-Ray toggle (deliberately not remembered: not in localStorage nor in
	// the history state) and the request that fetches the data for results that
	// don't carry it (old share URLs, restored state).
	xrayEnabled: ko.Observable<boolean>;
	xrayLoading: ko.Observable<boolean>;
	xrayBusy: ko.PureComputed<boolean>;
	xrayXhr: JQuery.jqXHR | null;
	id: ko.Observable<string | null>;
	resultUrl: string | null;
	sampleUrl: string | null;
	hasServerError: ko.Observable<boolean>;

	editorView: EditorView | null;
	snippets: Map<string, Snippet>;
	restoredEditorState: any | null;
	// Loading the page again for another history entry, which must keep what it saved.
	private reloading = false;

	linkify: typeof linkifyStr;

	slugify: typeof slugify;

	// All option observables in the same order as optionDefaults
	private allOptions: ko.Observable<any>[];
	private optionsSnapshot: any[] | null;

	// New option entries for save/restore/API (excludes the three legacy top-level ones)
	private newOptionEntries: [string, ko.Observable<any>][];

	constructor({urlPath, loaded}: {urlPath: string; loaded: ko.Observable<boolean>}) {
		super();

		this.loaded = loaded;
		this.code = ko.observable('');
		this.codeDelayed = ko.pureComputed(this.code).extend({
			notify: 'always',
			rateLimit: {timeout: 500, method: 'notifyWhenChangesStop'},
		});
		this.shareText = ko.observable('Share');
		this.legacyResult = ko.observable(null);

		// @ts-ignore TS2322
		this.tabs = ko.observableArray([]);
		this.currentTabIndex = ko.observable(null);
		this.currentTab = ko.pureComputed(() => {
			const index = this.currentTabIndex();
			if (index === null) {
				return null;
			}

			// The index can briefly point past the end while tabs are replaced.
			return this.tabs()[index] ?? null;
		});
		this.phpVersion = null;

		this.upToDateTabs = ko.observable(null);

		this.level = ko.observable('10');
		this.strictRules = ko.observable<boolean>(optionDefaults.strictRules);
		this.bleedingEdge = ko.observable<boolean>(optionDefaults.bleedingEdge);
		this.treatPhpDocTypesAsCertain = ko.observable<boolean>(optionDefaults.treatPhpDocTypesAsCertain);
		this.inferPrivatePropertyTypeFromConstructor = ko.observable<boolean>(optionDefaults.inferPrivatePropertyTypeFromConstructor);
		this.rememberPossiblyImpureFunctionValues = ko.observable<boolean>(optionDefaults.rememberPossiblyImpureFunctionValues);
		this.checkBenevolentUnionTypes = ko.observable<boolean>(optionDefaults.checkBenevolentUnionTypes);
		this.projectType = ko.observable<string>(optionDefaults.projectType);
		this.checkTooWideTypesInProtectedAndPublicMethods = ko.observable<boolean>(optionDefaults.checkTooWideTypesInProtectedAndPublicMethods);
		this.showCheckTooWideTypes = ko.observable<boolean>(false);
		this.implicitThrows = ko.observable<boolean>(optionDefaults.implicitThrows);
		this.missingCheckedExceptionInThrows = ko.observable<boolean>(optionDefaults.missingCheckedExceptionInThrows);
		this.reportUncheckedExceptionDeadCatch = ko.observable<boolean>(optionDefaults.reportUncheckedExceptionDeadCatch);
		this.uncheckedExceptionClasses = ko.observable<string>(optionDefaults.uncheckedExceptionClasses);
		this.checkedExceptionClasses = ko.observable<string>(optionDefaults.checkedExceptionClasses);
		this.tooWideImplicitThrowType = ko.observable<boolean>(optionDefaults.tooWideImplicitThrowType);
		this.reportUnsafeArrayStringKeyCasting = ko.observable<string>(optionDefaults.reportUnsafeArrayStringKeyCasting);

		this.allOptions = optionKeys.map((key) => this[key] as ko.Observable<any>);
		this.newOptionEntries = optionKeys.slice(3).map((key) => [key, this[key] as ko.Observable<any>] as [string, ko.Observable<any>]);

		this.optionsSnapshot = null;

		this.changedOptionsCount = ko.pureComputed(() => {
			return this.allOptions.filter((o, i) => o() !== defaultValues[i]).length;
		});

		this.isNotDefaults = ko.pureComputed(() => {
			return this.changedOptionsCount() > 0;
		});

		this.isLoading = ko.observable<boolean>(false);
		this.hasServerError = ko.observable<boolean>(false);
		this.fixedCode = ko.pureComputed(() => {
			// After a failed analysis the tabs are still those of the code before it.
			if (this.isLoading() || this.hasServerError() || this.legacyResult() !== null) {
				return null;
			}

			return this.currentTab()?.fixedCode ?? null;
		});
		this.fixDiff = ko.observable(null);
		this.isSharing = ko.observable<boolean>(false);
		this.xhr = null;
		this.shareXhr = null;
		this.resultXhr = null;
		this.xrayEnabled = ko.observable<boolean>(false);
		this.xrayLoading = ko.observable<boolean>(false);
		this.xrayBusy = ko.pureComputed(() => this.xrayLoading() || this.isLoading());
		this.xrayXhr = null;
		// Off when the window gets too narrow for it.
		xrayUnavailable?.addEventListener('change', () => {
			if (!isXRayAvailable()) {
				this.xrayEnabled(false);
			}
		});
		this.editorView = null;
		this.snippets = new Map();
		this.restoredEditorState = null;

		const legacyHashMatch = /^\/r\/([a-f0-9]{32})$/.exec(urlPath);
		let resultUrl = null;
		let sampleUrl: string | null = null;
		let id: string | null = null;
		if (legacyHashMatch !== null) {
			id = legacyHashMatch[1];
			resultUrl = apiBaseUrl + '/legacyResult?id=' + id;
		}

		const hashMatch = /^\/r\/([0-9A-F]{8}-[0-9A-F]{4}-4[0-9A-F]{3}-[89AB][0-9A-F]{3}-[0-9A-F]{12})$/i.exec(urlPath);
		if (hashMatch !== null) {
			id = hashMatch[1];
			resultUrl = apiBaseUrl + '/result?id=' + id;
			sampleUrl = apiBaseUrl + '/sample?id=' + id;
		}

		this.resultUrl = resultUrl;
		this.sampleUrl = sampleUrl;

		this.id = ko.observable(id);
		this.subscribe(this.id, (value) => {
			if (value === null) {
				window.history.replaceState(window.history.state, '', '/try');
			} else {
				window.history.replaceState(window.history.state, '', '/r/' + value);
			}
		});

		this.linkify = (text: string) => {
			return linkifyStr(text, {
				className: () => 'underline hover:no-underline',
				target: '_blank',
				format: (value, type) => {
					if (type === 'url' && value.startsWith('https://phpstan.org/')) {
						const path = value.substring('https://phpstan.org'.length);
						if (path in pages) {
							return pages[path];
						}
					}
					return value;
				},
			}).replace('%configurationFile%', '<a class="underline hover:no-underline" target="_blank" href="/config-reference">configuration file</a>').replace(/([^>\r\n]?)(\r\n|\n\r|\r|\n)/g, '$1' + '<br/>' + '$2');
		};

		this.slugify = slugify;
	}

	get template(): JSX.Element {
		return playgroundTemplate(this);
	}

	koDescendantsComplete(): void {
		this.init();
	}

	// --- Options dialog ---

	openOptions(): void {
		this.optionsSnapshot = this.allOptions.map((o) => o());
		this.showCheckTooWideTypes(this.checkTooWideTypesInProtectedAndPublicMethods());
		const dialog = document.getElementById('optionsDialog') as HTMLDialogElement;
		dialog.showModal();
	}

	applyOptions(): void {
		const changed = this.hasOptionsChangedFromSnapshot();
		this.optionsSnapshot = null;
		(document.getElementById('optionsDialog') as HTMLDialogElement).close();
		if (changed) {
			this.doInstantAnalyse();
		}
	}

	cancelOptions(): void {
		if (this.optionsSnapshot) {
			this.allOptions.forEach((o, i) => o(this.optionsSnapshot![i]));
		}
		this.optionsSnapshot = null;
		(document.getElementById('optionsDialog') as HTMLDialogElement).close();
	}

	resetOptionsToDefaults(): void {
		this.allOptions.forEach((o, i) => o(defaultValues[i]));
	}

	isNonDefault(name: OptionName): ko.PureComputed<boolean> {
		return ko.pureComputed(() => (this[name] as ko.Observable<any>)() !== optionDefaults[name]);
	}

	handleOptionsBackdropClick(_: PlaygroundViewModel, event: Event): boolean {
		const dialog = document.getElementById('optionsDialog') as HTMLDialogElement;
		if (event.target === dialog) {
			if (!this.hasOptionsChangedFromSnapshot()) {
				this.optionsSnapshot = null;
				dialog.close();
			}
			return false;
		}
		return true;
	}

	private hasOptionsChangedFromSnapshot(): boolean {
		if (!this.optionsSnapshot) return false;
		return this.allOptions.some((o, i) => o() !== this.optionsSnapshot![i]);
	}

	private getApiOptions(): Record<string, any> {
		const parseClasses = (s: string): string[] =>
			s.split('\n').map((l) => l.trim().replace(/^\\+/, '')).filter((l) => l.length > 0);
		const opts: Record<string, any> = {};
		for (const [key, obs] of this.newOptionEntries) {
			opts[key] = obs();
		}
		opts.uncheckedExceptionClasses = parseClasses(this.uncheckedExceptionClasses());
		opts.checkedExceptionClasses = parseClasses(this.checkedExceptionClasses());
		opts.reportUnsafeArrayStringKeyCasting = opts.reportUnsafeArrayStringKeyCasting === 'null' ? null : opts.reportUnsafeArrayStringKeyCasting;
		return opts;
	}

	private getOptionsState(): Record<string, any> {
		const state: Record<string, any> = {};
		for (const [key, obs] of this.newOptionEntries) {
			state[key] = obs();
		}
		return state;
	}

	private restoreOptionsState(opts: Record<string, any>): void {
		for (const [key, obs] of this.newOptionEntries) {
			if (key in opts) {
				let value = opts[key];
				// API returns arrays for exception classes, convert to newline-separated strings
				if ((key === 'uncheckedExceptionClasses' || key === 'checkedExceptionClasses') && Array.isArray(value)) {
					value = value.join('\n');
				}
				// API returns null for reportUnsafeArrayStringKeyCasting, convert to 'null' string for radio binding
				if (key === 'reportUnsafeArrayStringKeyCasting' && value === null) {
					value = 'null';
				}
				obs(value);
			}
		}
	}

	// --- Fix dialog ---

	openFix(): void {
		const fixed = this.fixedCode();
		if (fixed === null) {
			return;
		}
		this.fixDiff({original: this.code(), fixed});
		(document.getElementById('fixDialog') as HTMLDialogElement).showModal();
	}

	closeFix(): void {
		(document.getElementById('fixDialog') as HTMLDialogElement).close();
	}

	// Edits only the changed parts of the code, so the cursor stays put and undo brings the code back.
	applyFix(): void {
		const fix = this.fixDiff();
		this.closeFix();
		const view = this.editorView;
		if (fix === null || view?.state.doc.toString() !== fix.original) {
			return;
		}
		view.dispatch({
			changes: diff(fix.original, fix.fixed).map((change) => ({
				from: change.fromA,
				to: change.toA,
				insert: fix.fixed.slice(change.fromB, change.toB),
			})),
			userEvent: 'input.fix',
		});
		view.focus();
	}

	handleFixBackdropClick(_: PlaygroundViewModel, event: Event): boolean {
		if (event.target === event.currentTarget) {
			this.closeFix();
			return false;
		}
		return true;
	}

	// --- AST X-Ray ---

	onXRayToggle(enabled: boolean): void {
		this.xrayEnabled(enabled);
		this.ensureXRay();
	}

	// Fetch X-Ray data when the toggle is on and the shown result has none.
	ensureXRay(): void {
		if (!this.xrayEnabled() || !isXRayAvailable()) {
			return;
		}
		const tab = this.currentTab();
		if (tab?.xray() !== null || this.xrayXhr !== null) {
			return;
		}
		this.fetchXRay();
	}

	private fetchXRay(): void {
		const tabs = this.tabs();
		const code = this.code();
		this.xrayLoading(true);
		this.xrayXhr = $.ajax({
			type: 'POST',
			url: apiBaseUrl + '/analyse',
			dataType: 'json',
			data: JSON.stringify({
				code,
				level: this.level(),
				strictRules: this.strictRules(),
				bleedingEdge: this.bleedingEdge(),
				treatPhpDocTypesAsCertain: this.treatPhpDocTypesAsCertain(),
				options: this.getApiOptions(),
				saveResult: false,
			}),
			contentType: 'application/json',
		}).done((data) => {
			if (this.code() !== code || this.tabs() !== tabs) {
				return;
			}
			const fresh: {xray?: XRayData}[] = data.tabs ?? [];
			if (fresh.length === 0) {
				return;
			}
			// A stored result was grouped into tabs by an older PHPStan; when the
			// grouping still matches, pair the tabs up, otherwise use the newest.
			tabs.forEach((tab, i) => {
				const source = fresh.length === tabs.length ? fresh[i] : fresh[0];
				if (tab.xray() === null) {
					tab.xray(source.xray ?? fresh[0].xray ?? null);
				}
			});
		}).always(() => {
			this.xrayXhr = null;
			this.xrayLoading(false);
		});
	}

	// --- Core ---

	switchTab(index: number): void {
		this.currentTabIndex(index);
		this.phpVersion = this.tabs()[index]?.newestVersion ?? null;
	}

	// Left, Right, Home and End move between the tabs.
	onTabKeyDown(event: KeyboardEvent): boolean {
		const last = this.tabs().length - 1;
		const index = this.currentTabIndex() ?? 0;
		const target = {
			ArrowLeft: index === 0 ? last : index - 1,
			ArrowRight: index === last ? 0 : index + 1,
			Home: 0,
			End: last,
		}[event.key];
		if (target === undefined) {
			return true;
		}
		this.switchTab(target);
		document.getElementById(`result-tab-${target}`)?.focus();
		return false;
	}

	// Shows a result, on the tab with the PHP version the visitor chose.
	private showTabs(tabs: PlaygroundTabViewModel[]): void {
		const version = this.phpVersion;
		const index = version === null ? -1 : tabs.findIndex((tab) => tab.includesVersion(version));
		this.tabs(tabs);
		this.currentTabIndex(Math.max(index, 0));
	}

	// The row of tabs scrolls on its own when it is wider than the screen.
	private revealCurrentTab(): void {
		window.requestAnimationFrame(() => {
			const tab = document.getElementById(`result-tab-${this.currentTabIndex()}`);
			const row = document.getElementById('result-tabs');
			if (tab !== null && row !== null) {
				row.scrollLeft = tab.offsetLeft - (row.clientWidth - tab.offsetWidth) / 2;
			}
		});
	}

	isActiveTab(index: number): boolean {
		return index === this.currentTabIndex();
	}

	preanalyse(): void {
		this.id(null);
		this.hasServerError(false);
		this.abortRequests();
		this.isLoading(true);
	}

	private abortRequests(): void {
		if (this.xhr !== null) {
			this.xhr.abort();
			this.xhr = null;
		}
		if (this.shareXhr !== null) {
			this.shareXhr.abort();
			this.shareXhr = null;
		}
		if (this.resultXhr !== null) {
			this.resultXhr.abort();
			this.resultXhr = null;
		}
		if (this.xrayXhr !== null) {
			this.xrayXhr.abort();
			this.xrayXhr = null;
		}
	}

	analyse(saveResult: boolean): JQuery.jqXHR {
		this.xhr = $.ajax({
			type: 'POST',
			url: apiBaseUrl + '/analyse',
			dataType: 'json',
			data: JSON.stringify({
				code: this.code(),
				level: this.level(),
				strictRules: this.strictRules(),
				bleedingEdge: this.bleedingEdge(),
				treatPhpDocTypesAsCertain: this.treatPhpDocTypesAsCertain(),
				options: this.getApiOptions(),
				saveResult,
			}),
			contentType: 'application/json',
		}).done((data) => {
			// Saved below: the result is for this code and these settings now.
			this.isLoading(false);
			this.hasServerError(false);
			this.showTabs(this.createTabs(data.tabs));
			this.legacyResult(null);
			this.upToDateTabs(null);
			this.savePlaygroundState();
			this.ensureXRay();
		}).fail((xhr, textStatus) => {
			if (textStatus === 'abort') {
				return;
			}

			this.hasServerError(true);
		}).always(() => {
			this.isLoading(false);
		});

		return this.xhr;
	}

	share(): void {
		if (this.id() !== null) {
			this.copyId();
			return;
		}
		this.isSharing(true);
		this.analyse(true).done((data) => {
			this.id(data.id);
			this.snippets.set(data.id, {code: this.code(), settings: this.settings(), tabs: this.tabs().slice(), upToDateTabs: null});
			this.copyId();
			this.savePlaygroundState();

			const anyWindow = window as any;
			if (typeof anyWindow.fathom !== 'undefined') {
				anyWindow.fathom.trackGoal('N702LGVH', 0);
			}
		}).always(() => {
			this.isSharing(false);
		});
	}

	copyId(): void {
		// @ts-ignore TS2339
		if (typeof window.navigator.share !== 'undefined') {
			// @ts-ignore TS2339
			window.navigator.share({url: window.location.href}).catch((e: unknown) => {
				// the user dismissed the share sheet
				if (e instanceof DOMException && e.name === 'AbortError') {
					return;
				}
				throw e;
			});
			return;
		}
		if (typeof window.navigator.clipboard !== 'undefined') {
			window.navigator.clipboard.writeText(window.location.href).then(() => {
				this.shareText('Copied!');
				window.setTimeout(() => {
					this.shareText('Share');
				}, 2000);
			}, () => {
				// e.g. the document lost focus while the snippet was being saved; the URL is in the address bar anyway
			});
			return;
		}
	}

	grabEditorView(): void {
		const el = document.getElementById('playground-editor');
		if (el) {
			this.editorView = ko.utils.domData.get(el, 'codeMirror') ?? null;
		}
	}

	goToLine(line: number): void {
		if (this.editorView !== null) {
			goToLine(this.editorView, line);
		}
	}

	// The level and the options, which a snippet's URL stands for too.
	private settings(): string {
		return JSON.stringify([this.level(), ...this.allOptions.map((o) => o())]);
	}

	// Shows the snippet with the current code and settings, if there is one:
	// its URL and its stored result, without analysing it again.
	private restoreSnippet(): boolean {
		const code = this.code();
		const settings = this.settings();
		for (const [id, snippet] of this.snippets) {
			if (snippet.code !== code || snippet.settings !== settings) {
				continue;
			}

			this.abortRequests();
			this.isLoading(false);
			this.hasServerError(false);
			this.id(id);
			this.showTabs(snippet.tabs);
			this.legacyResult(null);
			this.upToDateTabs(snippet.upToDateTabs);
			this.ensureXRay();
			return true;
		}

		return false;
	}

	private doInstantAnalyse(): void {
		if (this.restoreSnippet()) {
			return;
		}
		this.preanalyse();
		this.analyse(false);
	}

	retry(): void {
		// The snippet of the URL did not load, so there is no code to analyse.
		if (this.id() !== null) {
			window.location.reload();
			return;
		}
		this.doInstantAnalyse();
	}

	startAcceptingChanges(): void {
		// Also when an analysis is still to come: the code is restored and
		// analysed when the visitor comes back.
		window.addEventListener('beforeunload', () => {
			if (!this.reloading) {
				this.savePlaygroundState();
			}
		});
		window.addEventListener('popstate', () => {
			this.onPopState();
		});

		this.subscribe(this.code, () => {
			if (!this.restoreSnippet()) {
				this.preanalyse();
			}
		});
		this.subscribe(this.codeDelayed, () => {
			if (this.id() !== null) {
				return;
			}
			this.analyse(false).done(() => {
				const anyWindow = window as any;
				if (typeof anyWindow.fathom !== 'undefined') {
					anyWindow.fathom.trackGoal('BGQV3HAP', 0);
				}
			});
		});

		this.subscribe(this.currentTab, () => this.revealCurrentTab());
		this.revealCurrentTab();

		this.subscribe(this.level, () => {
			this.doInstantAnalyse();
		});

		// Esc key on dialog: revert and close
		const dialog = document.getElementById('optionsDialog');
		if (dialog) {
			dialog.addEventListener('cancel', (e) => {
				e.preventDefault();
				this.cancelOptions();
			});
		}
		// Closed by any means, also by Esc: the diff view goes away with it.
		document.getElementById('fixDialog')?.addEventListener('close', () => {
			this.fixDiff(null);
		});

		this.ensureXRay();
	}

	showUpToDateTabs(): void {
		const tabs = this.upToDateTabs();
		if (tabs === null) {
			return;
		}

		// The latest result gets its own history entry, so going back shows the
		// snippet's URL and its stored result again.
		this.savePlaygroundState();
		window.history.pushState(null, '', '/try');

		this.showTabs(tabs);
		this.legacyResult(null);
		this.upToDateTabs(null);
		this.id(null);
		this.ensureXRay();
		this.savePlaygroundState();
	}

	// Back or forward between the entries of this page (see showUpToDateTabs).
	// With the same code and settings only the result differs; otherwise the
	// page is loaded again, which restores the editor from the entry too.
	private onPopState(): void {
		const saved = PlaygroundViewModel.loadSavedState();
		if (saved === null || saved.analysing === true || docOf(saved) !== this.code() || JSON.stringify(saved.settings) !== JSON.stringify(this.settingsState())) {
			this.reloading = true;
			window.location.reload();
			return;
		}

		this.abortRequests();
		this.isLoading(false);
		this.hasServerError(false);
		this.id(saved.id);
		this.tabs(this.createTabs(saved.tabs));
		this.currentTabIndex(saved.currentTabIndex);
		this.phpVersion = saved.phpVersion ?? null;
		this.legacyResult(saved.legacyResult);
		this.upToDateTabs(saved.upToDateTabs ? this.createTabs(saved.upToDateTabs) : null);
		this.ensureXRay();
	}

	private settingsState(): Record<string, any> {
		return {
			level: this.level(),
			strictRules: this.strictRules(),
			bleedingEdge: this.bleedingEdge(),
			treatPhpDocTypesAsCertain: this.treatPhpDocTypesAsCertain(),
			options: this.getOptionsState(),
		};
	}

	savePlaygroundState(): void {
		if (!this.editorView) return;
		const editorState = this.editorView.state.toJSON({history: historyField});
		const build = (withXRay: boolean) => {
			const tab = (t: PlaygroundTabViewModel): TabData => {
				const data: TabData = {errors: t.errors, title: t.title};
				const xray = t.xray();
				if (withXRay && xray !== null) {
					data.xray = xray;
				}
				if (t.fixedCode !== null) {
					data.fixedCode = t.fixedCode;
				}
				return data;
			};
			return {
				editorState,
				settings: this.settingsState(),
				tabs: this.tabs().map(tab),
				currentTabIndex: this.currentTabIndex(),
				phpVersion: this.phpVersion,
				legacyResult: this.legacyResult(),
				upToDateTabs: this.upToDateTabs()?.map(tab) ?? null,
				snippets: Object.fromEntries(
					[...this.snippets].map(([k, v]) => [k, {
						code: v.code,
						settings: v.settings,
						tabs: v.tabs.map(tab),
						upToDateTabs: v.upToDateTabs?.map(tab) ?? null,
					}]),
				),
				id: this.id(),
				// The shown result is not for this code or these settings.
				analysing: this.isLoading() || this.hasServerError(),
			};
		};
		try {
			window.history.replaceState(build(true), '', window.location.pathname);
		} catch {
			// Browsers cap the size of a history entry; the X-Ray data is the
			// bulk of it and can be fetched again, the rest cannot.
			window.history.replaceState(build(false), '', window.location.pathname);
		}
	}

	static loadSavedState(): any | null {
		const state = window.history.state;
		if (state && typeof state.editorState === 'object' && state.editorState !== null) {
			return state;
		}
		return null;
	}

	init(): void {
		const saved = PlaygroundViewModel.loadSavedState();
		if (saved) {
			this.code(docOf(saved));
			this.level(saved.settings.level);
			this.strictRules(saved.settings.strictRules);
			this.bleedingEdge(saved.settings.bleedingEdge);
			this.treatPhpDocTypesAsCertain(saved.settings.treatPhpDocTypesAsCertain);
			if (saved.settings.options) {
				this.restoreOptionsState(saved.settings.options);
			}
			this.id(saved.id);
			this.restoredEditorState = saved.editorState;

			this.tabs(this.createTabs(saved.tabs));
			this.currentTabIndex(saved.currentTabIndex);
			this.phpVersion = saved.phpVersion ?? null;
			this.legacyResult(saved.legacyResult);
			this.upToDateTabs(saved.upToDateTabs ? this.createTabs(saved.upToDateTabs) : null);

			// Saved before snippets were remembered with their code: their URL is not restored.
			for (const [key, value] of Object.entries<any>(saved.snippets ?? {})) {
				this.snippets.set(key, {
					code: value.code,
					settings: value.settings,
					tabs: this.createTabs(value.tabs),
					upToDateTabs: value.upToDateTabs ? this.createTabs(value.upToDateTabs) : null,
				});
			}

			this.loaded(true);
			this.grabEditorView();
			this.startAcceptingChanges();
			if (saved.analysing === true) {
				this.preanalyse();
				this.analyse(false);
			}
			return;
		}

		if (this.sampleUrl !== null && this.resultUrl !== null) {
			const originalId = this.id();
			$.get(this.sampleUrl).done((data) => {
				this.code(data.code);

				let tabs;
				if (typeof data.tabs !== 'undefined') {
					tabs = this.createTabs(data.tabs);
				} else {
					tabs = this.createTabs([{errors: data.errors, title: 'PHP 7.4'}]);
				}
				this.tabs(tabs);
				this.currentTabIndex(0);
				this.legacyResult(null);
				this.upToDateTabs(null);
				this.level(data.level);
				this.strictRules(data.config.strictRules);
				this.bleedingEdge(data.config.bleedingEdge);
				this.treatPhpDocTypesAsCertain(data.config.treatPhpDocTypesAsCertain);
				if (data.config.options) {
					this.restoreOptionsState(data.config.options);
				}

				// CodeMirror normalizes line breaks, so this is the code an undo comes back to.
				const snippet: Snippet = {code: data.code.replace(/\r\n?/g, '\n'), settings: this.settings(), tabs, upToDateTabs: null};
				this.snippets.set(originalId!, snippet);

				this.loaded(true);
				this.grabEditorView();
				this.startAcceptingChanges();
				this.savePlaygroundState();

				this.resultXhr = $.get(this.resultUrl!).done((resultData) => {
					if (this.id() !== originalId) {
						return;
					}

					let savedTabs;
					if (typeof resultData.tabs !== 'undefined') {
						savedTabs = this.createTabs(resultData.tabs);
					} else {
						savedTabs = this.createTabs([{errors: resultData.errors, title: 'PHP 7.4'}]);
					}
					const upToDateTabs = this.createTabs(resultData.upToDateTabs);

					if (this.areTabsDifferent(savedTabs, upToDateTabs)) {
						snippet.tabs = savedTabs;
						snippet.upToDateTabs = upToDateTabs;
					} else {
						snippet.tabs = upToDateTabs;
						snippet.upToDateTabs = null;
					}
					this.showTabs(snippet.tabs);
					this.upToDateTabs(snippet.upToDateTabs);
					this.savePlaygroundState();
				});
			}).fail(() => {
				this.hasServerError(true);
				this.loaded(true);
				this.startAcceptingChanges();
			});
			return;
		}

		if (this.resultUrl !== null) {
			$.get(this.resultUrl).done((data) => {
				this.code(data.code);

				this.tabs([]);
				this.currentTabIndex(null);
				this.legacyResult(data.htmlErrors);
				this.upToDateTabs(this.createTabs(data.upToDateTabs));

				this.level(data.level);
				this.strictRules(data.config.strictRules);
				this.bleedingEdge(data.config.bleedingEdge);
				this.treatPhpDocTypesAsCertain(data.config.treatPhpDocTypesAsCertain);
				if (data.config.options) {
					this.restoreOptionsState(data.config.options);
				}
			}).fail(() => {
				this.hasServerError(true);
			}).always(() => {
				this.loaded(true);
				this.startAcceptingChanges();
			});
			return;
		}

		// The default snippet and the API's answer for it, so the page has a
		// result (errors and X-Ray) before the first analysis. Handled like a
		// sample response; regenerate with scripts/update-playground-default.mjs.
		// Through unknown because JSON imports never infer tuples like X-Ray nodes.
		const data = {code: defaultCode, tabs: defaultResponse.tabs as unknown as TabData[]};
		this.code(data.code);
		this.loaded(true);
		this.tabs(this.createTabs(data.tabs));
		this.currentTabIndex(0);
		this.legacyResult(null);
		this.upToDateTabs(null);
		this.grabEditorView();
		this.startAcceptingChanges();
		this.savePlaygroundState();
	}

	areTabsDifferent(tabs: PlaygroundTabViewModel[], upToDateTabs: PlaygroundTabViewModel[]): boolean {
		if (tabs.length !== upToDateTabs.length) {
			return true;
		}

		for (let i = 0; i < tabs.length; i++) {
			const tab = tabs[i];
			const upToDateTab = upToDateTabs[i];
			if (tab.title !== upToDateTab.title && tabs.length > 1) {
				return true;
			}

			if (tab.errorsText !== upToDateTab.errorsText) {
				return true;
			}

			if (tab.errors.length !== upToDateTab.errors.length) {
				return true;
			}

			for (let j = 0; j < tab.errors.length; j++) {
				const error = tab.errors[j];
				const upToDateError = upToDateTab.errors[j];
				if (error.message !== upToDateError.message) {
					return true;
				}
				if (error.line !== upToDateError.line) {
					return true;
				}
				if (error.tip !== upToDateError.tip) {
					return true;
				}
				if (typeof error.identifier !== 'undefined' && typeof upToDateError.identifier !== 'undefined') {
					if (error.identifier !== upToDateError.identifier) {
						return true;
					}
				}
				if (typeof error.ignorable !== 'undefined' && typeof upToDateError.ignorable !== 'undefined') {
					if (error.ignorable !== upToDateError.ignorable) {
						return true;
					}
				}
			}
		}

		return false;
	}

	createTabs(tabs: TabData[]): PlaygroundTabViewModel[] {
		return tabs.map((tab) => new PlaygroundTabViewModel(tab.errors, tab.title, tab.xray ?? null, tab.fixedCode ?? null));
	}

}
