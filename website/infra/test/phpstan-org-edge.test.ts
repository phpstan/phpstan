import { readFileSync } from 'node:fs';
import * as path from 'node:path';
import { beforeEach, describe, expect, it, vi } from 'vitest';

// The `cloudfront` module exists only in the CloudFront Functions runtime, so the
// source is evaluated with a fake one in place of the import.
const cf = { logCustomData: vi.fn() };
const source = readFileSync(path.join(__dirname, '..', 'functions', 'phpstan-org-edge.js'), 'utf8');
const handler = new Function('cf', `${source.replace("import cf from 'cloudfront';", '')}\nreturn handler;`)(cf);

interface CfEvent {
	request: {
		uri: string;
		querystring: Record<string, { value: string; multiValue?: Array<{ value: string }> }>;
		headers: Record<string, { value: string }>;
		method?: string;
	};
}

function makeEvent(uri: string, host = 'phpstan.org', querystring: CfEvent['request']['querystring'] = {}): CfEvent {
	return {
		request: {
			uri,
			querystring,
			headers: { host: { value: host } },
			method: 'GET',
		},
	};
}

describe('phpstan-org-edge handler', () => {
	describe('www -> apex redirect', () => {
		it('redirects www.phpstan.org/ to https://phpstan.org/', () => {
			const result = handler(makeEvent('/', 'www.phpstan.org'));
			expect(result.statusCode).toBe(301);
			expect(result.headers.location.value).toBe('https://phpstan.org/');
		});

		it('preserves path on www redirect', () => {
			const result = handler(makeEvent('/user-guide/getting-started', 'www.phpstan.org'));
			expect(result.statusCode).toBe(301);
			expect(result.headers.location.value).toBe('https://phpstan.org/user-guide/getting-started');
		});

		it('preserves querystring on www redirect', () => {
			const result = handler(makeEvent('/blog', 'www.phpstan.org', {
				page: { value: '2' },
				tag: { value: 'release' },
			}));
			expect(result.statusCode).toBe(301);
			expect(result.headers.location.value).toMatch(/^https:\/\/phpstan\.org\/blog\?/);
			expect(result.headers.location.value).toContain('page=2');
			expect(result.headers.location.value).toContain('tag=release');
		});

		it('handles multi-value querystring on www redirect', () => {
			const result = handler(makeEvent('/search', 'www.phpstan.org', {
				q: { value: 'array', multiValue: [{ value: 'array' }, { value: 'string' }] },
			}));
			expect(result.headers.location.value).toContain('q=array');
			expect(result.headers.location.value).toContain('q=string');
		});
	});

	describe('.html stripping', () => {
		it('redirects /foo.html to /foo', () => {
			const result = handler(makeEvent('/foo.html'));
			expect(result.statusCode).toBe(301);
			expect(result.headers.location.value).toBe('/foo');
		});

		it('redirects /user-guide/getting-started.html to /user-guide/getting-started', () => {
			const result = handler(makeEvent('/user-guide/getting-started.html'));
			expect(result.statusCode).toBe(301);
			expect(result.headers.location.value).toBe('/user-guide/getting-started');
		});

		it('does not strip when host is www (www redirect wins)', () => {
			const result = handler(makeEvent('/foo.html', 'www.phpstan.org'));
			expect(result.statusCode).toBe(301);
			expect(result.headers.location.value).toBe('https://phpstan.org/foo.html');
		});
	});

	describe('/r/ playground link rewrite', () => {
		it('rewrites /r/abc to /try.html', () => {
			const result = handler(makeEvent('/r/abc'));
			expect(result.uri).toBe('/try.html');
			expect(result.statusCode).toBeUndefined();
		});

		it('rewrites /r/abc/something to /try.html', () => {
			const result = handler(makeEvent('/r/abc/something'));
			expect(result.uri).toBe('/try.html');
		});
	});

	describe('/error-identifiers/ rewrite', () => {
		it('appends .html to /error-identifiers/foo', () => {
			const result = handler(makeEvent('/error-identifiers/foo'));
			expect(result.uri).toBe('/error-identifiers/foo.html');
		});

		it('leaves /error-identifiers/app.js unchanged', () => {
			const result = handler(makeEvent('/error-identifiers/app.js'));
			expect(result.uri).toBe('/error-identifiers/app.js');
		});

		it('leaves /error-identifiers/style.css unchanged', () => {
			const result = handler(makeEvent('/error-identifiers/style.css'));
			expect(result.uri).toBe('/error-identifiers/style.css');
		});
	});

	describe('clean URL rewrites (append .html)', () => {
		it('appends .html to /user-guide/getting-started', () => {
			const result = handler(makeEvent('/user-guide/getting-started'));
			expect(result.uri).toBe('/user-guide/getting-started.html');
		});

		it('appends .html to /blog', () => {
			const result = handler(makeEvent('/blog'));
			expect(result.uri).toBe('/blog.html');
		});

		it('leaves /image.png unchanged', () => {
			const result = handler(makeEvent('/image.png'));
			expect(result.uri).toBe('/image.png');
		});

		it('leaves /assets/app.abc123.js unchanged', () => {
			const result = handler(makeEvent('/assets/app.abc123.js'));
			expect(result.uri).toBe('/assets/app.abc123.js');
		});

		it('leaves / unchanged (DefaultRootObject serves index.html)', () => {
			const result = handler(makeEvent('/'));
			expect(result.uri).toBe('/');
			expect(result.statusCode).toBeUndefined();
		});

	});

	describe('trailing slash redirect', () => {
		it('loads phpstan-2-0-released-level-10-elephpants.html for the slash-less URL', () => {
			const result = handler(makeEvent('/blog/phpstan-2-0-released-level-10-elephpants'));
			expect(result.uri).toBe('/blog/phpstan-2-0-released-level-10-elephpants.html');
			expect(result.statusCode).toBeUndefined();
		});

		it('redirects /blog/phpstan-2-0-released-level-10-elephpants/ to the slash-less URL', () => {
			const result = handler(makeEvent('/blog/phpstan-2-0-released-level-10-elephpants/'));
			expect(result.statusCode).toBe(301);
			expect(result.headers.location.value).toBe('/blog/phpstan-2-0-released-level-10-elephpants');
		});

		it('redirects /user-guide/ to /user-guide', () => {
			const result = handler(makeEvent('/user-guide/'));
			expect(result.statusCode).toBe(301);
			expect(result.headers.location.value).toBe('/user-guide');
		});

		it('preserves querystring on the trailing slash redirect', () => {
			const result = handler(makeEvent('/blog/', 'phpstan.org', {
				page: { value: '2' },
			}));
			expect(result.statusCode).toBe(301);
			expect(result.headers.location.value).toBe('/blog?page=2');
		});

		it('leaves / unchanged (DefaultRootObject serves index.html, no redirect loop)', () => {
			const result = handler(makeEvent('/'));
			expect(result.uri).toBe('/');
			expect(result.statusCode).toBeUndefined();
		});
	});

	describe('access log data', () => {
		beforeEach(() => {
			cf.logCustomData.mockReset();
		});

		function loggedData(): unknown {
			expect(cf.logCustomData).toHaveBeenCalledTimes(1);
			return JSON.parse(cf.logCustomData.mock.calls[0][0]);
		}

		it('logs the headers that identify agents and the path before the rewrite', () => {
			const event = makeEvent('/r/abc');
			event.request.headers.accept = { value: 'text/markdown, text/html, */*' };
			event.request.headers['sec-fetch-mode'] = { value: 'navigate' };
			event.request.headers['signature-agent'] = { value: '"https://chatgpt.com"' };
			event.request.headers.cookie = { value: 'secret' };
			expect(handler(event).uri).toBe('/try.html');
			expect(loggedData()).toEqual({
				accept: 'text/markdown, text/html, */*',
				'sec-fetch-mode': 'navigate',
				'signature-agent': '"https://chatgpt.com"',
				uri: '/r/abc',
			});
		});

		it('logs redirected requests and leaves out missing headers', () => {
			expect(handler(makeEvent('/blog/')).statusCode).toBe(301);
			expect(loggedData()).toEqual({ uri: '/blog/' });
		});

		it('serves the page even when logging fails', () => {
			cf.logCustomData.mockImplementation(() => {
				throw new Error();
			});
			expect(handler(makeEvent('/blog')).uri).toBe('/blog.html');
		});
	});
});
