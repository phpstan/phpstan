#!/usr/bin/env node
import { packagePhpCode } from '@bref.sh/constructs';
import * as cdk from 'aws-cdk-lib';
import * as path from 'node:path';
import { ApiStack } from '../lib/api-stack';
import { DataStack } from '../lib/data-stack';
import { TestStack } from '../lib/test-stack';

const app = new cdk.App();

const env = { account: '928192134594', region: 'eu-west-1' };

const data = new DataStack(app, 'PhpstanOrgSponsorsData', {
	env,
	description: 'The database and invoice PDFs of phpstan.org sponsorships.',
});

new ApiStack(app, 'PhpstanOrgSponsorsApi', {
	env,
	data,
	// Only what production needs, see .github/workflows/sponsor-api.yml
	code: packagePhpCode(path.join(__dirname, '..', '..'), {
		// so that /emails leaves templates/emails in
		ignoreMode: cdk.IgnoreMode.GIT,
		exclude: ['/.phpcs.cache', '/.phpunit.cache', '/build', '/emails', '/infra', '/var/*', '!/var/cache', '/var/cache/*', '!/var/cache/prod'],
	}),
	hostedZoneId: 'Z3OJGVJEUUWZDN',
	hostedZoneName: 'phpstan.org',
	domainName: 'sponsor-api.phpstan.org',
	websiteOrigin: 'https://phpstan.org',
	alarmEmail: 'ondrej@mirtes.cz',
	description: 'The API of phpstan.org sponsorships: Lambda functions, their queue, daily commands and alarms.',
});

new TestStack(app, 'PhpstanOrgSponsorsTest', {
	env,
	githubOrg: 'phpstan',
	githubRepo: 'phpstan',
	deployBranch: '2.4.x',
	description: 'The database and invoice PDFs of the phpstan.org sponsorship tests.',
});
