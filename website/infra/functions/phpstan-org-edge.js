// CloudFront Function (runtime cloudfront-js-2.0), viewer-request.
//
// Replaces three pieces of legacy infrastructure:
//   1. CF Function `phpstan-org-viewer-request` — strips trailing `.html`
//   2. Lambda@Edge `web-phpstan-prg-rewrite-url` — appends `.html` to clean URLs
//   3. The www.phpstan.org redirect distribution
//
// It also adds request headers that access logs have no field for to the log record.
//
// CloudFront runs this file directly and looks for a top-level `function handler`.
// The `cloudfront` module exists only in the CF runtime, so the unit tests evaluate
// this source with a fake one.
//
// Note on `/`: CloudFront applies DefaultRootObject AFTER viewer-request runs, so
// for a root request this function sees `uri === '/'`. We leave it alone and let
// DefaultRootObject (`index.html`) take over for the origin fetch. Any other
// trailing-slash URI (e.g. `/blog/foo/`) is 301'd to its slash-less canonical
// form (`/blog/foo`), which then gets `.html` appended on the follow-up request.

import cf from 'cloudfront';

function formatQuerystring(qs) {
	var parts = [];
	for (var key in qs) {
		var entry = qs[key];
		if (entry.multiValue) {
			for (var i = 0; i < entry.multiValue.length; i++) {
				parts.push(key + '=' + entry.multiValue[i].value);
			}
		} else {
			parts.push(key + '=' + entry.value);
		}
	}
	return parts.length > 0 ? '?' + parts.join('&') : '';
}

// Ends up in the `viewer-request-log-data` field of the access log. Some AI agents
// send a browser's User-Agent and only these headers tell them apart. `uri` is the
// path before the rewrites below. It goes last because CloudFront cuts the value
// off at 800 bytes.
function logRequest(request) {
	var headers = request.headers;
	var data = {};
	['accept', 'sec-fetch-mode', 'signature-agent'].forEach(function (name) {
		if (headers[name]) {
			data[name] = headers[name].value;
		}
	});
	data.uri = request.uri;

	try {
		cf.logCustomData(JSON.stringify(data));
	} catch (e) {
		// an exception here would turn every page into an error
	}
}

function handler(event) {
	var request = event.request;
	logRequest(request);

	var headers = request.headers;
	var uri = request.uri;
	var host = headers.host && headers.host.value;
	var qs = formatQuerystring(request.querystring);

	if (host === 'www.phpstan.org') {
		return {
			statusCode: 301,
			statusDescription: 'Moved Permanently',
			headers: {
				location: { value: 'https://phpstan.org' + uri + qs },
			},
		};
	}

	if (uri.endsWith('.html')) {
		return {
			statusCode: 301,
			statusDescription: 'Moved Permanently',
			headers: {
				location: { value: uri.substring(0, uri.length - 5) + qs },
			},
		};
	}

	if (uri.length > 1 && uri.endsWith('/')) {
		return {
			statusCode: 301,
			statusDescription: 'Moved Permanently',
			headers: {
				location: { value: uri.substring(0, uri.length - 1) + qs },
			},
		};
	}

	if (uri.startsWith('/r/')) {
		request.uri = '/try.html';
		return request;
	}

	if (uri.startsWith('/error-identifiers/') && !uri.endsWith('.js') && !uri.endsWith('.css')) {
		request.uri = uri + '.html';
		return request;
	}

	var lastSegment = uri.substring(uri.lastIndexOf('/') + 1);
	if (lastSegment.length > 0 && lastSegment.indexOf('.') === -1) {
		request.uri = uri + '.html';
		return request;
	}

	return request;
}
