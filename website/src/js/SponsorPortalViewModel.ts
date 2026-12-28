import ko from '@tko/build.reference';
import {sponsorPortalTemplate} from './SponsorPortal';
import {SponsorshipChange} from './SponsorshipChange';
import {callSponsorApi, statusOf, tooManyEmails} from './sponsorApi';
import type {AccountResponse, SponsorshipResponse} from './sponsorApiTypes';

const genericError = 'Something went wrong. Please try again, or write to sponsor@phpstan.org.';
const notNow = 'This isn’t possible right now. Please try again tomorrow.';

// The page /sponsor/manage.
export class SponsorPortalViewModel extends ko.Component {
	static override readonly customElementName = 'sponsor-portal';

	readonly state = ko.observable<'loading' | 'signed-out' | 'link-sent' | 'signed-in'>('loading');
	readonly email = ko.observable('');
	readonly account = ko.observable<AccountResponse | null>(null);
	readonly isBusy = ko.observable(false);
	readonly error = ko.observable<string | null>(null);
	readonly message = ko.observable<string | null>(null);
	readonly change = ko.observable<SponsorshipChange | null>(null);
	readonly isCancelling = ko.observable(false);

	/** The monthly or annual sponsorship. There is one at most. */
	readonly sponsorship: ko.PureComputed<SponsorshipResponse | null>;

	constructor() {
		super();

		this.sponsorship = ko.pureComputed(() => this.account()?.sponsorships
			.find((sponsorship) => sponsorship.plan !== null && ['active', 'overdue', 'cancelled'].includes(sponsorship.status)) ?? null);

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
				await callSponsorApi('POST /session', {token});
			}
		} catch (e) {
			// somebody who is already signed in does not need the link
			this.error(statusOf(e) === 403 ? 'This link is no longer valid. Enter your email to get a new one.' : genericError);
		}

		await this.load();
	}

	private async load(): Promise<SponsorshipResponse | null> {
		try {
			this.account(await callSponsorApi('GET /account'));
			this.error(null);
			this.state('signed-in');
		} catch (e) {
			if (statusOf(e) !== 401) {
				this.error(genericError);
			}
			this.account(null);
			this.change(null);
			this.isCancelling(false);
			this.state('signed-out');
		}

		return this.sponsorship();
	}

	startChange(sponsorship: SponsorshipResponse): void {
		this.message(null);
		this.change(new SponsorshipChange(sponsorship, this.account()!.billing, () => this.load(), (message) => {
			this.change(null);
			this.message(message);
		}));
	}

	async dropScheduledChange(): Promise<void> {
		await this.run(async () => {
			await callSponsorApi('DELETE /sponsorship/change');
			await this.load();
			this.message('Change undone.');
		}, {422: notNow});
	}

	startCancelling(): void {
		this.message(null);
		this.error(null);
		this.isCancelling(true);
	}

	async cancel(): Promise<void> {
		await this.run(async () => {
			await callSponsorApi('POST /sponsorship/cancellation');
			await this.load();
			this.isCancelling(false);
			this.message('Sponsorship cancelled.');
		}, {422: notNow, 429: 'Too many attempts. Please try again in an hour.'});
	}

	async resume(): Promise<void> {
		await this.run(async () => {
			await callSponsorApi('DELETE /sponsorship/cancellation');
			await this.load();
			this.message('Sponsorship resumed.');
		}, {422: notNow});
	}

	async sendLink(): Promise<void> {
		await this.run(async () => {
			await callSponsorApi('POST /sign-in-links', {email: this.email()});
			this.state('link-sent');
		}, {422: 'Please check your email address.', 429: tooManyEmails});
	}

	async signOut(): Promise<void> {
		await this.run(async () => {
			await callSponsorApi('DELETE /session');
			this.account(null);
			this.change(null);
			this.message(null);
			this.state('signed-out');
		}, {});
	}

	private async run(action: () => Promise<void>, errors: Record<number, string>): Promise<void> {
		if (this.isBusy()) {
			return;
		}

		this.isBusy(true);
		this.error(null);
		this.message(null);
		try {
			await action();
		} catch (e) {
			const status = statusOf(e) ?? 0;
			if (this.state() === 'signed-in' && [401, 422].includes(status)) {
				this.isCancelling(false);
				await this.load();
				if (this.sponsorship() === null) {
					// the session expired or the sponsorship ended in the meantime, which the page shows now
					return;
				}
			}

			this.error(errors[status] ?? genericError);
		} finally {
			this.isBusy(false);
		}
	}
}
