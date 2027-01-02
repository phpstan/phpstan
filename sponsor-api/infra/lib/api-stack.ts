import { ConsoleFunction, PhpFpmFunction, PhpFunction } from '@bref.sh/constructs';
import * as cdk from 'aws-cdk-lib';
import * as apigateway from 'aws-cdk-lib/aws-apigatewayv2';
import * as integrations from 'aws-cdk-lib/aws-apigatewayv2-integrations';
import * as acm from 'aws-cdk-lib/aws-certificatemanager';
import * as cloudwatch from 'aws-cdk-lib/aws-cloudwatch';
import * as cloudwatchActions from 'aws-cdk-lib/aws-cloudwatch-actions';
import * as events from 'aws-cdk-lib/aws-events';
import * as targets from 'aws-cdk-lib/aws-events-targets';
import * as iam from 'aws-cdk-lib/aws-iam';
import * as lambda from 'aws-cdk-lib/aws-lambda';
import * as lambdaEvents from 'aws-cdk-lib/aws-lambda-event-sources';
import * as logs from 'aws-cdk-lib/aws-logs';
import * as route53 from 'aws-cdk-lib/aws-route53';
import * as route53Targets from 'aws-cdk-lib/aws-route53-targets';
import * as sns from 'aws-cdk-lib/aws-sns';
import * as subscriptions from 'aws-cdk-lib/aws-sns-subscriptions';
import * as sqs from 'aws-cdk-lib/aws-sqs';
import * as triggers from 'aws-cdk-lib/triggers';
import { Construct } from 'constructs';
import type { DataStack } from './data-stack';

export interface ApiStackProps extends cdk.StackProps {
	readonly data: DataStack;
	/** The app with its production dependencies, the built emails and a warm cache. */
	readonly code: lambda.Code;
	readonly hostedZoneId: string;
	readonly hostedZoneName: string;
	readonly domainName: string;
	/** Only its pages may call the API from a browser. */
	readonly websiteOrigin: string;
	readonly alarmEmail: string;
}

/** SecureStrings in Parameter Store, which CloudFormation cannot create. Create all of them before the first deploy. */
export const secretsPath = '/phpstan-org/sponsors';
export const secrets = [
	'APP_SECRET',
	'FAKTUROID_ACCOUNT',
	'FAKTUROID_BANK_ACCOUNT_ID',
	'FAKTUROID_CLIENT_ID',
	'FAKTUROID_CLIENT_SECRET',
	'MAILER_DSN',
	'STRIPE_PUBLISHABLE_KEY',
	'STRIPE_SECRET_KEY',
	'STRIPE_WEBHOOK_SECRET',
];

/** In UTC. Apart from each other, because Fakturoid limits how often we may call it. */
const dailyCommands: Record<string, events.CronOptions> = {
	'app:transfers:sync': { hour: '5', minute: '0' },
	'app:renewals:check': { hour: '5', minute: '20' },
	'app:renewals:end-unpaid': { hour: '5', minute: '40' },
	'app:one-time-payments:abandon': { hour: '5', minute: '50' },
};

// The sponsor API on Lambda. The web function answers phpstan.org and Stripe and
// leaves longer work to the queue, which the worker function handles. The console
// function runs the daily commands, and any other by hand.
export class ApiStack extends cdk.Stack {
	private readonly alarms: sns.Topic;

	constructor(scope: Construct, id: string, props: ApiStackProps) {
		super(scope, id, props);

		// enforceSSL would replace the default policy, which lets CloudWatch publish
		this.alarms = new sns.Topic(this, 'Alarms');
		this.alarms.addSubscription(new subscriptions.EmailSubscription(props.alarmEmail));

		const workerTimeout = cdk.Duration.minutes(2);
		const failed = new sqs.Queue(this, 'FailedMessages', {
			fifo: true,
			enforceSSL: true,
			retentionPeriod: cdk.Duration.days(14),
		});
		// FIFO because of the groups of App\Queue\MessageGroup. A failed message is
		// tried again every 3 minutes for half an hour. The invoice of a renewal waits
		// an hour for its VAT, so one broken message must not hold up the others longer.
		const queue = new sqs.Queue(this, 'Messages', {
			fifo: true,
			enforceSSL: true,
			retentionPeriod: cdk.Duration.days(14),
			visibilityTimeout: workerTimeout.plus(cdk.Duration.minutes(1)),
			deadLetterQueue: { queue: failed, maxReceiveCount: 10 },
		});

		const databaseEnvironment = {
			APP_ENV: 'prod',
			APP_DEBUG: '0',
			DATABASE_HOST: props.data.cluster.attrEndpoint,
			DATABASE_NAME: 'postgres',
			DATABASE_USER: 'admin',
			RDS_IAM_USERNAME: 'admin',
		};
		const common = {
			code: props.code,
			phpVersion: '8.5',
			architecture: lambda.Architecture.ARM_64,
		} as const;
		const app = {
			...common,
			environment: {
				...databaseEnvironment,
				INVOICES_BUCKET: props.data.invoices.bucketName,
				LOGOS_BUCKET: props.data.logos.bucketName,
				MESSENGER_TRANSPORT_DSN: `${queue.queueUrl}?auto_setup=false`,
				...Object.fromEntries(secrets.map((name) => [name, `bref-ssm:${secretsPath}/${name}`])),
			},
		};

		const web = new PhpFpmFunction(this, 'Web', {
			...app,
			functionName: 'phpstan-org-sponsors-web',
			handler: 'public/index.php',
			// API Gateway gives up after 30 seconds
			timeout: cdk.Duration.seconds(28),
			logGroup: this.logGroup('Web'),
		});
		// PDFs and logos
		web.addEnvironment('BREF_BINARY_RESPONSES', '1');

		const worker = new PhpFunction(this, 'Worker', {
			...app,
			functionName: 'phpstan-org-sponsors-worker',
			handler: 'Bref\\Symfony\\Messenger\\Service\\Sqs\\SqsConsumer',
			timeout: workerTimeout,
			logGroup: this.logGroup('Worker'),
		});
		worker.addEventSource(new lambdaEvents.SqsEventSource(queue, {
			// so that a message fails alone
			batchSize: 1,
			// Fakturoid limits how often we may call it
			maxConcurrency: 5,
		}));

		const cli = new ConsoleFunction(this, 'Console', {
			...app,
			functionName: 'phpstan-org-sponsors-console',
			handler: 'bin/console',
			timeout: cdk.Duration.minutes(5),
			logGroup: this.logGroup('Console'),
		});

		const migrate = new PhpFunction(this, 'Migrate', {
			...common,
			environment: databaseEnvironment,
			handler: 'bin/migrate.php',
			timeout: cdk.Duration.minutes(10),
			logGroup: this.logGroup('Migrate'),
		});

		for (const fn of [web, worker, cli, migrate]) {
			fn.addToRolePolicy(new iam.PolicyStatement({
				actions: ['dsql:DbConnectAdmin'],
				resources: [props.data.cluster.attrResourceArn],
			}));
		}
		for (const fn of [web, worker, cli]) {
			fn.addToRolePolicy(new iam.PolicyStatement({
				actions: ['ssm:GetParameters'],
				resources: [`arn:aws:ssm:${this.region}:${this.account}:parameter${secretsPath}/*`],
			}));
			queue.grantSendMessages(fn);
			for (const bucket of [props.data.invoices, props.data.logos]) {
				fn.addToRolePolicy(new iam.PolicyStatement({
					// Flysystem names an ACL, "private", with every file it writes
					actions: ['s3:GetObject', 's3:PutObject', 's3:PutObjectAcl'],
					resources: [bucket.arnForObjects('*')],
				}));
				// without this a missing file is a 403 instead of a 404
				fn.addToRolePolicy(new iam.PolicyStatement({ actions: ['s3:ListBucket'], resources: [bucket.bucketArn] }));
			}
		}

		// New code starts only after the database is ready for it. The old code still
		// runs then, so a migration must not break it.
		new triggers.Trigger(this, 'RunMigrations', {
			handler: migrate,
			timeout: cdk.Duration.minutes(10),
			executeBefore: [web, worker, cli],
		});

		for (const [command, schedule] of Object.entries(dailyCommands)) {
			new events.Rule(this, `Daily ${command.replaceAll(':', '-')}`, {
				description: command,
				schedule: events.Schedule.cron(schedule),
				targets: [new targets.LambdaFunction(cli, { event: events.RuleTargetInput.fromObject(command) })],
			});
		}

		const api = this.createApi(web, props);

		this.alarm('FailedMessages', failed.metricApproximateNumberOfMessagesVisible({
			period: cdk.Duration.minutes(1),
			statistic: 'max',
		}), 'A message failed for half an hour. Fix the cause, then start a redrive of the dead-letter queue.');
		this.alarm('FailedCommands', cli.metricErrors({ period: cdk.Duration.minutes(5) }), 'A daily command failed.');
		this.alarm('ServerErrors', api.metricServerError({ period: cdk.Duration.minutes(5) }), 'The API answered with an error.');
		for (const fn of [web, worker]) {
			new logs.MetricFilter(fn, 'LoggedErrors', {
				logGroup: fn.logGroup,
				// how Symfony's logger starts a line
				filterPattern: logs.FilterPattern.anyTerm('[error]', '[critical]', '[alert]', '[emergency]'),
				metricNamespace: 'PhpstanOrgSponsors',
				metricName: 'LoggedErrors',
			});
		}
		this.alarm('LoggedErrors', new cloudwatch.Metric({
			namespace: 'PhpstanOrgSponsors',
			metricName: 'LoggedErrors',
			statistic: 'sum',
			period: cdk.Duration.minutes(5),
		}), 'The app logged an error. Some of them need a person, such as a refund that did not reach the sponsor.');
	}

	private createApi(web: lambda.IFunction, props: ApiStackProps): apigateway.HttpApi {
		const zone = route53.HostedZone.fromHostedZoneAttributes(this, 'HostedZone', {
			hostedZoneId: props.hostedZoneId,
			zoneName: props.hostedZoneName,
		});
		const domainName = new apigateway.DomainName(this, 'DomainName', {
			domainName: props.domainName,
			certificate: new acm.Certificate(this, 'Certificate', {
				domainName: props.domainName,
				validation: acm.CertificateValidation.fromDns(zone),
			}),
		});
		const api = new apigateway.HttpApi(this, 'HttpApi', {
			apiName: 'phpstan-org-sponsors',
			defaultIntegration: new integrations.HttpLambdaIntegration('WebIntegration', web),
			corsPreflight: {
				allowOrigins: [props.websiteOrigin],
				// the session cookie
				allowCredentials: true,
				allowHeaders: ['content-type'],
				allowMethods: [
					apigateway.CorsHttpMethod.GET,
					apigateway.CorsHttpMethod.POST,
					apigateway.CorsHttpMethod.PUT,
					apigateway.CorsHttpMethod.DELETE,
				],
				maxAge: cdk.Duration.hours(1),
			},
			createDefaultStage: false,
			disableExecuteApiEndpoint: true,
		});
		api.addStage('DefaultStage', {
			autoDeploy: true,
			domainMapping: { domainName },
			throttle: { rateLimit: 50, burstLimit: 100 },
		});
		new route53.ARecord(this, 'ARecord', {
			zone,
			recordName: props.domainName,
			target: route53.RecordTarget.fromAlias(new route53Targets.ApiGatewayv2DomainProperties(
				domainName.regionalDomainName,
				domainName.regionalHostedZoneId,
			)),
		});

		return api;
	}

	private logGroup(name: string): logs.LogGroup {
		return new logs.LogGroup(this, `${name}Logs`, {
			retention: logs.RetentionDays.THREE_MONTHS,
			removalPolicy: cdk.RemovalPolicy.DESTROY,
		});
	}

	private alarm(id: string, metric: cloudwatch.IMetric, description: string): void {
		const alarm = new cloudwatch.Alarm(this, `${id}Alarm`, {
			alarmName: `phpstan-org-sponsors-${id}`,
			alarmDescription: description,
			metric,
			threshold: 1,
			evaluationPeriods: 1,
			comparisonOperator: cloudwatch.ComparisonOperator.GREATER_THAN_OR_EQUAL_TO_THRESHOLD,
			treatMissingData: cloudwatch.TreatMissingData.NOT_BREACHING,
		});
		alarm.addAlarmAction(new cloudwatchActions.SnsAction(this.alarms));
	}
}
