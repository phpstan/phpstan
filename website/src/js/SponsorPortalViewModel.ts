import ko from '@tko/build.reference';
import {BillingFields} from './BillingFields';
import {PaymentMethodChange} from './PaymentMethodChange';
import {SponsorListing} from './SponsorListing';
import {formatRenewal, sponsorPortalTemplate} from './SponsorPortal';
import {SponsorshipChange} from './SponsorshipChange';
import {callSponsorApi, statusOf, tooManyEmails} from './sponsorApi';
import type {AccountResponse, BillingDetails, SponsorshipResponse} from './sponsorApiTypes';
import {formatDay} from './sponsorComponents';

const genericError = 'Something went wrong. Please try again, or write to sponsor@phpstan.org.';
/** What a link to confirm a new address starts with. */
const emailToken = 'email=';
/** Where emails link to the Billing tab. */
const billingHash = 'billing';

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
	/** Null while the address is not being changed. */
	readonly newEmail = ko.observable<ko.Observable<string> | null>(null);
	/** Null while the payment method is not being changed. */
	readonly paymentMethod = ko.observable<PaymentMethodChange | null>(null);
	/** Null without a sponsorship. */
	readonly listing = ko.observable<SponsorListing | null>(null);
	readonly isEditing: ko.PureComputed<boolean>;

	/** The monthly or annual sponsorship. There is one at most. */
	readonly sponsorship: ko.PureComputed<SponsorshipResponse | null>;

	constructor() {
		super();

		this.sponsorship = ko.pureComputed(() => this.account()?.sponsorships
			.find((sponsorship) => sponsorship.plan !== null && ['pending', 'active', 'overdue', 'cancelled'].includes(sponsorship.status)) ?? null);

		this.isEditing = ko.pureComputed(() => this.billing() !== null || this.newEmail() !== null || this.paymentMethod() !== null);

		// both are shown under the heading, and the button that caused them may be far below
		this.subscribe(ko.pureComputed(() => this.message() ?? this.error()), (text) => {
			if (text !== null) {
				setTimeout(() => document.getElementById('sponsor-portal-heading')?.scrollIntoView({block: 'nearest'}));
			}
		});

		const token = window.location.hash.substring(1);
		if (token !== '') {
			// the link works once, so it should not stay in the history
			window.history.replaceState(null, '', window.location.pathname);
		}

		if (token === billingHash) {
			void this.openBilling();
		} else if (token.startsWith(emailToken)) {
			void this.confirmEmail(token.substring(emailToken.length));
		} else {
			void this.open(token);
		}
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

	private async openBilling(): Promise<void> {
		await this.load();
		if (this.account() !== null) {
			this.tab('billing');
		}
	}

	private async confirmEmail(token: string): Promise<void> {
		let message: string | null = null;
		let error: string | null = null;
		try {
			await callSponsorApi('PUT /account/email', {token});
			message = 'Email changed.';
		} catch (e) {
			error = statusOf(e) === 422 ? 'This link is no longer valid. Please change your email again.' : genericError;
		}

		// the visitor may not be signed in on this device
		await this.openBilling();
		this.message(message);
		this.error(error ?? this.error());
	}

	private async load(): Promise<SponsorshipResponse | null> {
		try {
			const account = await callSponsorApi('GET /account');
			this.account(account);
			const plan = this.sponsorship()?.plan;
			this.listing(plan ? new SponsorListing(account.listing, plan.tier, account.billing.name) : null);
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
		this.listing(null);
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
		this.newEmail(null);
		this.paymentMethod(null);
	}

	startChange(sponsorship: SponsorshipResponse): void {
		this.message(null);
		this.change(new SponsorshipChange(sponsorship, this.account()!.paymentMethod?.type === 'sepa-debit', this.account()!.billing, () => this.load(), (message) => {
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

	editEmail(): void {
		this.message(null);
		this.error(null);
		this.newEmail(ko.observable(''));
	}

	async sendEmailLink(email: string): Promise<void> {
		await this.run(async () => {
			await callSponsorApi('POST /account/email', {email});
			this.newEmail(null);
			this.message(`Open the link we sent to ${email} to confirm it.`);
		}, {422: 'Please check your email address.', 429: tooManyEmails});
	}

	editPaymentMethod(): void {
		this.show('billing');
		this.paymentMethod(new PaymentMethodChange(this.account()!.billing, () => this.load(), (message) => {
			this.paymentMethod(null);
			this.message(message);
		}));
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
