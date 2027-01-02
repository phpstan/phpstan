import * as cdk from 'aws-cdk-lib';
import * as athena from 'aws-cdk-lib/aws-athena';
import * as acm from 'aws-cdk-lib/aws-certificatemanager';
import * as cloudfront from 'aws-cdk-lib/aws-cloudfront';
import * as origins from 'aws-cdk-lib/aws-cloudfront-origins';
import * as events from 'aws-cdk-lib/aws-events';
import * as eventsTargets from 'aws-cdk-lib/aws-events-targets';
import * as glue from 'aws-cdk-lib/aws-glue';
import * as iam from 'aws-cdk-lib/aws-iam';
import * as logs from 'aws-cdk-lib/aws-logs';
import * as route53 from 'aws-cdk-lib/aws-route53';
import * as route53Targets from 'aws-cdk-lib/aws-route53-targets';
import * as s3 from 'aws-cdk-lib/aws-s3';
import * as scheduler from 'aws-cdk-lib/aws-scheduler';
import * as schedulerTargets from 'aws-cdk-lib/aws-scheduler-targets';
import * as sns from 'aws-cdk-lib/aws-sns';
import * as subscriptions from 'aws-cdk-lib/aws-sns-subscriptions';
import { Construct } from 'constructs';
import * as path from 'node:path';
import { accessLogsQueries, updatePageRequests } from './access-logs-queries';

// What CloudFront logs about each request, with the types for Athena, which tells
// the fields apart only by their order.
const accessLogFields = {
	'date': 'date',
	'time': 'string',
	'c-ip': 'string',
	'c-country': 'string',
	'asn': 'string',
	'cs-method': 'string',
	'x-host-header': 'string',
	'cs-uri-stem': 'string',
	'cs-uri-query': 'string',
	'sc-status': 'int',
	'sc-content-type': 'string',
	'sc-bytes': 'bigint',
	'cs(Referer)': 'string',
	'cs(User-Agent)': 'string',
	'viewer-request-log-data': 'string', // written by the edge function
};

export interface WebsiteStackProps extends cdk.StackProps {
	readonly githubOrg: string;
	readonly githubRepo: string;
	readonly deployBranch: string;
	readonly oidcProviderArn: string;
	readonly hostedZoneId: string;
	readonly hostedZoneName: string;
	readonly apexDomain: string;
	readonly wwwDomain: string;
	readonly testDomain: string;
	/** Gets a message when the hourly update of page_requests fails. */
	readonly alarmEmail: string;
}

// The website infrastructure: private S3 bucket served via CloudFront with OAC,
// a single CloudFront Function 2.0 handling host redirect + URL rewriting, a
// Response Headers Policy for security headers, ACM cert (DNS-validated), and a
// Route 53 record for the staging alias.
//
// The distribution carries all three aliases (apex + www + `new.phpstan.org`)
// at all times — the staging alias stays around as a useful pre-deploy URL.
// The apex and www Route 53 records were created out-of-band during the
// initial cutover from the legacy distributions and are NOT managed by CDK,
// because CloudFormation can't UPSERT a Route 53 record that already exists
// from a separate API call. Only the `new.phpstan.org` record is managed here.
export class WebsiteStack extends cdk.Stack {
	readonly bucket: s3.Bucket;
	readonly distribution: cloudfront.Distribution;
	readonly websiteDeployRole: iam.Role;

	constructor(scope: Construct, id: string, props: WebsiteStackProps) {
		super(scope, id, props);

		this.bucket = new s3.Bucket(this, 'WebsiteBucket', {
			bucketName: 'phpstan-org-web',
			blockPublicAccess: s3.BlockPublicAccess.BLOCK_ALL,
			encryption: s3.BucketEncryption.S3_MANAGED,
			versioned: true,
			removalPolicy: cdk.RemovalPolicy.RETAIN,
			enforceSSL: true,
		});

		const hostedZone = route53.HostedZone.fromHostedZoneAttributes(this, 'HostedZone', {
			hostedZoneId: props.hostedZoneId,
			zoneName: props.hostedZoneName,
		});

		// One cert covers everything from day one: the test alias plus both prod
		// aliases. Flipping `productionAliases` later is alias-only — no cert churn.
		const certificate = new acm.Certificate(this, 'Certificate', {
			domainName: props.apexDomain,
			subjectAlternativeNames: [props.wwwDomain, props.testDomain],
			validation: acm.CertificateValidation.fromDns(hostedZone),
		});

		const edgeFunction = new cloudfront.Function(this, 'EdgeFunction', {
			functionName: 'phpstan-org-edge',
			comment: 'Viewer-request: www->apex 301, .html strip 301, clean-URL rewrite. Replaces Lambda@Edge.',
			runtime: cloudfront.FunctionRuntime.JS_2_0,
			code: cloudfront.FunctionCode.fromFile({
				filePath: path.join(__dirname, '..', 'functions', 'phpstan-org-edge.js'),
			}),
		});

		const responseHeadersPolicy = new cloudfront.ResponseHeadersPolicy(this, 'SecurityHeadersPolicy', {
			responseHeadersPolicyName: 'phpstan-org-security-headers',
			comment: 'HSTS, X-Content-Type-Options, X-Frame-Options, Referrer-Policy. Replaces secure-headers-response CF Function.',
			securityHeadersBehavior: {
				strictTransportSecurity: {
					accessControlMaxAge: cdk.Duration.days(365),
					includeSubdomains: true,
					preload: true,
					override: true,
				},
				contentTypeOptions: { override: true },
				frameOptions: {
					frameOption: cloudfront.HeadersFrameOption.SAMEORIGIN,
					override: true,
				},
				referrerPolicy: {
					referrerPolicy: cloudfront.HeadersReferrerPolicy.STRICT_ORIGIN_WHEN_CROSS_ORIGIN,
					override: true,
				},
			},
		});

		const domainNames = [props.apexDomain, props.wwwDomain, props.testDomain];

		this.distribution = new cloudfront.Distribution(this, 'Distribution', {
			comment: 'phpstan.org website',
			domainNames,
			certificate,
			defaultRootObject: 'index.html',
			minimumProtocolVersion: cloudfront.SecurityPolicyProtocol.TLS_V1_2_2021,
			priceClass: cloudfront.PriceClass.PRICE_CLASS_100,
			httpVersion: cloudfront.HttpVersion.HTTP2_AND_3,
			enableIpv6: true,
			defaultBehavior: {
				origin: origins.S3BucketOrigin.withOriginAccessControl(this.bucket),
				viewerProtocolPolicy: cloudfront.ViewerProtocolPolicy.REDIRECT_TO_HTTPS,
				allowedMethods: cloudfront.AllowedMethods.ALLOW_GET_HEAD,
				cachedMethods: cloudfront.CachedMethods.CACHE_GET_HEAD,
				compress: true,
				cachePolicy: cloudfront.CachePolicy.CACHING_OPTIMIZED,
				responseHeadersPolicy,
				functionAssociations: [{
					function: edgeFunction,
					eventType: cloudfront.FunctionEventType.VIEWER_REQUEST,
				}],
			},
			// A missing object behind OAC returns 403 from S3 (there is no
			// s3:ListBucket grant), and the edge function rewrites unknown clean
			// URLs to `.html` before they reach the origin. Map both 403 and 404
			// to the styled /404.html, served with a real 404 status.
			errorResponses: [
				{
					httpStatus: 403,
					responseHttpStatus: 404,
					responsePagePath: '/404.html',
					ttl: cdk.Duration.minutes(5),
				},
				{
					httpStatus: 404,
					responseHttpStatus: 404,
					responsePagePath: '/404.html',
					ttl: cdk.Duration.minutes(5),
				},
			],
		});

		this.createAccessLogs(props.alarmEmail);

		const distributionTarget = route53.RecordTarget.fromAlias(
			new route53Targets.CloudFrontTarget(this.distribution),
		);
		new route53.ARecord(this, 'TestARecord', {
			zone: hostedZone,
			recordName: props.testDomain,
			target: distributionTarget,
		});
		new route53.AaaaRecord(this, 'TestAaaaRecord', {
			zone: hostedZone,
			recordName: props.testDomain,
			target: distributionTarget,
		});

		this.websiteDeployRole = this.createWebsiteDeployRole(props);

		new cdk.CfnOutput(this, 'BucketName', {
			value: this.bucket.bucketName,
			description: 'S3 bucket name for the website',
			exportName: 'PhpstanOrgWebsiteBucketName',
		});
		new cdk.CfnOutput(this, 'DistributionId', {
			value: this.distribution.distributionId,
			description: 'CloudFront distribution ID',
			exportName: 'PhpstanOrgWebsiteDistributionId',
		});
		new cdk.CfnOutput(this, 'DistributionDomain', {
			value: this.distribution.distributionDomainName,
			description: 'CloudFront default domain (for testing without alias)',
		});
		new cdk.CfnOutput(this, 'WebsiteDeployRoleArn', {
			value: this.websiteDeployRole.roleArn,
			description: 'Role ARN for the website GitHub Actions workflow',
			exportName: 'PhpstanOrgWebsiteDeployRoleArn',
		});
	}

	// CloudFront standard logging (v2) to S3. Visits by AI agents and crawlers show
	// up only here, because they don't run the JavaScript of Fathom Analytics.
	private createAccessLogs(alarmEmail: string): void {
		const bucket = new s3.Bucket(this, 'AccessLogsBucket', {
			bucketName: 'phpstan-org-access-logs',
			blockPublicAccess: s3.BlockPublicAccess.BLOCK_ALL,
			encryption: s3.BucketEncryption.S3_MANAGED,
			enforceSSL: true,
			// The logs contain IP addresses, so they must not be kept forever.
			lifecycleRules: [{ expiration: cdk.Duration.days(90) }],
			// Unlike RETAIN, this removes the bucket when the deploy that creates it is
			// rolled back. A leftover bucket would block the next deploy by its name.
			removalPolicy: cdk.RemovalPolicy.RETAIN_ON_UPDATE_OR_DELETE,
		});
		bucket.addToResourcePolicy(new iam.PolicyStatement({
			sid: 'AWSLogDeliveryWrite',
			principals: [new iam.ServicePrincipal('delivery.logs.amazonaws.com')],
			actions: ['s3:PutObject'],
			resources: [bucket.arnForObjects(`AWSLogs/${this.account}/*`)],
			conditions: {
				StringEquals: {
					's3:x-amz-acl': 'bucket-owner-full-control',
					'aws:SourceAccount': this.account,
				},
				ArnLike: {
					'aws:SourceArn': `arn:aws:logs:${this.region}:${this.account}:delivery-source:*`,
				},
			},
		}));

		const source = new logs.CfnDeliverySource(this, 'AccessLogsSource', {
			name: 'phpstan-org-access-logs',
			logType: 'ACCESS_LOGS',
			resourceArn: this.distribution.distributionArn,
		});
		const destination = new logs.CfnDeliveryDestination(this, 'AccessLogsDestination', {
			name: 'phpstan-org-access-logs',
			destinationResourceArn: bucket.bucketArn,
			outputFormat: 'w3c',
		});
		const delivery = new logs.CfnDelivery(this, 'AccessLogsDelivery', {
			deliverySourceName: source.ref,
			deliveryDestinationArn: destination.attrArn,
			fieldDelimiter: '\t',
			// CloudFront puts AWSLogs/<account>/CloudFront/ in front of this.
			s3SuffixPath: '{yyyy}/{MM}/{dd}/{HH}',
			recordFields: Object.keys(accessLogFields),
		});
		delivery.node.addDependency(bucket.policy!);

		const database = this.createAccessLogsTable(bucket);
		this.createPageRequestsTable(database, bucket, alarmEmail);

		new cdk.CfnOutput(this, 'AccessLogsBucketName', {
			value: bucket.bucketName,
			description: 'S3 bucket with the CloudFront access logs',
			exportName: 'PhpstanOrgAccessLogsBucketName',
		});
	}

	// The access logs as a table for Athena, with saved queries about AI agents.
	private createAccessLogsTable(bucket: s3.Bucket): glue.CfnDatabase {
		const database = new glue.CfnDatabase(this, 'AccessLogsDatabase', {
			catalogId: this.account,
			databaseInput: { name: 'phpstan_org' },
		});
		const location = `s3://${bucket.bucketName}/AWSLogs/${this.account}/CloudFront`;
		const table = new glue.CfnTable(this, 'AccessLogsTable', {
			catalogId: this.account,
			databaseName: database.ref,
			tableInput: {
				name: 'access_logs',
				tableType: 'EXTERNAL_TABLE',
				partitionKeys: [{ name: 'day', type: 'string', comment: 'In UTC, as yyyy/MM/dd. Filter by it: Athena charges for the data it reads.' }],
				parameters: {
					EXTERNAL: 'TRUE',
					'skip.header.line.count': '2',
					// Athena works the partitions out from these, so nobody has to add a new one every day.
					'projection.enabled': 'true',
					'projection.day.type': 'date',
					'projection.day.format': 'yyyy/MM/dd',
					'projection.day.range': 'NOW-91DAYS,NOW',
					'storage.location.template': `${location}/\${day}`,
				},
				storageDescriptor: {
					location,
					inputFormat: 'org.apache.hadoop.mapred.TextInputFormat',
					outputFormat: 'org.apache.hadoop.hive.ql.io.HiveIgnoreKeyTextOutputFormat',
					serdeInfo: {
						serializationLibrary: 'org.apache.hadoop.hive.serde2.lazy.LazySimpleSerDe',
						parameters: { 'field.delim': '\t', 'serialization.format': '\t' },
					},
					// such as cs_user_agent for cs(User-Agent)
					columns: Object.entries(accessLogFields).map(([field, type]) => ({
						name: field.toLowerCase().replace(/\W+/g, ' ').trim().replaceAll(' ', '_'),
						type,
					})),
				},
			},
		});

		const workGroup = new athena.CfnWorkGroup(this, 'AccessLogsWorkGroup', {
			name: 'phpstan-org-access-logs',
			description: 'Queries over the access logs of phpstan.org',
			recursiveDeleteOption: true,
			workGroupConfiguration: {
				enforceWorkGroupConfiguration: true,
				// Athena keeps the results for a day, so they need no bucket.
				managedQueryResultsConfiguration: { enabled: true },
				// A query that would read more is stopped. It costs at most 5 cents.
				bytesScannedCutoffPerQuery: 10 * 1000 ** 3,
			},
		});
		for (const { name, description, sql } of accessLogsQueries) {
			const query = new athena.CfnNamedQuery(this, `Query ${name}`, {
				name,
				description,
				database: database.ref,
				workGroup: workGroup.ref,
				queryString: sql,
			});
			query.addDependency(workGroup);
			query.addDependency(table);
		}

		return database;
	}

	// How many times each page was requested in each hour, by whom and from where. Unlike
	// the access logs it has no IP addresses, so it is kept after they are deleted. The
	// dashboard in bot-analytics/ reads it.
	private createPageRequestsTable(database: glue.CfnDatabase, accessLogs: s3.Bucket, alarmEmail: string): void {
		const bucket = new s3.Bucket(this, 'PageRequestsBucket', {
			bucketName: 'phpstan-org-page-requests',
			blockPublicAccess: s3.BlockPublicAccess.BLOCK_ALL,
			encryption: s3.BucketEncryption.S3_MANAGED,
			enforceSSL: true,
			removalPolicy: cdk.RemovalPolicy.RETAIN_ON_UPDATE_OR_DELETE,
		});
		const columns = {
			hour: 'timestamp', // its start, in UTC
			audience: 'string',
			bot: 'string', // empty for people
			page: 'string',
			not_found: 'boolean',
			referrer: 'string', // a host, or empty when unknown
			country: 'string',
			format: 'string', // html or markdown
			requests: 'long',
		};
		// Iceberg, because its rows can be updated. The columns must not be in tableInput:
		// the next change of the table by CloudFormation would break it for Athena.
		const table = new glue.CfnTable(this, 'PageRequestsTable', {
			catalogId: this.account,
			databaseName: database.ref,
			name: 'page_requests',
			openTableFormatInput: {
				icebergInput: {
					metadataOperation: 'CREATE',
					version: '2',
					icebergTableInput: {
						location: `s3://${bucket.bucketName}/page_requests`,
						schema: {
							type: 'struct',
							schemaId: 0,
							fields: Object.entries(columns).map(([name, type], i) => ({ id: i + 1, name, type, required: false })),
						},
						partitionSpec: { specId: 0, fields: [{ name: 'hour_month', sourceId: 1, transform: 'month' }] },
					},
				},
			},
		});
		table.applyRemovalPolicy(cdk.RemovalPolicy.RETAIN_ON_UPDATE_OR_DELETE);

		// Apart from the queries of people, whose mistakes are not worth an email.
		const workGroup = new athena.CfnWorkGroup(this, 'PageRequestsWorkGroup', {
			name: 'phpstan-org-page-requests',
			description: 'Scheduled updates of phpstan_org.page_requests',
			recursiveDeleteOption: true,
			workGroupConfiguration: {
				enforceWorkGroupConfiguration: true,
				managedQueryResultsConfiguration: { enabled: true },
				bytesScannedCutoffPerQuery: 10 * 1000 ** 3,
			},
		});

		const catalog = `arn:aws:glue:${this.region}:${this.account}`;
		const role = new iam.Role(this, 'PageRequestsRole', {
			description: 'Runs the scheduled Athena queries that update phpstan_org.page_requests.',
			assumedBy: new iam.ServicePrincipal('scheduler.amazonaws.com', {
				conditions: { StringEquals: { 'aws:SourceAccount': this.account } },
			}),
		});
		role.addToPolicy(new iam.PolicyStatement({
			actions: ['glue:GetDatabase', 'glue:GetTable', 'glue:GetPartitions'],
			resources: [`${catalog}:catalog`, `${catalog}:database/phpstan_org`, `${catalog}:table/phpstan_org/*`],
		}));
		role.addToPolicy(new iam.PolicyStatement({
			actions: ['glue:UpdateTable'],
			resources: [`${catalog}:catalog`, `${catalog}:database/phpstan_org`, `${catalog}:table/phpstan_org/page_requests`],
		}));
		accessLogs.grantRead(role);
		bucket.grantReadWrite(role);

		const schedules: [id: string, expression: scheduler.ScheduleExpression, sql: string][] = [
			['Update', scheduler.ScheduleExpression.cron({ minute: '20' }), updatePageRequests],
			// Each update adds small files. Merge them, and delete those that are not needed any more.
			['Optimize', scheduler.ScheduleExpression.cron({ hour: '3', minute: '45' }), 'OPTIMIZE phpstan_org.page_requests REWRITE DATA USING BIN_PACK'],
			['Vacuum', scheduler.ScheduleExpression.cron({ hour: '4', minute: '45' }), 'VACUUM phpstan_org.page_requests'],
		];
		for (const [id, schedule, sql] of schedules) {
			new scheduler.Schedule(this, `PageRequests${id}`, {
				scheduleName: `phpstan-org-page-requests-${id.toLowerCase()}`,
				schedule,
				target: new schedulerTargets.Universal({
					service: 'athena',
					action: 'startQueryExecution',
					input: scheduler.ScheduleTargetInput.fromObject({ QueryString: sql, WorkGroup: workGroup.name }),
					role,
					policyStatements: [new iam.PolicyStatement({
						actions: ['athena:StartQueryExecution'],
						resources: [`arn:aws:athena:${this.region}:${this.account}:workgroup/${workGroup.name}`],
					})],
				}),
			}).node.addDependency(table, workGroup, role);
		}

		const alarms = new sns.Topic(this, 'PageRequestsAlarms');
		alarms.addSubscription(new subscriptions.EmailSubscription(alarmEmail));
		new events.Rule(this, 'PageRequestsFailed', {
			description: 'An update of phpstan_org.page_requests failed',
			eventPattern: {
				source: ['aws.athena'],
				detailType: ['Athena Query State Change'],
				detail: { currentState: ['FAILED'], workgroupName: [workGroup.name] },
			},
			targets: [new eventsTargets.SnsTopic(alarms, {
				message: events.RuleTargetInput.fromText(
					`An update of phpstan_org.page_requests failed, so the traffic dashboard may miss data. The reason is in the Athena console, in the recent queries of the workgroup ${workGroup.name}: ${events.EventField.fromPath('$.detail.queryExecutionId')}`,
				),
			})],
		});
	}

	private createWebsiteDeployRole(props: WebsiteStackProps): iam.Role {
		const role = new iam.Role(this, 'WebsiteDeployRole', {
			roleName: 'phpstan-org-website-deploy',
			description: 'Assumed by the website GitHub Actions workflow to sync the bucket and invalidate CloudFront.',
			assumedBy: new iam.FederatedPrincipal(
				props.oidcProviderArn,
				{
					StringEquals: {
						'token.actions.githubusercontent.com:aud': 'sts.amazonaws.com',
					},
					StringLike: {
						'token.actions.githubusercontent.com:sub': `repo:${props.githubOrg}/${props.githubRepo}:ref:refs/heads/${props.deployBranch}`,
					},
				},
				'sts:AssumeRoleWithWebIdentity',
			),
			maxSessionDuration: cdk.Duration.hours(1),
		});

		this.bucket.grantReadWrite(role);
		this.bucket.grantDelete(role);

		role.addToPolicy(new iam.PolicyStatement({
			actions: [
				'cloudfront:CreateInvalidation',
				'cloudfront:GetInvalidation',
				'cloudfront:ListInvalidations',
			],
			resources: [
				`arn:aws:cloudfront::${this.account}:distribution/${this.distribution.distributionId}`,
			],
		}));

		return role;
	}
}
