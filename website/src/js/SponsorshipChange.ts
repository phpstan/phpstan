import ko from '@tko/build.reference';
import type {Stripe, StripeElements} from '@stripe/stripe-js';
import {BillingDetails, callSponsorApi, statusOf} from './sponsorApi';
import type {Sponsorship} from './SponsorPortalViewModel';
import {Frequency, Tier, tiers} from './sponsorPrices';

/** In cents. */
interface Price {
	net: number;
	vat: number;
	total: number;
}

export interface ChangePrices {
	/** Null when the change waits for the renewal. The price is already lower by what is unused of the current plan. */
	now: (Price & {unused: number; paidUntil: string}) | null;
	renewal: Price;
}

const genericError = 'Something went wrong. Please try again, or write to sponsor@phpstan.org.';

// A new tier or frequency of the running sponsorship, being chosen and paid in /sponsor/manage.
export class SponsorshipChange {
	readonly frequency: ko.Observable<Frequency>;
	readonly tier: ko.Observable<Tier>;

	/** Null until they are known, and for the current plan. */
	readonly prices = ko.observable<ChangePrices | null>(null);
	readonly isCurrentPlan: ko.PureComputed<boolean>;
	readonly isBusy = ko.observable(false);
	readonly error = ko.observable<string | null>(null);

	/** The saved card was declined, so another one is asked for. */
	readonly needsCard = ko.observable(false);
	readonly isPaymentReady = ko.observable(false);

	readonly isTransfer: boolean;

	private readonly selection: ko.PureComputed<string>;
	private stripe: Stripe | null = null;
	private elements: StripeElements | null = null;

	/**
	 * @param reload loads the account again, and returns its running sponsorship
	 * @param done closes this with a message
	 */
	constructor(
		readonly sponsorship: Sponsorship,
		private readonly billing: BillingDetails,
		private readonly reload: () => Promise<Sponsorship | null>,
		private readonly done: (message: string) => void,
	) {
		this.isTransfer = sponsorship.collection === 'bank-transfer';
		this.frequency = ko.observable<Frequency>(sponsorship.frequency ?? 'monthly');
		this.tier = ko.observable(tiers.find((tier) => tier.id === sponsorship.tier)!);
		this.selection = ko.pureComputed(() => `${this.tier().id}/${this.frequency()}`);
		this.isCurrentPlan = ko.pureComputed(() => this.selection() === `${sponsorship.tier}/${sponsorship.frequency}`);
		this.selection.subscribe(() => {
			this.error(null);
			void this.loadPrices();
		});
	}

	private async loadPrices(): Promise<void> {
		this.prices(null);
		if (this.isCurrentPlan()) {
			return;
		}

		const selection = this.selection();
		try {
			const prices = await callSponsorApi<ChangePrices>('GET', `/sponsorship/change/${selection}`);
			// an answer about a plan that is no longer selected is ignored
			if (selection === this.selection()) {
				this.prices(prices);
			}
		} catch (e) {
			if (selection === this.selection()) {
				this.failed(e);
			}
		}
	}

	async confirm(): Promise<void> {
		const prices = this.prices();
		if (prices === null || this.isBusy()) {
			return;
		}

		await this.run(async () => {
			const {clientSecret} = await callSponsorApi<{clientSecret: string | null}>('POST', '/sponsorship/change', {
				plan: {tier: this.tier().id, frequency: this.frequency()},
				expectedTotal: prices.now?.total ?? null,
			});
			if (clientSecret !== null) {
				await this.finishPayment(clientSecret);
				return;
			}

			await this.reload();
			this.done(prices.now === null ? 'Change scheduled.' : 'Thank you! We’ll email you the invoice.');
		});
	}

	/** The bank wants a confirmation, or refused the saved card. */
	private async finishPayment(clientSecret: string): Promise<void> {
		const {stripePublishableKey} = await callSponsorApi<{stripePublishableKey: string}>('GET', '/signup-form');
		const {loadStripeJs, mountPayment, paymentAppearance} = await import('./sponsorPayment');
		this.stripe ??= await loadStripeJs(stripePublishableKey);
		const {paymentIntent} = await this.stripe.retrievePaymentIntent(clientSecret);
		if (paymentIntent?.status === 'requires_action') {
			const {error} = await this.stripe.handleNextAction({clientSecret});
			if (error === undefined) {
				await this.paid();
				return;
			}
		}

		this.error('Your card was declined. Please use another one.');
		this.needsCard(true);
		this.elements = this.stripe.elements({clientSecret, appearance: paymentAppearance()});
		mountPayment(this.elements, () => this.isPaymentReady(true), () => this.error(genericError));
	}

	async payWithCard(): Promise<void> {
		const {stripe, elements} = this;
		if (stripe === null || elements === null || this.isBusy()) {
			return;
		}

		await this.run(async () => {
			const {paymentParameters} = await import('./sponsorPayment');
			const {error} = await stripe.confirmPayment({elements, confirmParams: paymentParameters(this.billing), redirect: 'if_required'});
			if (error === undefined) {
				await this.paid();
			} else if (error.type !== 'validation_error') {
				// Stripe shows the others next to the field
				this.error(error.message ?? genericError);
			}
		});
	}

	/** We learn about this payment from Stripe, which takes a moment. */
	private async paid(): Promise<void> {
		for (let attempt = 0; attempt < 10; attempt++) {
			const sponsorship = await this.reload();
			if (sponsorship?.tier === this.tier().id && sponsorship.frequency === this.frequency()) {
				break;
			}

			await new Promise((resolve) => setTimeout(resolve, 1000));
		}

		this.done('Thank you! We’ll email you the invoice.');
	}

	private async run(action: () => Promise<void>): Promise<void> {
		this.isBusy(true);
		this.error(null);
		try {
			await action();
		} catch (e) {
			this.failed(e);
		} finally {
			this.isBusy(false);
		}
	}

	private failed(e: unknown): void {
		const status = statusOf(e);
		if (status === 409) {
			void this.loadPrices();
			this.error('The price has changed. Please check it again.');
			return;
		}

		if (status === 401) {
			void this.reload();
			return;
		}

		// eslint-disable-next-line no-console -- report the failure, the page shows a generic error
		console.error(e);
		this.error({422: 'This change isn’t possible right now.', 429: 'Too many attempts. Please try again in an hour.'}[status ?? 0] ?? genericError);
	}
}
