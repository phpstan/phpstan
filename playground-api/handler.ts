import Honeybadger from '@honeybadger-io/js';
import AnsiToHtml from 'ansi-to-html';
import {InvokeCommand, InvokeCommandOutput, LambdaClient} from '@aws-sdk/client-lambda';
import {GetObjectCommand, PutObjectCommand, S3Client} from '@aws-sdk/client-s3';
import { z } from 'zod';
import { createHash, randomUUID } from 'crypto';

Honeybadger.configure({
	apiKey: process.env.HONEYBADGER_API_KEY,
	environment: 'production',
});

// Awaited so the report goes out before Lambda freezes the process. A failed
// report must not fail the request.
async function reportError(e: unknown): Promise<void> {
	try {
		await Honeybadger.notifyAsync(e as Error);
	} catch (reportingError) {
		console.error(reportingError);
	}
}

const optionsSchema = z.object({
	inferPrivatePropertyTypeFromConstructor: z.boolean().optional(),
	rememberPossiblyImpureFunctionValues: z.boolean().optional(),
	checkBenevolentUnionTypes: z.boolean().optional(),
	projectType: z.enum(['open', 'closed']).optional(),
	checkTooWideTypesInProtectedAndPublicMethods: z.boolean().optional(),
	implicitThrows: z.boolean().optional(),
	reportUncheckedExceptionDeadCatch: z.boolean().optional(),
	uncheckedExceptionClasses: z.array(z.string()).optional(),
	checkedExceptionClasses: z.array(z.string()).optional(),
	missingCheckedExceptionInThrows: z.boolean().optional(),
	tooWideImplicitThrowType: z.boolean().optional(),
	reportUnsafeArrayStringKeyCasting: z.enum(['detect', 'prevent']).nullable().optional(),
}).passthrough();

type PlaygroundOptions = z.infer<typeof optionsSchema>;

function validateOptions(input: unknown): PlaygroundOptions | undefined {
	if (input === undefined || input === null) {
		return undefined;
	}
	if (typeof input !== 'object') {
		return undefined;
	}
	return optionsSchema.parse(input);
}

interface HttpRequest {
	body: string;
	queryStringParameters: any;
}

interface HttpResponse {
	statusCode: number;
	body?: string;
}

function getIdParameter(request: HttpRequest): string | undefined {
	const id: unknown = request.queryStringParameters?.id;
	if (typeof id !== 'string' || id === '') {
		return undefined;
	}
	return id;
}

interface PHPStanError {
	message: string,
	line: number,
	tip?: string,
	identifier?: string,
	ignorable?: boolean,
	fixable?: boolean,
}

// "AST X-Ray" payload produced by the runner: every AST node with its UTF-16
// offsets, its sub-nodes and, for expressions, the type, throw points and
// impure points PHPStan resolved.
// Passed through untouched; see playground-runner/xray.php for the layout.
interface XRayData {
	strings: string[],
	effects?: boolean,
	nodes: [number, number, number, number, number, (number | number[])[], [number[], number[]]?][],
}

interface VersionedErrors {
	phpVersion: number,
	errors: PHPStanError[],
	fixedCode?: string,
	fixedCodeDiff?: string,
	xray?: XRayData,
}

// Stored next to a shared result as api/xray/<id>.json. Identical payloads
// (most PHP versions agree) are stored once and referenced by hash.
interface StoredXRay {
	versions: Record<string, string>,
	payloads: Record<string, XRayData>,
}

const RUNNER_FUNCTION = process.env.RUNNER_FUNCTION ?? 'phpstan-runner-prod-main';

const lambda = new LambdaClient({});
const s3 = new S3Client({});

function stripXRay(versionedErrors: VersionedErrors[]): VersionedErrors[] {
	return versionedErrors.map((version) => {
		// eslint-disable-next-line @typescript-eslint/no-unused-vars
		const {xray, ...rest} = version;
		return rest;
	});
}

function packXRay(versionedErrors: VersionedErrors[]): StoredXRay | null {
	const stored: StoredXRay = {versions: {}, payloads: {}};
	for (const version of versionedErrors) {
		if (typeof version.xray === 'undefined') {
			continue;
		}
		const json = JSON.stringify(version.xray);
		const hash = createHash('sha1').update(json).digest('hex');
		stored.versions[version.phpVersion.toString()] = hash;
		stored.payloads[hash] = version.xray;
	}

	return Object.keys(stored.versions).length > 0 ? stored : null;
}

function attachXRay(versionedErrors: VersionedErrors[], stored: StoredXRay | null): VersionedErrors[] {
	if (stored === null) {
		return versionedErrors;
	}
	return versionedErrors.map((version) => {
		const hash = stored.versions[version.phpVersion.toString()];
		if (typeof hash === 'undefined' || typeof stored.payloads[hash] === 'undefined') {
			return version;
		}
		return {...version, xray: stored.payloads[hash]};
	});
}

// Without s3:ListBucket a missing key comes back as AccessDenied rather than NoSuchKey.
function isMissingObjectError(e: unknown): boolean {
	const name = (e as Error | undefined)?.name;
	return name === 'NoSuchKey' || name === 'AccessDenied' || name === 'NotFound';
}

// Results saved by older versions of the playground have no config, or options
// that the current schema rejects. They should still load with the defaults.
function readStoredConfig(json: any): {strictRules: boolean, bleedingEdge: boolean, treatPhpDocTypesAsCertain: boolean, options: PlaygroundOptions | undefined} {
	const config = json.config ?? {};
	const options = optionsSchema.safeParse(config.options);
	return {
		strictRules: typeof config.strictRules !== 'undefined' ? config.strictRules : false,
		bleedingEdge: typeof config.bleedingEdge !== 'undefined' ? config.bleedingEdge : false,
		treatPhpDocTypesAsCertain: typeof config.treatPhpDocTypesAsCertain !== 'undefined' ? config.treatPhpDocTypesAsCertain : true,
		options: options.success ? options.data : undefined,
	};
}

async function readObject(key: string): Promise<string> {
	const object = await s3.send(new GetObjectCommand({
		Bucket: 'phpstan-playground',
		Key: key,
	}));
	return await object.Body?.transformToString() as string;
}

async function readXRay(id: string): Promise<StoredXRay | null> {
	try {
		return JSON.parse(await readObject('api/xray/' + id + '.json'));
	} catch (e) {
		// Results older than the feature have no object.
		if (!isMissingObjectError(e)) {
			console.error(e);
			await reportError(e);
		}
		return null;
	}
}

async function analyseResultInternal(
	code: string,
	level: string,
	runStrictRules: boolean,
	runBleedingEdge: boolean,
	treatPhpDocTypesAsCertain: boolean,
	phpVersions: number[],
	options?: PlaygroundOptions,
): Promise<VersionedErrors[]> {
	const lambdaPromises: [Promise<InvokeCommandOutput>, number][] = [];
	for (const phpVersion of phpVersions) {
		const payload: any = {
			code: code,
			level: level,
			strictRules: runStrictRules,
			bleedingEdge: runBleedingEdge,
			treatPhpDocTypesAsCertain: treatPhpDocTypesAsCertain,
			phpVersion: phpVersion,
		};
		if (options && Object.keys(options).length > 0) {
			payload.options = options;
		}
		lambdaPromises.push([lambda.send(new InvokeCommand({
			FunctionName: RUNNER_FUNCTION,
			Payload: JSON.stringify(payload),
		})), phpVersion]);
	}

	const versionedErrors: VersionedErrors[] = [];
	for (const tuple of lambdaPromises) {
		const promise = tuple[0];
		const phpVersion = tuple[1];
		const lambdaResult = await promise;
		const lambdaPayload = lambdaResult.Payload?.transformToString();

		// A runner that throws or times out still resolves the invoke, with the error as the payload.
		if (typeof lambdaResult.FunctionError !== 'undefined') {
			throw new Error(`Runner failed for PHP ${phpVersion} (${lambdaResult.FunctionError}): ${lambdaPayload}`);
		}
		const jsonResponse = JSON.parse(lambdaPayload as string);
		if (!Array.isArray(jsonResponse?.result)) {
			throw new Error(`Runner returned an unexpected response for PHP ${phpVersion}: ${lambdaPayload}`);
		}
		const data: VersionedErrors = {
			phpVersion: phpVersion,
			errors: jsonResponse.result.map((error: any): PHPStanError => {
				const obj: PHPStanError = {
					line: error.line,
					message: error.message,
					ignorable: error.ignorable,
				};
				if (error.tip) {
					obj.tip = error.tip;
				}

				if (error.identifier) {
					obj.identifier = error.identifier;
				}

				if (error.fixable) {
					obj.fixable = true;
				}

				return obj;
			}),
		};
		if (typeof jsonResponse.fixedCode !== 'undefined') {
			data.fixedCode = jsonResponse.fixedCode;
		}
		if (typeof jsonResponse.fixedCodeDiff !== 'undefined') {
			data.fixedCodeDiff = jsonResponse.fixedCodeDiff;
		}
		if (typeof jsonResponse.xray !== 'undefined') {
			data.xray = jsonResponse.xray;
		}
		versionedErrors.push(data);
	}

	return versionedErrors;
}

interface TabGroup {
	versions: number[],
	errors: PHPStanError[],
	fixedCode?: string,
	fixedCodeDiff?: string,
	xray?: XRayData,
}

function createTabs(versionedErrors: VersionedErrors[]): any[] {
	const versions: TabGroup[] = [];
	let last: TabGroup | null = null;
	for (const version of versionedErrors) {
		const phpVersion = version.phpVersion;
		const errors = version.errors;
		const current: TabGroup = {
			versions: [phpVersion],
			errors,
		};
		if (typeof version.fixedCode !== 'undefined') {
			current.fixedCode = version.fixedCode;
		}
		if (typeof version.fixedCodeDiff !== 'undefined') {
			current.fixedCodeDiff = version.fixedCodeDiff;
		}
		if (typeof version.xray !== 'undefined') {
			current.xray = version.xray;
		}
		if (last === null) {
			last = current;
			continue;
		}

		if (errors.length !== last.errors.length) {
			versions.push(last);
			last = current;
			continue;
		}

		if (typeof version.fixedCode !== 'undefined') {
			if (typeof last.fixedCode === 'undefined') {
				versions.push(last);
				last = current;
				continue;
			}

			if (version.fixedCode !== last.fixedCode) {
				versions.push(last);
				last = current;
				continue;
			}
		} else if (typeof last.fixedCode !== 'undefined') {
			versions.push(last);
			last = current;
			continue;
		}

		let merge = true;
		for (const i in errors) {
			if (!errors.hasOwnProperty(i)) {
				continue;
			}
			const error = errors[i];
			const lastError = last.errors[i];
			if (error.line !== lastError.line) {
				versions.push(last);
				last = current;
				merge = false;
				break;
			}
			if (error.message !== lastError.message) {
				versions.push(last);
				last = current;
				merge = false;
				break;
			}
			if (error.tip !== lastError.tip) {
				versions.push(last);
				last = current;
				merge = false;
				break;
			}
			if (error.identifier !== lastError.identifier) {
				versions.push(last);
				last = current;
				merge = false;
				break;
			}
			if (error.ignorable !== lastError.ignorable) {
				versions.push(last);
				last = current;
				merge = false;
				break;
			}
			if (error.fixable !== lastError.fixable) {
				versions.push(last);
				last = current;
				merge = false;
				break;
			}
		}

		if (!merge) {
			continue;
		}

		last.versions.push(phpVersion);
		// Versions are grouped by identical errors only; the X-Ray of a group is
		// that of its newest PHP version (types from stubs can differ between versions).
		if (typeof version.xray !== 'undefined') {
			last.xray = version.xray;
		}
	}

	if (last !== null) {
		versions.push(last);
	}

	versions.sort((a, b) => {
		const aVersion = a.versions[a.versions.length - 1];
		const bVersion = b.versions[b.versions.length - 1];

		return bVersion - aVersion;
	});

	const tabs: any[] = [];
	const versionNumberToString = (version: number): string => {
		const first = Math.floor(version / 10000);
		const second = Math.floor((version % 10000) / 100);
		const third = Math.floor(version % 100);

		return first + '.' + second + (third !== 0 ? '.' + third : '');
	}
	for (const version of versions) {
		let title = 'PHP ';
		if (version.versions.length > 1) {
			title += versionNumberToString(version.versions[0]);
			title += ' – ';
			title += versionNumberToString(version.versions[version.versions.length - 1]);
		} else {
			title += versionNumberToString(version.versions[0]);
		}

		if (version.errors.length === 1) {
			title += ' (1 error)';
		} else if (version.errors.length > 0) {
			title += ' (' + version.errors.length + ' errors)';
		}
		const tabData: any = {
			errors: version.errors,
			title: title,
		};
		if (typeof version.fixedCode !== 'undefined') {
			tabData.fixedCode = version.fixedCode;
		}
		if (typeof version.fixedCodeDiff !== 'undefined') {
			tabData.fixedCodeDiff = version.fixedCodeDiff;
		}
		if (typeof version.xray !== 'undefined') {
			tabData.xray = version.xray;
		}
		tabs.push(tabData);
	}

	return tabs;
}

async function analyseResult(request: HttpRequest): Promise<HttpResponse> {
	let json: any;
	try {
		json = JSON.parse(request.body);
	} catch {
		json = null;
	}
	if (typeof json !== 'object' || json === null) {
		return Promise.resolve({
			statusCode: 400,
			body: JSON.stringify({error: 'Request body must be a JSON object'}),
		});
	}
	if (typeof json.code !== 'string') {
		return {
			statusCode: 400,
			body: JSON.stringify({error: 'Missing or invalid "code"'}),
		};
	}
	if (typeof json.level === 'number') {
		json.level = json.level.toString();
	}
	// Same levels the runner accepts.
	if (typeof json.level !== 'string' || !/^(?:[0-9]|10|max)$/.test(json.level)) {
		return {
			statusCode: 400,
			body: JSON.stringify({error: 'Missing or invalid "level"'}),
		};
	}

	try {
		const runStrictRules = typeof json.strictRules !== 'undefined' ? json.strictRules : false;
		const runBleedingEdge = typeof json.bleedingEdge !== 'undefined' ? json.bleedingEdge : false;
		const treatPhpDocTypesAsCertain = typeof json.treatPhpDocTypesAsCertain !== 'undefined' ? json.treatPhpDocTypesAsCertain : true;
		const saveResult: boolean = typeof json.saveResult !== 'undefined' ? json.saveResult : true;
		const options = validateOptions(json.options);

		const versionedErrors = await analyseResultInternal(
			json.code,
			json.level,
			runStrictRules,
			runBleedingEdge,
			treatPhpDocTypesAsCertain,
			[70200, 70300, 70400, 80000, 80100, 80200, 80300, 80400, 80500, 80600],
			options,
		);
		const response: any = {
			tabs: createTabs(versionedErrors),
			versionedErrors: stripXRay(versionedErrors),
		};

		if (saveResult) {
			const id: string = randomUUID();
			const puts = [s3.send(new PutObjectCommand({
				Bucket: 'phpstan-playground',
				Key: 'api/results/' + id + '.json',
				ContentType: 'application/json',
				Body: JSON.stringify({
					code: json.code,
					versionedErrors: stripXRay(versionedErrors),
					version: 'N/A',
					level: json.level,
					config: {
						strictRules: runStrictRules,
						bleedingEdge: runBleedingEdge,
						treatPhpDocTypesAsCertain: treatPhpDocTypesAsCertain,
						options: options,
					},
				}),
			}))];
			const xray = packXRay(versionedErrors);
			if (xray !== null) {
				puts.push(s3.send(new PutObjectCommand({
					Bucket: 'phpstan-playground',
					Key: 'api/xray/' + id + '.json',
					ContentType: 'application/json',
					Body: JSON.stringify(xray),
				})));
			}
			await Promise.all(puts);

			response.id = id;
		}

		return Promise.resolve({
			statusCode: 200,
			body: JSON.stringify(response),
		});
	} catch (e) {
		if (e instanceof z.ZodError) {
			return Promise.resolve({
				statusCode: 400,
				body: JSON.stringify({error: 'Invalid options', details: e.issues}),
			});
		}
		console.error(e);
		await reportError(e);
		return Promise.resolve({statusCode: 500});
	}
}

async function retrieveResult(request: HttpRequest): Promise<HttpResponse> {
	try {
		const id = getIdParameter(request);
		if (id === undefined) {
			return Promise.resolve({statusCode: 400});
		}
		const [object, storedXRay] = await Promise.all([
			readObject('api/results/' + id + '.json'),
			readXRay(id),
		]);
		const json = JSON.parse(object);
		const {strictRules, bleedingEdge, treatPhpDocTypesAsCertain, options} = readStoredConfig(json);

		let phpVersionsToAnalyse: number[] = [70200, 70300, 70400, 80000];
		if (typeof json.versionedErrors !== 'undefined') {
			phpVersionsToAnalyse = json.versionedErrors.map((errors: {phpVersion: number, errors: PHPStanError[]}) => {
				return errors.phpVersion;
			});
		}

		if (!phpVersionsToAnalyse.includes(80100)) {
			phpVersionsToAnalyse.push(80100);
		}
		if (!phpVersionsToAnalyse.includes(80200)) {
			phpVersionsToAnalyse.push(80200);
		}
		if (!phpVersionsToAnalyse.includes(80300)) {
			phpVersionsToAnalyse.push(80300);
		}
		if (!phpVersionsToAnalyse.includes(80400)) {
			phpVersionsToAnalyse.push(80400);
		}
		if (!phpVersionsToAnalyse.includes(80500)) {
			phpVersionsToAnalyse.push(80500);
		}
		if (!phpVersionsToAnalyse.includes(80600)) {
			phpVersionsToAnalyse.push(80600);
		}

		const storedVersionedErrors: VersionedErrors[] = typeof json.versionedErrors !== 'undefined'
			? json.versionedErrors
			: [{phpVersion: 70400, errors: json.errors}];

		// Re-analysis only checks whether the stored result is outdated. When a runner
		// fails, still serve the stored result and keep reporting the failure.
		let newResult: VersionedErrors[];
		try {
			newResult = await analyseResultInternal(
				json.code,
				json.level,
				strictRules,
				bleedingEdge,
				treatPhpDocTypesAsCertain,
				phpVersionsToAnalyse,
				options,
			);
		} catch (e) {
			console.error(e);
			await reportError(e);
			const storedTabs = createTabs(attachXRay(storedVersionedErrors, storedXRay));
			return Promise.resolve({
				statusCode: 200,
				body: JSON.stringify({
					code: json.code,
					errors: json.errors,
					version: json.version,
					level: json.level,
					config: {
						strictRules,
						bleedingEdge,
						treatPhpDocTypesAsCertain,
						options,
					},
					versionedErrors: stripXRay(storedVersionedErrors),
					tabs: storedTabs,
					upToDateTabs: storedTabs,
					upToDateVersionedErrors: stripXRay(storedVersionedErrors),
				}),
			});
		}
		const newTabs = createTabs(newResult);

		const bodyJson: any = {
			code: json.code,
			errors: json.errors,
			version: json.version,
			level: json.level,
			config: {
				strictRules,
				bleedingEdge,
				treatPhpDocTypesAsCertain,
				options,
			},
			upToDateTabs: newTabs,
			upToDateVersionedErrors: stripXRay(newResult),
		};

		if (typeof json.versionedErrors !== 'undefined') {
			bodyJson.versionedErrors = stripXRay(json.versionedErrors);
		} else {
			bodyJson.versionedErrors = [{phpVersion: 70400, errors: json.errors ?? []}];
		}
		if (typeof json.versionedErrors !== 'undefined') {
			bodyJson.tabs = createTabs(attachXRay(json.versionedErrors, storedXRay));

			const originalPhpVersions: number[] = json.versionedErrors.map((errors: {phpVersion: number, errors: PHPStanError[]}) => {
				return errors.phpVersion;
			});
			const filteredNewResult = newResult.filter((errors) => {
				return originalPhpVersions.indexOf(errors.phpVersion) !== -1;
			});
			const filteredNewTabs = createTabs(filteredNewResult);
			if (filteredNewTabs.length === newTabs.length) {
				const firstFilteredNewTab = filteredNewTabs[0];
				const firstNewTab = newTabs[0];
				if (firstFilteredNewTab.errors.length === firstNewTab.errors.length) {
					let isSame = true;
					for (let i = 0; i < firstFilteredNewTab.errors.length; i++) {
						const error = firstFilteredNewTab.errors[i];
						const otherError = firstNewTab.errors[i];

						if (error.line !== otherError.line) {
							isSame = false;
							break;
						}

						if (error.message !== otherError.message) {
							isSame = false;
							break;
						}

						if (error.tip !== otherError.tip) {
							isSame = false;
							break;
						}

						if (error.identifier !== otherError.identifier) {
							isSame = false;
							break;
						}

						if (error.ignorable !== otherError.ignorable) {
							isSame = false;
							break;
						}

						if (error.fixable !== otherError.fixable) {
							isSame = false;
							break;
						}
					}

					if (isSame) {
						bodyJson.upToDateTabs = filteredNewTabs;
					}
				}
			}
		}
		return Promise.resolve({
			statusCode: 200,
			body: JSON.stringify(bodyJson),
		});
	} catch (e) {
		if (isMissingObjectError(e)) {
			return Promise.resolve({statusCode: 404});
		}
		console.error(e);
		await reportError(e);
		return Promise.resolve({statusCode: 500});
	}
}

async function retrieveSample(request: HttpRequest): Promise<HttpResponse> {
	try {
		const id = getIdParameter(request);
		if (id === undefined) {
			return Promise.resolve({statusCode: 400});
		}
		const [object, storedXRay] = await Promise.all([
			readObject('api/results/' + id + '.json'),
			readXRay(id),
		]);
		const json = JSON.parse(object);
		const {strictRules, bleedingEdge, treatPhpDocTypesAsCertain, options} = readStoredConfig(json);

		const bodyJson: any = {
			code: json.code,
			errors: json.errors,
			version: json.version,
			level: json.level,
			config: {
				strictRules,
				bleedingEdge,
				treatPhpDocTypesAsCertain,
				options,
			},
		};
		if (typeof json.versionedErrors !== 'undefined') {
			bodyJson.versionedErrors = stripXRay(json.versionedErrors);
		} else {
			bodyJson.versionedErrors = [{phpVersion: 70400, errors: json.errors ?? []}];
		}
		bodyJson.tabs = createTabs(attachXRay(bodyJson.versionedErrors, storedXRay));
		return Promise.resolve({
			statusCode: 200,
			body: JSON.stringify(bodyJson),
		});
	} catch (e) {
		if (isMissingObjectError(e)) {
			return Promise.resolve({statusCode: 404});
		}
		console.error(e);
		await reportError(e);
		return Promise.resolve({statusCode: 500});
	}
}

async function retrieveLegacyResult(request: HttpRequest): Promise<HttpResponse> {
	try {
		const id = getIdParameter(request);
		if (id === undefined) {
			return Promise.resolve({statusCode: 400});
		}
		const firstTwoChars = id.substr(0, 2);
		const path = 'data/results/' + firstTwoChars + '/' + id;
		const inputObject = await readObject(path + '/input.json');
		const outputObject = await readObject(path + '/output.json');
		const inputJson = JSON.parse(inputObject);
		const convert = new AnsiToHtml({ escapeXML: true });
		const result = await analyseResultInternal(
			inputJson.phpCode,
			inputJson.level.toString(),
			false,
			false,
			true,
			[70200, 70300, 70400, 80000, 80100, 80200, 80300, 80400, 80500, 80600],
		);

		return Promise.resolve({
			statusCode: 200,
			body: JSON.stringify({
				code: inputJson.phpCode,
				htmlErrors: convert.toHtml(JSON.parse(outputObject).output),
				upToDateTabs: createTabs(result),
				upToDateVersionedErrors: stripXRay(result),
				version: inputJson.phpStanVersion,
				level: inputJson.level.toString(),
				config: {
					strictRules: false,
					bleedingEdge: false,
					treatPhpDocTypesAsCertain: true,
				},
			}),
		});
	} catch (e) {
		if (isMissingObjectError(e)) {
			return Promise.resolve({statusCode: 404});
		}
		console.error(e);
		await reportError(e);
		return Promise.resolve({statusCode: 500});
	}
}

function withCors<T extends HttpRequest>(handler: (request: T) => Promise<HttpResponse>): (event: T) => Promise<HttpResponse & {headers: Record<string, string>}> {
	return async (event) => {
		const result = await handler(event);
		return {
			...result,
			headers: {
				...((result as HttpResponse & {headers?: Record<string, string>}).headers ?? {}),
				'Access-Control-Allow-Origin': '*',
			},
		};
	};
}

module.exports = {
	analyseResult: withCors(analyseResult),
	retrieveResult: withCors(retrieveResult),
	retrieveSample: withCors(retrieveSample),
	retrieveLegacyResult: withCors(retrieveLegacyResult),
};
