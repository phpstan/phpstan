import ko from '@tko/build.reference';
import {sponsorPortalTemplate} from './SponsorPortal';
import {SponsorshipChange} from './SponsorshipChange';
import {BillingDetails, callSponsorApi, statusOf, tooManyEmails} from './sponsorApi';
import {Frequency} from './sponsorPrices';

export interface Sponsorship {
	tier: string | null;
	frequency: Exclude<Frequency, 'once'> | null;
	/** In cents. */
	netPrice: number;
	/** Null for a one-time sponsorship. */
	collection: 'stripe' | 'bank-transfer' | null;
	status: 'started' | 'active' | 'overdue' | 'cancelled' | 'ended' | 'abandoned';
	paidUntil: string | null;
	/** Starts at the renewal. */
	scheduledPlan: {tier: string; frequency: Exclude<Frequency, 'once'>} | null;
}

interface Account {
	billing: BillingDetails;
	sponsorships: Sponsorship[];
}

const genericError = 'Something went wrong. Please try again, or write to sponsor@phpstan.org.';

// The page /sponsor/manage.
export class SponsorPortalViewModel extends ko.Component {
	static override readonly customElementName = 'sponsor-portal';

	readonly state = ko.observable<'loading' | 'signed-out' | 'link-sent' | 'signed-in'>('loading');
	readonly email = ko.observable('');
	readonly account = ko.observable<Account | null>(null);
	readonly isBusy = ko.observable(false);
	readonly error = ko.observable<string | null>(null);
	readonly message = ko.observable<string | null>(null);
	readonly change = ko.observable<SponsorshipChange | null>(null);

	/** The monthly or annual sponsorship. There is one at most. */
	readonly sponsorship: ko.PureComputed<Sponsorship | null>;

	constructor() {
		super();

		this.sponsorship = ko.pureComputed(() => this.account()?.sponsorships
			.find((sponsorship) => sponsorship.tier !== null && ['active', 'overdue', 'cancelled'].includes(sponsorship.status)) ?? null);

		const token = window.location.hash.substring(1);
		if (token !== '') {
			// the link works once, so it should not stay in the history
			window.history.replaceState(null, '', window.location.pathname);
		}
		void this.open(token);
	}

	get template(): JSX.Element {
		return sponsorPortalTemplate(this);
	}

	private async open(token: string): Promise<void> {
		try {
			if (token !== '') {
				await callSponsorApi('POST', '/session', {token});
			}
		} catch (e) {
			// somebody who is already signed in does not need the link
			this.error(statusOf(e) === 403 ? 'This link is no longer valid. Enter your email to get a new one.' : genericError);
		}

		await this.load();
	}

	private async load(): Promise<Sponsorship | null> {
		try {
			this.account(await callSponsorApi<Account>('GET', '/account'));
			this.error(null);
			this.state('signed-in');
		} catch (e) {
			if (statusOf(e) !== 401) {
				this.error(genericError);
			}
			this.change(null);
			this.state('signed-out');
		}

		return this.sponsorship();
	}

	startChange(sponsorship: Sponsorship): void {
		this.message(null);
		this.change(new SponsorshipChange(sponsorship, this.account()!.billing, () => this.load(), (message) => {
			this.change(null);
			this.message(message);
		}));
	}

	async dropScheduledChange(): Promise<void> {
		await this.run(async () => {
			await callSponsorApi('DELETE', '/sponsorship/change');
			await this.load();
			this.message('Change undone.');
		});
	}

	async sendLink(): Promise<void> {
		await this.run(async () => {
			await callSponsorApi('POST', '/sign-in-links', {email: this.email()});
			this.state('link-sent');
		});
	}

	async signOut(): Promise<void> {
		await this.run(async () => {
			await callSponsorApi('DELETE', '/session');
			this.account(null);
			this.change(null);
			this.message(null);
			this.state('signed-out');
		});
	}

	private async run(action: () => Promise<void>): Promise<void> {
		if (this.isBusy()) {
			return;
		}

		this.isBusy(true);
		this.error(null);
		this.message(null);
		try {
			await action();
		} catch (e) {
			this.error({422: 'Please check your email address.', 429: tooManyEmails}[statusOf(e) ?? 0] ?? genericError);
		} finally {
			this.isBusy(false);
		}
	}
}
