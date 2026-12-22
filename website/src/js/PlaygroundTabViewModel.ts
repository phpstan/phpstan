import {PHPStanError} from './PHPStanError';
import {XRayData} from './XRayData';
import ko from '@tko/build.reference';

function isSyntaxError(error: PHPStanError): boolean {
	return error.identifier === 'phpstan.parse' || error.message.startsWith('Syntax error');
}

function compareVersions(a: string, b: string): number {
	return a.localeCompare(b, 'en', {numeric: true});
}

// The result of one analysis tab (a range of PHP versions).
export class PlaygroundTabViewModel {

	readonly errorsText: string;
	readonly errorLines: number[];
	readonly fixableCount: number;

	// The title without the number of errors: "PHP 8.0 – 8.3".
	readonly versionsText: string;
	readonly oldestVersion: string;
	readonly newestVersion: string;

	// AST X-Ray data for this tab's newest PHP version; null when the result
	// predates the feature (fetched on demand when the toggle is flipped).
	readonly xray: ko.Observable<XRayData | null>;

	// The code with all fixable errors fixed, in rounds like `phpstan analyse --fix`;
	// null when there is nothing to fix or the result predates the feature.
	constructor(readonly errors: PHPStanError[], readonly title: string, xray: XRayData | null = null, readonly fixedCode: string | null = null) {
		this.xray = ko.observable(xray);
		this.errorsText = `Found ${errors.length} ${errors.length === 1 ? 'error' : 'errors'}`;
		this.fixableCount = errors.filter((error) => error.fixable === true).length;
		this.errorLines = errors.filter((error) => error.line >= 1).map((error) => error.line - 1);
		this.versionsText = title.replace(/ \(\d+ errors?\)$/, '');
		const versions = this.versionsText.match(/\d+(\.\d+)+/g) ?? [''];
		this.oldestVersion = versions[0]!;
		this.newestVersion = versions[versions.length - 1]!;
	}

	includesVersion(version: string): boolean {
		return compareVersions(this.oldestVersion, version) <= 0 && compareVersions(version, this.newestVersion) <= 0;
	}

	private hasError(error: PHPStanError): boolean {
		return this.errors.some((other) => other.line === error.line && other.message === error.message && other.identifier === error.identifier);
	}

	/**
	 * The PHP versions an error of this tab is reported on, like "PHP 7.4 – 8.3", or null when it is on all of them.
	 * Code with a syntax error is not analysed, so versions that cannot parse it say nothing about the other errors.
	 */
	versionsWithError(error: PHPStanError, tabs: PlaygroundTabViewModel[]): string | null {
		const compared = isSyntaxError(error) ? tabs : tabs.filter((tab) => !tab.errors.some(isSyntaxError));
		if (compared.every((tab) => tab.hasError(error))) {
			return null;
		}

		// The tabs go from the newest versions to the oldest: neighbours make one range.
		const ranges: {oldest: string; newest: string}[] = [];
		tabs.forEach((tab, i) => {
			if (!tab.hasError(error)) {
				return;
			}
			if (i > 0 && tabs[i - 1]!.hasError(error)) {
				ranges[ranges.length - 1]!.oldest = tab.oldestVersion;
			} else {
				ranges.push({oldest: tab.oldestVersion, newest: tab.newestVersion});
			}
		});

		return 'PHP ' + ranges.map(({oldest, newest}) => oldest === newest ? oldest : `${oldest} – ${newest}`).join(', ');
	}

}
