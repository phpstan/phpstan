import * as cdk from 'aws-cdk-lib';
import * as backup from 'aws-cdk-lib/aws-backup';
import * as dsql from 'aws-cdk-lib/aws-dsql';
import * as events from 'aws-cdk-lib/aws-events';
import * as s3 from 'aws-cdk-lib/aws-s3';
import { Construct } from 'constructs';

// The production database, the invoice PDFs and the logos of sponsors. The
// recorded events cannot be recreated from anywhere else, so nothing here can be
// deleted by a deploy, and Aurora DSQL, which has no automatic backups, is backed
// up daily.
export class DataStack extends cdk.Stack {
	readonly cluster: dsql.CfnCluster;
	readonly invoices: s3.Bucket;
	readonly logos: s3.Bucket;

	constructor(scope: Construct, id: string, props: cdk.StackProps) {
		super(scope, id, { ...props, terminationProtection: true });

		this.cluster = new dsql.CfnCluster(this, 'Cluster', {
			deletionProtectionEnabled: true,
			tags: [{ key: 'Name', value: 'phpstan-org-sponsors' }],
		});
		this.cluster.applyRemovalPolicy(cdk.RemovalPolicy.RETAIN);

		const plan = new backup.BackupPlan(this, 'BackupPlan', {
			backupPlanName: 'phpstan-org-sponsors',
			backupVault: new backup.BackupVault(this, 'BackupVault', {
				backupVaultName: 'phpstan-org-sponsors',
				removalPolicy: cdk.RemovalPolicy.RETAIN,
			}),
		});
		plan.addRule(new backup.BackupPlanRule({
			ruleName: 'daily',
			scheduleExpression: events.Schedule.cron({ hour: '2', minute: '0' }),
			deleteAfter: cdk.Duration.days(35),
		}));
		plan.addSelection('Cluster', {
			resources: [backup.BackupResource.fromArn(this.cluster.attrResourceArn)],
		});

		// Invoices and credit notes as Fakturoid rendered them. They hold names
		// and addresses, so sponsors only get short-lived signed URLs.
		this.invoices = new s3.Bucket(this, 'Invoices', {
			bucketName: 'phpstan-org-sponsors-invoices',
			blockPublicAccess: s3.BlockPublicAccess.BLOCK_ALL,
			encryption: s3.BucketEncryption.S3_MANAGED,
			versioned: true,
			removalPolicy: cdk.RemovalPolicy.RETAIN,
			enforceSSL: true,
		});

		// As the sponsors sent them. Not in the bucket above, because invoices
		// have to be kept, while a logo may be deleted.
		this.logos = new s3.Bucket(this, 'Logos', {
			bucketName: 'phpstan-org-sponsors-logos',
			blockPublicAccess: s3.BlockPublicAccess.BLOCK_ALL,
			encryption: s3.BucketEncryption.S3_MANAGED,
			removalPolicy: cdk.RemovalPolicy.RETAIN,
			enforceSSL: true,
		});
	}
}
