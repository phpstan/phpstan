import assert from 'node:assert/strict';
import {test} from 'node:test';
import {buildPath, buildQuery, matchPath} from './routes.ts';

const records = [
	{name: 'overview', path: '/'},
	{name: 'bots', path: '/bots'},
	{name: 'bot', path: '/bots/:bot'},
] as const;

test('matches a path to its route', () => {
	assert.deepEqual(matchPath(records, '/'), {name: 'overview', params: {}});
	assert.deepEqual(matchPath(records, '/bots'), {name: 'bots', params: {}});
	assert.deepEqual(matchPath(records, '/bots/Claude-User'), {name: 'bot', params: {bot: 'Claude-User'}});
	assert.equal(matchPath(records, '/bots/'), null);
	assert.equal(matchPath(records, '/bots/Claude-User/pages'), null);
	assert.equal(matchPath(records, '/nothing'), null);
});

test('a built path matches with the same parameters', () => {
	const params = {bot: 'a/b c%20?d'};
	assert.deepEqual(matchPath(records, buildPath('/bots/:bot', params)), {name: 'bot', params});
	assert.deepEqual(matchPath(records, '/bots/100%'), {name: 'bot', params: {bot: '100%'}});
	assert.throws(() => buildPath('/bots/:bot', {}), /needs the parameter "bot"/);
});

test('a query keeps empty strings and leaves out undefined', () => {
	assert.equal(buildQuery({period: undefined}), '');
	assert.equal(buildQuery({period: '7d', compare: undefined, referrer: '', page: '/a?b=c&d'}), '?period=7d&referrer=&page=%2Fa%3Fb%3Dc%26d');
});
