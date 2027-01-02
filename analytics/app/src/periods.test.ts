import assert from 'node:assert/strict';
import {test} from 'node:test';
import {daysOf} from './periods.ts';

test('periods count days in UTC and cross months and years', () => {
	// already the next day in Prague
	const now = new Date('2027-01-02T23:30:00Z');

	assert.deepEqual(daysOf('today', now), {from: '2027-01-02', to: '2027-01-02'});
	assert.deepEqual(daysOf('yesterday', now), {from: '2027-01-01', to: '2027-01-01'});
	assert.deepEqual(daysOf('7d', now), {from: '2026-12-27', to: '2027-01-02'});
	assert.deepEqual(daysOf('30d', now), {from: '2026-12-04', to: '2027-01-02'});
	assert.deepEqual(daysOf('90d', now), {from: '2026-10-05', to: '2027-01-02'});
	assert.deepEqual(daysOf('month', now), {from: '2027-01-01', to: '2027-01-02'});
	assert.deepEqual(daysOf('last_month', now), {from: '2026-12-01', to: '2026-12-31'});
	assert.deepEqual(daysOf('year', now), {from: '2027-01-01', to: '2027-01-02'});
	assert.deepEqual(daysOf('last_year', now), {from: '2026-01-01', to: '2026-12-31'});
	assert.deepEqual(daysOf('last_month', new Date('2028-03-31T12:00:00Z')), {from: '2028-02-01', to: '2028-02-29'});
});
