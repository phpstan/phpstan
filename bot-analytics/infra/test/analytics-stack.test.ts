import * as cdk from 'aws-cdk-lib';
import { Match, Template } from 'aws-cdk-lib/assertions';
import * as lambda from 'aws-cdk-lib/aws-lambda';
import * as s3deploy from 'aws-cdk-lib/aws-s3-deployment';
import { describe, expect, it } from 'vitest';
import { AnalyticsStack } from '../lib/analytics-stack';

const template = Template.fromStack(new AnalyticsStack(new cdk.App(), 'TestAnalytics', {
	env: { account: '928192134594', region: 'us-east-1' },
	apiCode: lambda.Code.fromAsset(__dirname),
	app: s3deploy.Source.data('index.html', ''),
	hostedZoneId: 'Z123',
	hostedZoneName: 'example.com',
	domainName: 'analytics.example.com',
	mcpProjectId: 'project',
	mcpUserId: 'user',
}));

describe('AnalyticsStack', () => {
	// The passkey and the cookie work only when all three are the same.
	it('serves the app and the API from the origin of the passkey', () => {
		template.hasResourceProperties('AWS::Lambda::Function', {
			FunctionName: 'phpstan-org-bot-analytics-api',
			Environment: { Variables: Match.objectLike({ ORIGIN: 'https://analytics.example.com' }) },
		});
		template.hasResourceProperties('AWS::CloudFront::Distribution', {
			DistributionConfig: Match.objectLike({
				Aliases: ['analytics.example.com'],
				CacheBehaviors: [Match.objectLike({ PathPattern: '/api/*', AllowedMethods: Match.arrayWith(['POST', 'DELETE']) })],
			}),
		});
	});

	// The MCP server passes any SQL to Athena, which checks these permissions.
	it('cannot change the data', () => {
		const statements = Object.values(template.findResources('AWS::IAM::Policy'))
			.filter((policy) => JSON.stringify(policy).includes('athena:StartQueryExecution'))
			.flatMap((policy) => policy.Properties.PolicyDocument.Statement as { Action: string | string[] }[]);
		const actions = statements.flatMap(({ Action }) => Action).filter((action) => /^(athena|glue|s3):/.test(action));

		expect(actions).toContain('s3:GetObject');
		expect(actions.filter((action) => !/:(Get|List)/.test(action))).toEqual(['athena:StartQueryExecution']);
	});

	it('lets DynamoDB delete expired sessions', () => {
		template.hasResourceProperties('AWS::DynamoDB::GlobalTable', {
			TimeToLiveSpecification: { AttributeName: 'expiresAt', Enabled: true },
		});
	});

	it('serves the app on every address except for its files', () => {
		const [fn] = Object.values(template.findResources('AWS::CloudFront::Function'));
		const handler = new Function(`${fn.Properties.FunctionCode}; return handler;`)() as (event: { request: { uri: string } }) => { uri: string };
		const rewrite = (uri: string) => handler({ request: { uri } }).uri;

		expect(rewrite('/bots/Claude-User')).toBe('/index.html');
		expect(rewrite('/bots/a.b')).toBe('/index.html');
		expect(rewrite('/assets/index-abc.js')).toBe('/assets/index-abc.js');
	});
});
