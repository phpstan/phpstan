import { App } from 'aws-cdk-lib';
import { Match, Template } from 'aws-cdk-lib/assertions';
import { Code } from 'aws-cdk-lib/aws-lambda';
import { globSync, readFileSync } from 'node:fs';
import * as path from 'node:path';
import { describe, expect, it } from 'vitest';
import { ApiStack, secrets } from '../lib/api-stack';
import { DataStack } from '../lib/data-stack';
import { TestStack } from '../lib/test-stack';

const env = { account: '123456789012', region: 'eu-west-1' };

describe('DataStack', () => {
	const stack = new DataStack(new App(), 'Data', { env });
	const template = Template.fromStack(stack);

	it('keeps the database when the stack changes or goes away', () => {
		expect(stack.terminationProtection).toBe(true);
		template.hasResource('AWS::DSQL::Cluster', {
			DeletionPolicy: 'Retain',
			UpdateReplacePolicy: 'Retain',
			Properties: { DeletionProtectionEnabled: true },
		});
		template.hasResource('AWS::Backup::BackupVault', { DeletionPolicy: 'Retain' });
	});

	it('backs up the cluster every day for 35 days', () => {
		const [clusterId] = Object.keys(template.findResources('AWS::DSQL::Cluster'));
		template.hasResourceProperties('AWS::Backup::BackupPlan', {
			BackupPlan: {
				BackupPlanRule: [Match.objectLike({
					ScheduleExpression: 'cron(0 2 * * ? *)',
					Lifecycle: { DeleteAfterDays: 35 },
				})],
			},
		});
		template.hasResourceProperties('AWS::Backup::BackupSelection', {
			BackupSelection: { Resources: [{ 'Fn::GetAtt': [clusterId, 'ResourceArn'] }] },
		});
	});
});

describe('Buckets', () => {
	const data = Template.fromStack(new DataStack(new App(), 'Data', { env }));
	const test = Template.fromStack(new TestStack(new App(), 'Test', {
		env,
		githubOrg: 'phpstan',
		githubRepo: 'phpstan',
		deployBranch: '2.4.x',
	}));

	it.each([['production', data], ['test', test]])('blocks public access and plain HTTP in %s', (_, template) => {
		template.hasResourceProperties('AWS::S3::Bucket', {
			BucketName: Match.stringLikeRegexp('-invoices$'),
			PublicAccessBlockConfiguration: {
				BlockPublicAcls: true,
				BlockPublicPolicy: true,
				IgnorePublicAcls: true,
				RestrictPublicBuckets: true,
			},
		});
		template.hasResourceProperties('AWS::S3::BucketPolicy', {
			PolicyDocument: Match.objectLike({
				Statement: [Match.objectLike({
					Effect: 'Deny',
					Condition: { Bool: { 'aws:SecureTransport': 'false' } },
				})],
			}),
		});
	});

	it('keeps the logos in a private bucket of their own', () => {
		data.resourceCountIs('AWS::S3::Bucket', 2);
		data.hasResource('AWS::S3::Bucket', {
			DeletionPolicy: 'Retain',
			Properties: {
				BucketName: 'phpstan-org-sponsors-logos',
				PublicAccessBlockConfiguration: {
					BlockPublicAcls: true,
					BlockPublicPolicy: true,
					IgnorePublicAcls: true,
					RestrictPublicBuckets: true,
				},
			},
		});
	});

	it('never deletes a production invoice', () => {
		data.hasResource('AWS::S3::Bucket', {
			DeletionPolicy: 'Retain',
			Properties: {
				BucketName: 'phpstan-org-sponsors-invoices',
				VersioningConfiguration: { Status: 'Enabled' },
				LifecycleConfiguration: Match.absent(),
			},
		});
	});
});

describe('TestStack', () => {
	const template = Template.fromStack(new TestStack(new App(), 'Test', {
		env,
		githubOrg: 'phpstan',
		githubRepo: 'phpstan',
		deployBranch: '2.4.x',
	}));

	it('lets the tests use the test cluster and bucket, and nothing else', () => {
		const [clusterId] = Object.keys(template.findResources('AWS::DSQL::Cluster'));
		const [bucketId] = Object.keys(template.findResources('AWS::S3::Bucket'));
		template.resourceCountIs('AWS::IAM::Policy', 1);
		template.hasResourceProperties('AWS::IAM::Policy', {
			PolicyDocument: {
				Statement: [
					{
						Action: 'dsql:DbConnectAdmin',
						Effect: 'Allow',
						Resource: { 'Fn::GetAtt': [clusterId, 'ResourceArn'] },
					},
					{
						Action: ['s3:GetObject', 's3:PutObject'],
						Effect: 'Allow',
						Resource: { 'Fn::Join': ['', [{ 'Fn::GetAtt': [bucketId, 'Arn'] }, '/*']] },
					},
				],
			},
		});
	});

	it('trusts only pull requests and the main branch of this repository', () => {
		template.hasResourceProperties('AWS::IAM::Role', {
			AssumeRolePolicyDocument: {
				Statement: [Match.objectLike({
					Condition: {
						StringEquals: {
							'token.actions.githubusercontent.com:aud': 'sts.amazonaws.com',
							'token.actions.githubusercontent.com:sub': [
								'repo:phpstan/phpstan:pull_request',
								'repo:phpstan/phpstan:ref:refs/heads/2.4.x',
							],
						},
					},
				})],
			},
		});
	});
});

describe('ApiStack', () => {
	const app = new App();
	const template = Template.fromStack(new ApiStack(app, 'Api', {
		env,
		data: new DataStack(app, 'Data', { env }),
		code: Code.fromAsset(__dirname),
		hostedZoneId: 'Z1',
		hostedZoneName: 'example.com',
		domainName: 'api.example.com',
		websiteOrigin: 'https://example.com',
		alarmEmail: 'alarm@example.com',
	}));
	const [web, worker, console] = ['web', 'worker', 'console'].map((name) => {
		const [lambda] = Object.values(template.findResources('AWS::Lambda::Function', { Properties: { FunctionName: `phpstan-org-sponsors-${name}` } }));
		return lambda;
	});

	it('gives the app every environment variable that it reads', () => {
		const root = path.join(__dirname, '..', '..');
		const read = globSync('{config,src}/**/*.{php,yaml}', { cwd: root, exclude: ['config/reference.php', 'config/packages/local_env.yaml'] })
			.flatMap((file) => [...readFileSync(path.join(root, file), 'utf8').matchAll(/%env\((?:\w*:)*(\w+)\)%|env: '(?:\w*:)*(\w+)'/g)])
			.map(([, inConfig, inCode]) => inConfig ?? inCode);
		// the first one only outside Lambda, the second has a default, and Lambda sets the third
		const others = ['DATABASE_PASSWORD', 'WEBSITE_URL', 'AWS_REGION'];
		expect(read).toEqual(expect.arrayContaining(secrets));
		for (const lambda of [web, worker, console]) {
			expect([...Object.keys(lambda.Properties.Environment.Variables), ...others]).toEqual(expect.arrayContaining(read));
		}
	});

	it('keeps secrets out of the template', () => {
		for (const lambda of [web, worker, console]) {
			for (const secret of secrets) {
				expect(lambda.Properties.Environment.Variables[secret]).toMatch(/^bref-ssm:/);
			}
		}
	});

	it('migrates the database before new code starts', () => {
		const [trigger] = Object.keys(template.findResources('Custom::Trigger'));
		for (const lambda of [web, worker, console]) {
			expect(lambda.DependsOn).toContain(trigger);
		}
	});

	it('never hands over a message that is still being handled', () => {
		const [queue] = Object.values(template.findResources('AWS::SQS::Queue', { Properties: { RedrivePolicy: Match.anyValue() } }));
		expect(queue.Properties.FifoQueue).toBe(true);
		expect(queue.Properties.VisibilityTimeout).toBeGreaterThan(worker.Properties.Timeout);
		template.hasResourceProperties('AWS::Lambda::EventSourceMapping', { BatchSize: 1 });
	});

	it('answers browsers only on the website', () => {
		template.hasResourceProperties('AWS::ApiGatewayV2::Api', {
			CorsConfiguration: Match.objectLike({ AllowOrigins: ['https://example.com'], AllowCredentials: true }),
			DisableExecuteApiEndpoint: true,
		});
	});

	it('may not delete an invoice', () => {
		for (const policy of Object.values(template.findResources('AWS::IAM::Policy'))) {
			expect(JSON.stringify(policy)).not.toMatch(/s3:(\*|Delete)/);
		}
	});
});
