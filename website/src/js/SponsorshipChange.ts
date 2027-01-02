import ko from '@tko/build.reference';
import type {Stripe, StripeElements} from '@stripe/stripe-js';
import {PlanAmount} from './PlanAmount';
import {callSponsorApi, statusOf} from './sponsorApi';
import type {BillingDetails, ChangePricesResponse, Frequency, Plan, SponsorshipResponse} from './sponsorApiTypes';
import {formatPrice, maximumDebit, Tier, tiers, transferPays} from './sponsorPrices';

const genericError = 'Something went wrong. Please try again, or write to sponsor@phpstan.org.';

// A new tier, frequency or amount of the running sponsorship, being chosen and paid in /sponsor/manage.
export class SponsorshipChange {
	readonly frequency: ko.Observable<Frequency>;
	readonly tier: ko.Observable<Tier>;
	readonly amount: PlanAmount;

	/** Null until they are known, and for the current plan. */
	readonly prices = ko.observable<ChangePricesResponse | null>(null);
	readonly isCurrentPlan: ko.PureComputed<boolean>;
	readonly isBusy = ko.observable(false);
	readonly error = ko.observable<string | null>(null);

	/** The saved card was declined, so another one is asked for. */
	readonly needsCard = ko.observable(false);
	readonly isPaymentReady = ko.observable(false);

	readonly isTransfer: boolean;
	readonly isAnnualOnly: boolean;

	private stripe: Stripe | null = null;
	private elements: StripeElements | null = null;

	/**
	 * @param reload loads the account again, and returns its running sponsorship
	 * @param done closes this with a message
	 */
	constructor(
		readonly sponsorship: SponsorshipResponse,
		private readonly isDebit: boolean,
		private readonly billing: BillingDetails,
		private readonly reload: () => Promise<SponsorshipResponse | null>,
		private readonly done: (message: string) => void,
	) {
		this.isTransfer = sponsorship.collection === 'bank-transfer';
		this.isAnnualOnly = this.isTransfer || isDebit;
		const plan = sponsorship.plan!;
		this.frequency = ko.observable(plan.frequency);
		this.tier = ko.observable(tiers.find((tier) => tier.id === plan.tier)!);
		this.amount = new PlanAmount(this.tier, this.frequency, plan.price / 100, this.isTransfer ? tiers.filter(transferPays) : tiers);
		this.isCurrentPlan = ko.pureComputed(() => this.isSelected(plan));
		const selection = ko.pureComputed(() => JSON.stringify(this.plan()));
		selection.subscribe(() => {
			this.prices(null);
			this.error(null);
		});
		// while the amount is being typed, there is nothing to ask about
		ko.pureComputed(() => selection()).extend({rateLimit: {timeout: 400, method: 'notifyWhenChangesStop'}}).subscribe(() => void this.loadPrices());
	}

	private plan(): Plan {
		return {tier: this.tier().id, frequency: this.frequency(), price: this.amount.value() * 100};
	}

	private isSelected(plan: Plan | null | undefined): boolean {
		const selected = this.plan();
		return plan?.tier === selected.tier && plan.frequency === selected.frequency && plan.price === selected.price;
	}

	private async loadPrices(): Promise<void> {
		this.prices(null);
		if (this.isCurrentPlan() || !this.amount.isValid()) {
			return;
		}

		if (this.isDebit && this.amount.value() > maximumDebit) {
			this.error(`SEPA Direct Debit pays up to ${formatPrice(maximumDebit)} a year. For more, change your payment method to a card first.`);
			return;
		}

		const plan = this.plan();
		try {
			const prices = await callSponsorApi(`GET /sponsorship/change/${plan.tier}/${plan.frequency}/${plan.price}`);
			// an answer about a plan that is no longer selected is ignored
			if (this.isSelected(plan)) {
				this.prices(prices);
			}
		} catch (e) {
			if (this.isSelected(plan)) {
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
			const {clientSecret} = await callSponsorApi('POST /sponsorship/change', {
				plan: this.plan(),
				expectedTotal: prices.now?.price.total ?? null,
			});
			if (clientSecret !== null) {
				await this.finishPayment(clientSecret);
				return;
			}

			if ((await this.reload())?.isDebitSent) {
				this.done('Thank you! Your sponsorship changes once your payment arrives.');
				return;
			}

			this.done(prices.now === null ? 'Change scheduled.' : `Thank you! We’ll email you ${this.isTransfer ? 'a proforma' : 'the'} invoice.`);
		});
	}

	/** The bank wants a confirmation, or refused the saved card. */
	private async finishPayment(clientSecret: string): Promise<void> {
		const {stripePublishableKey} = await callSponsorApi('GET /signup-form');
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
		this.elements = this.stripe.elements({clientSecret, appearance: paymentAppearance(), loader: 'never'});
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
			if (this.isSelected((await this.reload())?.plan)) {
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
