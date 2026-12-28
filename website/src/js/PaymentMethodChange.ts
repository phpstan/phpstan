import ko from '@tko/build.reference';
import type {Stripe, StripeElements} from '@stripe/stripe-js';
import {callSponsorApi, statusOf} from './sponsorApi';
import type {BillingDetails, SponsorshipResponse} from './sponsorApiTypes';

const genericError = 'Something went wrong. Please try again, or write to sponsor@phpstan.org.';
const declined = 'Your card was declined. Please use another one.';

// Another card or IBAN for the running sponsorship, being entered in /sponsor/manage. It also pays for an overdue renewal.
export class PaymentMethodChange {
	/** Euro cents to pay now. */
	readonly due = ko.observable<number | null>(null);
	readonly isReady = ko.observable(false);
	readonly isBusy = ko.observable(false);
	readonly error = ko.observable<string | null>(null);

	private stripe: Stripe | null = null;
	private elements: StripeElements | null = null;

	/**
	 * @param reload loads the account again, and returns its running sponsorship
	 * @param done closes this with a message
	 */
	constructor(
		private readonly billing: BillingDetails,
		private readonly reload: () => Promise<SponsorshipResponse | null>,
		private readonly done: (message: string) => void,
	) {
		void this.run(() => this.showFields());
	}

	async submit(): Promise<void> {
		const {stripe, elements} = this;
		if (stripe === null || elements === null || this.isBusy()) {
			return;
		}

		await this.run(async () => {
			const {paymentParameters} = await import('./sponsorPayment');
			const {error} = await stripe.confirmSetup({elements, confirmParams: paymentParameters(this.billing), redirect: 'if_required'});
			if (error !== undefined) {
				if (error.type !== 'validation_error') {
					// Stripe shows the others next to the field
					this.error(error.message ?? genericError);
				}
				return;
			}

			const {clientSecret} = await callSponsorApi('PUT /sponsorship/payment-method');
			if (clientSecret !== null && !await this.confirmPayment(stripe, clientSecret)) {
				// what is saved cannot be saved again
				await this.showFields();
				this.error(declined);
				return;
			}

			const isPending = (await this.reload())?.isDebitSent;
			this.done(this.due() === null ? 'Payment method changed.' : `Thank you! We’ll email you the invoice${isPending ? ' once your payment arrives' : ''}.`);
		});
	}

	/** @return whether the overdue renewal is paid */
	private async confirmPayment(stripe: Stripe, clientSecret: string): Promise<boolean> {
		const {paymentIntent} = await stripe.retrievePaymentIntent(clientSecret);
		if (paymentIntent?.status !== 'requires_action') {
			return false;
		}

		const {error} = await stripe.handleNextAction({clientSecret});
		if (error !== undefined) {
			return false;
		}

		// we learn about this payment from Stripe, which takes a moment
		for (let attempt = 0; attempt < 10 && (await this.reload())?.status === 'overdue'; attempt++) {
			await new Promise((resolve) => setTimeout(resolve, 1000));
		}

		return true;
	}

	private async showFields(): Promise<void> {
		this.isReady(false);
		const [{clientSecret, due}, {stripePublishableKey}, {loadStripeJs, mountPayment, paymentAppearance}] = await Promise.all([
			callSponsorApi('POST /sponsorship/payment-method'),
			callSponsorApi('GET /signup-form'),
			import('./sponsorPayment'),
		]);
		this.due(due);
		this.stripe ??= await loadStripeJs(stripePublishableKey);
		this.elements = this.stripe.elements({clientSecret, appearance: paymentAppearance(), loader: 'never'});
		mountPayment(this.elements, () => this.isReady(true), () => this.error(genericError));
	}

	private async run(action: () => Promise<void>): Promise<void> {
		this.isBusy(true);
		this.error(null);
		try {
			await action();
		} catch (e) {
			const status = statusOf(e);
			if (status === 401) {
				void this.reload();
				return;
			}

			// eslint-disable-next-line no-console -- report the failure, the page shows a generic error
			console.error(e);
			this.error({422: 'This isn’t possible right now.', 429: 'Too many attempts. Please try again in an hour.'}[status ?? 0] ?? genericError);
		} finally {
			this.isBusy(false);
		}
	}
}
