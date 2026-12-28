import * as cdk from 'aws-cdk-lib';
import * as dsql from 'aws-cdk-lib/aws-dsql';
import * as iam from 'aws-cdk-lib/aws-iam';
import * as s3 from 'aws-cdk-lib/aws-s3';
import { Construct } from 'constructs';

export interface TestStackProps extends cdk.StackProps {
	readonly githubOrg: string;
	readonly githubRepo: string;
	readonly deployBranch: string;
}

// The database and invoice bucket of the integration and end-to-end tests,
// because Aurora DSQL does not run locally. GitHub Actions can use these two and
// nothing else. Pull requests from forks get no OIDC token, so they cannot.
export class TestStack extends cdk.Stack {
	constructor(scope: Construct, id: string, props: TestStackProps) {
		super(scope, id, props);

		const cluster = new dsql.CfnCluster(this, 'Cluster', {
			deletionProtectionEnabled: false,
			tags: [{ key: 'Name', value: 'phpstan-org-sponsors-test' }],
		});

		const invoices = new s3.Bucket(this, 'Invoices', {
			bucketName: 'phpstan-org-sponsors-test-invoices',
			blockPublicAccess: s3.BlockPublicAccess.BLOCK_ALL,
			encryption: s3.BucketEncryption.S3_MANAGED,
			enforceSSL: true,
			lifecycleRules: [{ expiration: cdk.Duration.days(7) }],
		});

		const repository = `repo:${props.githubOrg}/${props.githubRepo}`;
		const role = new iam.Role(this, 'TestRole', {
			roleName: 'phpstan-org-sponsors-test',
			description: 'Assumed by the sponsor-api GitHub Actions workflow to use the test database and invoice bucket.',
			assumedBy: new iam.FederatedPrincipal(
				// created by website/infra
				`arn:aws:iam::${this.account}:oidc-provider/token.actions.githubusercontent.com`,
				{
					StringEquals: {
						'token.actions.githubusercontent.com:aud': 'sts.amazonaws.com',
						'token.actions.githubusercontent.com:sub': [
							`${repository}:pull_request`,
							`${repository}:ref:refs/heads/${props.deployBranch}`,
						],
					},
				},
				'sts:AssumeRoleWithWebIdentity',
			),
			maxSessionDuration: cdk.Duration.hours(1),
		});
		role.addToPolicy(new iam.PolicyStatement({
			actions: ['dsql:DbConnectAdmin'],
			resources: [cluster.attrResourceArn],
		}));
		role.addToPolicy(new iam.PolicyStatement({
			actions: ['s3:GetObject', 's3:PutObject'],
			resources: [invoices.arnForObjects('*')],
		}));

		new cdk.CfnOutput(this, 'Endpoint', { value: cluster.attrEndpoint });
		new cdk.CfnOutput(this, 'TestRoleArn', { value: role.roleArn });
	}
}
