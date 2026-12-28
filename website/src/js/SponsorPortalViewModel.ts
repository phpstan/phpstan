import ko from '@tko/build.reference';
import {BillingFields} from './BillingFields';
import {formatDay, formatRenewal, sponsorPortalTemplate} from './SponsorPortal';
import {SponsorshipChange} from './SponsorshipChange';
import {callSponsorApi, statusOf, tooManyEmails} from './sponsorApi';
import type {AccountResponse, BillingDetails, SponsorshipResponse} from './sponsorApiTypes';

const genericError = 'Something went wrong. Please try again, or write to sponsor@phpstan.org.';
export type Tab = 'sponsorship' | 'billing' | 'invoices';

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
	readonly tab = ko.observable<Tab>('sponsorship');
	/** Null while the billing details are not being edited. */
	readonly billing = ko.observable<BillingFields | null>(null);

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
			this.leave();
		}

		return this.sponsorship();
	}

	private leave(): void {
		this.message(null);
		this.stopEditing();
		this.tab('sponsorship');
		this.account(null);
		this.state('signed-out');
	}

	show(tab: Tab): void {
		this.message(null);
		this.error(null);
		this.stopEditing();
		this.tab(tab);
	}

	private stopEditing(): void {
		this.change(null);
		this.isCancelling(false);
		this.billing(null);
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

	editBilling(): void {
		this.message(null);
		this.error(null);
		const fields = new BillingFields();
		fields.fillIn(this.account()!.billing);
		this.billing(fields);
	}

	saveBilling(fields: BillingFields): void {
		fields.submit(() => void this.sendBilling(fields.value()));
	}

	private async sendBilling(billing: BillingDetails): Promise<void> {
		const before = this.account()!.billing;
		const isTaxChanged = billing.country !== before.country || billing.vatId !== before.vatId;
		await this.run(async () => {
			const {renewal} = await callSponsorApi('PUT /account/billing', billing);
			const sponsorship = await this.load();
			this.billing(null);
			this.message(isTaxChanged && renewal !== null && sponsorship !== null
				? `Saved. From ${formatDay(sponsorship.paidUntil!)}, you’ll pay ${formatRenewal(sponsorship, renewal)}.`
				: 'Saved.');
		}, {
			422: isTaxChanged && this.sponsorship() !== null ? 'You can change the country and the VAT ID once your payment goes through.' : 'Please check your billing details.',
			429: 'Too many attempts. Please try again in an hour.',
		});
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
			this.leave();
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
				const wasSponsoring = this.sponsorship() !== null;
				this.isCancelling(false);
				await this.load();
				if (this.account() === null || (wasSponsoring && this.sponsorship() === null)) {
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
