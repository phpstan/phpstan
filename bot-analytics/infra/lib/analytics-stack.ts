import { PhpFpmFunction } from '@bref.sh/constructs';
import * as cdk from 'aws-cdk-lib';
import * as apigateway from 'aws-cdk-lib/aws-apigatewayv2';
import * as integrations from 'aws-cdk-lib/aws-apigatewayv2-integrations';
import * as acm from 'aws-cdk-lib/aws-certificatemanager';
import * as cloudfront from 'aws-cdk-lib/aws-cloudfront';
import * as origins from 'aws-cdk-lib/aws-cloudfront-origins';
import * as dynamodb from 'aws-cdk-lib/aws-dynamodb';
import * as iam from 'aws-cdk-lib/aws-iam';
import * as lambda from 'aws-cdk-lib/aws-lambda';
import * as logs from 'aws-cdk-lib/aws-logs';
import * as route53 from 'aws-cdk-lib/aws-route53';
import * as route53Targets from 'aws-cdk-lib/aws-route53-targets';
import * as s3 from 'aws-cdk-lib/aws-s3';
import * as s3deploy from 'aws-cdk-lib/aws-s3-deployment';
import * as secretsmanager from 'aws-cdk-lib/aws-secretsmanager';
import { Construct } from 'constructs';

export interface AnalyticsStackProps extends cdk.StackProps {
	/** The API with its production dependencies and a warm cache. */
	readonly apiCode: lambda.Code;
	/** The built app. */
	readonly app: s3deploy.ISource;
	readonly hostedZoneId: string;
	readonly hostedZoneName: string;
	readonly domainName: string;
	/** Whose threads in Amp may use the MCP server, and in which project. */
	readonly mcpProjectId: string;
	readonly mcpUserId: string;
}

// The app and its API share one domain, because the session cookie is only for that
// domain. The passkey belongs to it as well: after a change of the domain, it has to
// be created again.
export class AnalyticsStack extends cdk.Stack {
	constructor(scope: Construct, id: string, props: AnalyticsStackProps) {
		super(scope, id, props);

		const api = new apigateway.HttpApi(this, 'HttpApi', {
			apiName: 'phpstan-org-bot-analytics',
			defaultIntegration: new integrations.HttpLambdaIntegration('ApiIntegration', this.createApi(props)),
			createDefaultStage: false,
		});
		api.addStage('DefaultStage', {
			autoDeploy: true,
			throttle: { rateLimit: 20, burstLimit: 40 },
		});

		const bucket = new s3.Bucket(this, 'AppBucket', {
			blockPublicAccess: s3.BlockPublicAccess.BLOCK_ALL,
			encryption: s3.BucketEncryption.S3_MANAGED,
			enforceSSL: true,
			removalPolicy: cdk.RemovalPolicy.DESTROY,
			autoDeleteObjects: true,
		});
		const distribution = this.createDistribution(api, bucket, props);

		// Files in assets/ have a hash in their name. They stay for browsers that still have the previous version open.
		const assets = new s3deploy.BucketDeployment(this, 'DeployAssets', {
			destinationBucket: bucket,
			sources: [props.app],
			exclude: ['index.html'],
			prune: false,
			cacheControl: [s3deploy.CacheControl.fromString('public, max-age=31536000, immutable')],
		});
		const page = new s3deploy.BucketDeployment(this, 'DeployPage', {
			destinationBucket: bucket,
			sources: [props.app],
			exclude: ['*'],
			include: ['index.html'],
			prune: false,
			cacheControl: [s3deploy.CacheControl.noCache()],
			distribution,
			distributionPaths: ['/index.html'],
		});
		page.node.addDependency(assets);
	}

	private createApi(props: AnalyticsStackProps): lambda.IFunction {
		const table = new dynamodb.TableV2(this, 'AccessTable', {
			tableName: 'phpstan-org-bot-analytics',
			partitionKey: { name: 'id', type: dynamodb.AttributeType.STRING },
			timeToLiveAttribute: 'expiresAt',
			// Losing it means creating the passkey again.
			removalPolicy: cdk.RemovalPolicy.DESTROY,
		});
		const setupCode = new secretsmanager.Secret(this, 'SetupCode', {
			secretName: 'phpstan-org-bot-analytics-setup-code',
			description: 'Type it on the first visit of the traffic dashboard to create the passkey.',
			generateSecretString: { passwordLength: 32, excludePunctuation: true },
		});

		const fn = new PhpFpmFunction(this, 'Api', {
			functionName: 'phpstan-org-bot-analytics-api',
			code: props.apiCode,
			handler: 'public/index.php',
			phpVersion: '8.5',
			architecture: lambda.Architecture.ARM_64,
			// API Gateway gives up after 30 seconds
			timeout: cdk.Duration.seconds(28),
			logGroup: new logs.LogGroup(this, 'ApiLogs', {
				retention: logs.RetentionDays.THREE_MONTHS,
				removalPolicy: cdk.RemovalPolicy.DESTROY,
			}),
			environment: {
				APP_ENV: 'prod',
				APP_DEBUG: '0',
				ACCESS_TABLE: table.tableName,
				ATHENA_WORKGROUP: 'phpstan-org-access-logs',
				ORIGIN: `https://${props.domainName}`,
				MCP_PROJECT_ID: props.mcpProjectId,
				MCP_USER_ID: props.mcpUserId,
				// Whoever can read the variables of the function can read the secret too, and it works only once.
				SETUP_CODE: setupCode.secretValue.unsafeUnwrap(),
			},
		});

		table.grant(fn, 'dynamodb:GetItem', 'dynamodb:PutItem', 'dynamodb:DeleteItem');
		// website/infra creates the workgroup, the tables and their buckets. Agents run any SQL
		// through the MCP server, so these permissions are what keeps it from changing anything.
		fn.addToRolePolicy(new iam.PolicyStatement({
			actions: ['athena:StartQueryExecution', 'athena:GetQueryExecution', 'athena:GetQueryResults', 'athena:ListNamedQueries', 'athena:GetNamedQuery'],
			resources: [`arn:aws:athena:${this.region}:${this.account}:workgroup/phpstan-org-access-logs`],
		}));
		fn.addToRolePolicy(new iam.PolicyStatement({
			actions: ['glue:GetDatabase', 'glue:GetTable', 'glue:GetTables', 'glue:GetPartitions'],
			resources: ['catalog', 'database/phpstan_org', 'table/phpstan_org/*'].map((resource) => `arn:aws:glue:${this.region}:${this.account}:${resource}`),
		}));
		fn.addToRolePolicy(new iam.PolicyStatement({
			actions: ['s3:GetObject', 's3:ListBucket', 's3:GetBucketLocation'],
			resources: ['phpstan-org-page-requests', 'phpstan-org-access-logs'].flatMap((name) => [`arn:aws:s3:::${name}`, `arn:aws:s3:::${name}/*`]),
		}));

		return fn;
	}

	private createDistribution(api: apigateway.HttpApi, bucket: s3.Bucket, props: AnalyticsStackProps): cloudfront.Distribution {
		const zone = route53.HostedZone.fromHostedZoneAttributes(this, 'HostedZone', {
			hostedZoneId: props.hostedZoneId,
			zoneName: props.hostedZoneName,
		});
		const responseHeadersPolicy = new cloudfront.ResponseHeadersPolicy(this, 'SecurityHeaders', {
			responseHeadersPolicyName: 'phpstan-org-bot-analytics',
			securityHeadersBehavior: {
				strictTransportSecurity: { accessControlMaxAge: cdk.Duration.days(365), override: true },
				contentTypeOptions: { override: true },
				frameOptions: { frameOption: cloudfront.HeadersFrameOption.DENY, override: true },
				referrerPolicy: { referrerPolicy: cloudfront.HeadersReferrerPolicy.SAME_ORIGIN, override: true },
			},
		});
		const distribution = new cloudfront.Distribution(this, 'Distribution', {
			comment: 'Traffic dashboard of phpstan.org',
			domainNames: [props.domainName],
			certificate: new acm.Certificate(this, 'Certificate', {
				domainName: props.domainName,
				validation: acm.CertificateValidation.fromDns(zone),
			}),
			defaultRootObject: 'index.html',
			minimumProtocolVersion: cloudfront.SecurityPolicyProtocol.TLS_V1_2_2021,
			priceClass: cloudfront.PriceClass.PRICE_CLASS_100,
			httpVersion: cloudfront.HttpVersion.HTTP2_AND_3,
			defaultBehavior: {
				origin: origins.S3BucketOrigin.withOriginAccessControl(bucket),
				viewerProtocolPolicy: cloudfront.ViewerProtocolPolicy.REDIRECT_TO_HTTPS,
				responseHeadersPolicy,
				functionAssociations: [{
					// Not an error page of the distribution, which would replace the errors of the API too.
					function: new cloudfront.Function(this, 'AppRoutes', {
						functionName: 'phpstan-org-bot-analytics-routes',
						comment: 'Every address that is not a file is a page of the app.',
						runtime: cloudfront.FunctionRuntime.JS_2_0,
						code: cloudfront.FunctionCode.fromInline(
							'function handler(event) { const request = event.request; if (!request.uri.startsWith("/assets/")) { request.uri = "/index.html"; } return request; }',
						),
					}),
					eventType: cloudfront.FunctionEventType.VIEWER_REQUEST,
				}],
			},
			additionalBehaviors: {
				'/api/*': {
					origin: new origins.HttpOrigin(`${api.apiId}.execute-api.${this.region}.amazonaws.com`),
					viewerProtocolPolicy: cloudfront.ViewerProtocolPolicy.HTTPS_ONLY,
					allowedMethods: cloudfront.AllowedMethods.ALLOW_ALL,
					cachePolicy: cloudfront.CachePolicy.CACHING_DISABLED,
					originRequestPolicy: cloudfront.OriginRequestPolicy.ALL_VIEWER_EXCEPT_HOST_HEADER,
					responseHeadersPolicy,
				},
			},
		});

		const target = route53.RecordTarget.fromAlias(new route53Targets.CloudFrontTarget(distribution));
		new route53.ARecord(this, 'ARecord', { zone, recordName: props.domainName, target });
		new route53.AaaaRecord(this, 'AaaaRecord', { zone, recordName: props.domainName, target });

		return distribution;
	}
}
