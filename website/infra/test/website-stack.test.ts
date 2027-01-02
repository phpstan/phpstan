import { App } from 'aws-cdk-lib';
import { Match, Template } from 'aws-cdk-lib/assertions';
import { describe, it } from 'vitest';
import { WebsiteStack } from '../lib/website-stack';

const baseProps = {
	env: { account: '928192134594', region: 'us-east-1' },
	githubOrg: 'phpstan',
	githubRepo: 'phpstan',
	deployBranch: '2.4.x',
	oidcProviderArn: 'arn:aws:iam::928192134594:oidc-provider/token.actions.githubusercontent.com',
	hostedZoneId: 'Z3OJGVJEUUWZDN',
	hostedZoneName: 'phpstan.org',
	apexDomain: 'phpstan.org',
	wwwDomain: 'www.phpstan.org',
	testDomain: 'new.phpstan.org',
	alarmEmail: 'alarms@example.com',
};

function synthesize(): Template {
	const app = new App();
	const stack = new WebsiteStack(app, 'TestWebsite', baseProps);
	return Template.fromStack(stack);
}

describe('WebsiteStack', () => {
	const template = synthesize();

	it('creates a private S3 bucket with versioning and SSL enforcement', () => {
		template.hasResourceProperties('AWS::S3::Bucket', {
			BucketName: 'phpstan-org-web',
			PublicAccessBlockConfiguration: {
				BlockPublicAcls: true,
				BlockPublicPolicy: true,
				IgnorePublicAcls: true,
				RestrictPublicBuckets: true,
			},
			VersioningConfiguration: { Status: 'Enabled' },
		});
	});

	it('attaches the bucket policy to deny insecure transport', () => {
		template.hasResourceProperties('AWS::S3::BucketPolicy', {
			PolicyDocument: Match.objectLike({
				Statement: Match.arrayWith([
					Match.objectLike({
						Effect: 'Deny',
						Condition: { Bool: { 'aws:SecureTransport': 'false' } },
					}),
				]),
			}),
		});
	});

	it('creates an Origin Access Control', () => {
		template.resourceCountIs('AWS::CloudFront::OriginAccessControl', 1);
	});

	it('creates the CloudFront Function on the JS 2.0 runtime', () => {
		template.hasResourceProperties('AWS::CloudFront::Function', {
			Name: 'phpstan-org-edge',
			FunctionConfig: Match.objectLike({ Runtime: 'cloudfront-js-2.0' }),
		});
	});

	it('creates a Response Headers Policy with HSTS, XCTO, XFO, Referrer-Policy and no X-XSS-Protection', () => {
		template.hasResourceProperties('AWS::CloudFront::ResponseHeadersPolicy', {
			ResponseHeadersPolicyConfig: Match.objectLike({
				SecurityHeadersConfig: Match.objectLike({
					StrictTransportSecurity: Match.objectLike({
						AccessControlMaxAgeSec: 365 * 24 * 60 * 60,
						IncludeSubdomains: true,
						Preload: true,
						Override: true,
					}),
					ContentTypeOptions: { Override: true },
					FrameOptions: { FrameOption: 'SAMEORIGIN', Override: true },
					ReferrerPolicy: { ReferrerPolicy: 'strict-origin-when-cross-origin', Override: true },
				}),
			}),
		});
		template.hasResourceProperties('AWS::CloudFront::ResponseHeadersPolicy', {
			ResponseHeadersPolicyConfig: {
				SecurityHeadersConfig: Match.not(Match.objectLike({ XSSProtection: Match.anyValue() })),
			},
		});
	});

	it('serves all three aliases (apex + www + staging) from one distribution', () => {
		template.hasResourceProperties('AWS::CloudFront::Distribution', {
			DistributionConfig: Match.objectLike({
				Aliases: Match.arrayWith(['phpstan.org', 'www.phpstan.org', 'new.phpstan.org']),
				DefaultCacheBehavior: Match.objectLike({
					ViewerProtocolPolicy: 'redirect-to-https',
					Compress: true,
					FunctionAssociations: Match.arrayWith([
						Match.objectLike({ EventType: 'viewer-request' }),
					]),
					ResponseHeadersPolicyId: Match.anyValue(),
				}),
				HttpVersion: 'http2and3',
				IPV6Enabled: true,
				ViewerCertificate: Match.objectLike({
					MinimumProtocolVersion: 'TLSv1.2_2021',
				}),
			}),
		});
	});

	it('serves the styled /404.html (as a 404) for 403 and 404 origin responses', () => {
		template.hasResourceProperties('AWS::CloudFront::Distribution', {
			DistributionConfig: Match.objectLike({
				CustomErrorResponses: Match.arrayWith([
					Match.objectLike({
						ErrorCode: 403,
						ResponseCode: 404,
						ResponsePagePath: '/404.html',
					}),
					Match.objectLike({
						ErrorCode: 404,
						ResponseCode: 404,
						ResponsePagePath: '/404.html',
					}),
				]),
			}),
		});
	});

	it('issues an ACM cert covering all three names', () => {
		template.hasResourceProperties('AWS::CertificateManager::Certificate', {
			DomainName: 'phpstan.org',
			SubjectAlternativeNames: Match.arrayWith(['www.phpstan.org', 'new.phpstan.org']),
		});
	});

	it('manages only the staging Route 53 record (apex + www were created out-of-band)', () => {
		template.resourceCountIs('AWS::Route53::RecordSet', 2);
		template.hasResourceProperties('AWS::Route53::RecordSet', {
			Name: 'new.phpstan.org.',
			Type: 'A',
		});
		template.hasResourceProperties('AWS::Route53::RecordSet', {
			Name: 'new.phpstan.org.',
			Type: 'AAAA',
		});
	});

	it('creates the website-deploy role scoped to the 2.4.x branch via OIDC', () => {
		template.hasResourceProperties('AWS::IAM::Role', {
			RoleName: 'phpstan-org-website-deploy',
			AssumeRolePolicyDocument: Match.objectLike({
				Statement: Match.arrayWith([
					Match.objectLike({
						Action: 'sts:AssumeRoleWithWebIdentity',
						Condition: {
							StringEquals: { 'token.actions.githubusercontent.com:aud': 'sts.amazonaws.com' },
							StringLike: {
								'token.actions.githubusercontent.com:sub': 'repo:phpstan/phpstan:ref:refs/heads/2.4.x',
							},
						},
					}),
				]),
			}),
		});
	});

	it('delivers access logs to a private bucket that deletes them after 90 days', () => {
		template.hasResourceProperties('AWS::S3::Bucket', {
			BucketName: 'phpstan-org-access-logs',
			PublicAccessBlockConfiguration: {
				BlockPublicAcls: true,
				BlockPublicPolicy: true,
				IgnorePublicAcls: true,
				RestrictPublicBuckets: true,
			},
			LifecycleConfiguration: {
				Rules: [{ ExpirationInDays: 90, Status: 'Enabled' }],
			},
			VersioningConfiguration: Match.absent(), // old versions would outlive the expiration
		});
		template.hasResourceProperties('AWS::Logs::DeliverySource', {
			LogType: 'ACCESS_LOGS',
		});
		template.hasResourceProperties('AWS::Logs::Delivery', {
			RecordFields: Match.arrayWith(['cs(User-Agent)', 'viewer-request-log-data']),
		});
	});

	it('makes the access logs a table with saved queries', () => {
		template.hasResourceProperties('AWS::Glue::Table', {
			TableInput: {
				Parameters: Match.objectLike({
					'skip.header.line.count': '2',
					'storage.location.template': {
						'Fn::Join': ['', ['s3://', Match.anyValue(), '/AWSLogs/928192134594/CloudFront/${day}']],
					},
				}),
				StorageDescriptor: Match.objectLike({
					// in the order of the logged fields
					Columns: Match.arrayWith([
						{ Name: 'c_ip', Type: 'string' },
						{ Name: 'sc_status', Type: 'int' },
						{ Name: 'cs_user_agent', Type: 'string' },
						{ Name: 'viewer_request_log_data', Type: 'string' },
					]),
				}),
			},
		});
		template.hasResourceProperties('AWS::Athena::NamedQuery', { Name: 'AI agents by day' });
	});

	it('counts the logged requests every hour', () => {
		template.hasResourceProperties('AWS::Glue::Table', {
			Name: 'page_requests',
			OpenTableFormatInput: { IcebergInput: Match.objectLike({ MetadataOperation: 'CREATE' }) },
			// CloudFormation refuses both at once
			TableInput: Match.absent(),
		});
		template.hasResourceProperties('AWS::Scheduler::Schedule', {
			Name: 'phpstan-org-page-requests-update',
			ScheduleExpression: 'cron(20 * * * ? *)',
			Target: Match.objectLike({
				Arn: { 'Fn::Join': ['', ['arn:', { Ref: 'AWS::Partition' }, ':scheduler:::aws-sdk:athena:startQueryExecution']] },
				Input: Match.stringLikeRegexp('"QueryString":"MERGE INTO phpstan_org.page_requests .*"WorkGroup":"phpstan-org-page-requests"'),
			}),
		});
	});

	it('keeps the counts after the access logs are deleted', () => {
		template.hasResourceProperties('AWS::S3::Bucket', {
			BucketName: 'phpstan-org-page-requests',
			LifecycleConfiguration: Match.absent(),
		});
	});
});
