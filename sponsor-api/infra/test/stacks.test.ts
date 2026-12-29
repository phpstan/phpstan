import { App } from 'aws-cdk-lib';
import { Match, Template } from 'aws-cdk-lib/assertions';
import { describe, expect, it } from 'vitest';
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
