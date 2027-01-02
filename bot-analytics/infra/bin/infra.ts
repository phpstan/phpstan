#!/usr/bin/env node
import { packagePhpCode } from '@bref.sh/constructs';
import * as cdk from 'aws-cdk-lib';
import * as s3deploy from 'aws-cdk-lib/aws-s3-deployment';
import * as path from 'node:path';
import { AnalyticsStack } from '../lib/analytics-stack';

const app = new cdk.App();
const analytics = path.join(__dirname, '..', '..');

new AnalyticsStack(app, 'PhpstanOrgBotAnalytics', {
	// where website/infra has the access logs, and where CloudFront needs its certificate
	env: { account: '928192134594', region: 'us-east-1' },
	// Only what production needs, see .github/workflows/bot-analytics.yml
	apiCode: packagePhpCode(path.join(analytics, 'api'), {
		ignoreMode: cdk.IgnoreMode.GIT,
		exclude: ['/.phpcs.cache', '/.phpunit.cache', '/build', '/tests', '/var/*', '!/var/cache', '/var/cache/*', '!/var/cache/prod'],
	}),
	app: s3deploy.Source.asset(path.join(analytics, 'app', 'dist')),
	hostedZoneId: 'Z3OJGVJEUUWZDN',
	hostedZoneName: 'phpstan.org',
	domainName: 'botanalytics.phpstan.org',
	description: 'The traffic dashboard of phpstan.org: its API on Lambda, the app on CloudFront and the passkey in DynamoDB.',
});
