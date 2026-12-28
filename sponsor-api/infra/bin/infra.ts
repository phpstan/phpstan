#!/usr/bin/env node
import * as cdk from 'aws-cdk-lib';
import { DataStack } from '../lib/data-stack';
import { TestStack } from '../lib/test-stack';

const app = new cdk.App();

const env = { account: '928192134594', region: 'eu-west-1' };

new DataStack(app, 'PhpstanOrgSponsorsData', {
	env,
	description: 'The database and invoice PDFs of phpstan.org sponsorships.',
});

new TestStack(app, 'PhpstanOrgSponsorsTest', {
	env,
	githubOrg: 'phpstan',
	githubRepo: 'phpstan',
	deployBranch: '2.4.x',
	description: 'The database and invoice PDFs of the phpstan.org sponsorship tests.',
});
