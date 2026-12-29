import ko from '@tko/build.reference';
import type {Stripe, StripeElements} from '@stripe/stripe-js';
import {BillingFields} from './BillingFields';
import {PlanAmount} from './PlanAmount';
import {SponsorListing} from './SponsorListing';
import {sponsorFormTemplate} from './SponsorForm';
import {callSponsorApi, statusOf, tooManyEmails} from './sponsorApi';
import type {PaymentMethodType, Plan, Signup, SignupFormResponse} from './sponsorApiTypes';
import {loadStripeJs, mountPayment, paymentAppearance, paymentParameters} from './sponsorPayment';
import {formatPrice, Frequency, maximumAmount, minimumAmount, oneTimeAmount, paymentMethods, Price, price, Tier, tiers} from './sponsorPrices';

export type Step = 1 | 2 | 3 | 4;

const genericError = 'Something went wrong and you haven’t been charged. Please try again, or write to sponsor@phpstan.org.';

// The form on /sponsor: tier, billing details, email, payment.
export class SponsorFormViewModel extends ko.Component {
	static override readonly customElementName = 'sponsor-form';

	readonly step = ko.observable<Step>(1);
	readonly frequency = ko.observable<Frequency>('annual');
	readonly tier = ko.observable<Tier>(tiers[2]);
	readonly amount = new PlanAmount(this.tier, this.frequency);
	readonly isCustomAmount = ko.observable(false);
	readonly customAmount = ko.observable('100');

	readonly billing = new BillingFields();

	readonly code = ko.observable('');
	/** A code is being sent or checked. */
	readonly isBusy = ko.observable(false);
	/** Whether to say that a second monthly or annual sponsorship is not possible. */
	readonly alreadySponsors = ko.observable(false);

	readonly method = ko.observable<PaymentMethodType>('card');
	readonly isPaymentReady = ko.observable(false);
	readonly isPaying = ko.observable(false);
	readonly error = ko.observable<string | null>(null);
	readonly isPaid = ko.observable(false);
	/** Shown after paying for a monthly or annual sponsorship. */
	readonly listing = ko.observable<SponsorListing | null>(null);

	readonly netAmount: ko.PureComputed<number>;
	readonly price: ko.PureComputed<Price>;

	private setup: Promise<SignupFormResponse> | null = null;
	private isSponsoring = false;
	/** The address of the account the visitor is signed in to. */
	private confirmedEmail: string | null = null;
	private confirmation: {id: string; email: string} | null = null;
	private stripe: Stripe | null = null;
	private elements: StripeElements | null = null;
	/** What the fields of Stripe are for. Null before they are shown. */
	private shownMethod: PaymentMethodType | null = null;
	/** The unpaid signup, so that a declined payment does not create another one. */
	private signup: {content: string; clientSecret: string} | null = null;

	constructor() {
		super();

		this.netAmount = ko.pureComputed(() => {
			if (this.frequency() === 'once') {
				return this.isCustomAmount() ? Number(this.customAmount()) : oneTimeAmount;
			}

			return this.amount.value();
		});
		this.price = ko.pureComputed(() => price(this.netAmount(), this.billing.country() ?? '', this.billing.vies()));

		const untouched = this.chosen();
		this.loadSetup().then((setup) => {
			if (setup.account !== null) {
				this.billing.fillIn(setup.account.billing);
				this.confirmedEmail = setup.account.billing.email;
				this.isSponsoring = setup.account.isSponsoring;
				if (setup.account.lastPlan !== null && this.chosen() === untouched) {
					this.preselect(setup.account.lastPlan);
				}
				return;
			}

			if (this.billing.country() === undefined && this.billing.countries.some((country) => country.country_code === setup.country)) {
				this.billing.country(setup.country!);
			}
		}).catch(() => {
			// the visitor chooses the country, and the payment step tries again
		});

		// the button that had the focus is gone, and the next step starts above it
		this.subscribe(this.step, (step) => setTimeout(() => {
			showHeading();
			if (step === 3) {
				document.getElementById('sponsor-code')?.focus({preventScroll: true});
			}
		}));
		this.subscribe(ko.pureComputed(() => `${this.frequency()} ${this.tier().id}`), () => this.alreadySponsors(false));
		this.subscribe(ko.pureComputed(() => `${this.amount.input()} ${this.customAmount()}`), () => this.error(null));
		this.subscribe(this.method, () => {
			this.error(null);
			void this.showFields();
		});
		this.subscribe(this.isPaid, () => setTimeout(showHeading));

		// a 3D Secure page that could not open inside this one sends the visitor back here
		if (new URLSearchParams(window.location.search).get('redirect_status') === 'succeeded') {
			this.isPaid(true);
		}
	}

	get template(): JSX.Element {
		return sponsorFormTemplate(this);
	}

	private chosen(): string {
		return `${this.step()} ${this.frequency()} ${this.tier().id} ${this.amount.input()}`;
	}

	private preselect({tier, frequency, price: cents}: Plan): void {
		this.tier(tiers.find(({id}) => id === tier)!);
		this.frequency(frequency);
		this.amount.startFrom(cents / 100);
	}

	back(): void {
		this.error(null);
		this.hideFields();
		this.step(this.step() > 2 ? 2 : 1);
	}

	confirmTier(): void {
		this.error(null);
		if (this.frequency() !== 'once' && this.amount.error() !== null) {
			this.error(this.amount.error());
			return;
		}

		const amount = this.netAmount();
		if (!Number.isInteger(amount) || amount < minimumAmount || amount > maximumAmount) {
			this.error(`Enter a whole amount from ${formatPrice(minimumAmount)} to ${formatPrice(maximumAmount)}.`);
			return;
		}

		if (this.isSponsoring && this.frequency() !== 'once') {
			this.alreadySponsors(true);
			return;
		}

		this.step(2);
	}

	confirmBilling(): void {
		this.billing.submit(() => void this.leaveBilling());
	}

	/** An address is confirmed once, unless it changes. */
	private async leaveBilling(): Promise<void> {
		if (this.billing.email() === this.confirmedEmail) {
			await this.showPayment();
		} else if (this.billing.email() === this.confirmation?.email) {
			this.error(null);
			this.step(3);
		} else {
			await this.sendCode();
		}
	}

	async sendCode(): Promise<void> {
		await this.run(async () => {
			const email = this.billing.email();
			const {id} = await callSponsorApi('POST /email-confirmations', {email});
			this.confirmation = {id, email};
			this.code('');
			this.step(3);
		}, {422: 'Please check your email address.', 429: tooManyEmails});
	}

	async confirmEmail(): Promise<void> {
		await this.run(async () => {
			await callSponsorApi(`POST /email-confirmations/${this.confirmation!.id}`, {code: this.code().trim(), billing: this.billing.value()});
			this.confirmedEmail = this.confirmation!.email;
			this.confirmation = null;
			this.isSponsoring = false;
			void this.showPayment();
		}, {403: 'This code isn’t valid. Check it, or send a new one.', 422: 'Please check your billing details.'});
	}

	private async run(action: () => Promise<void>, errors: Record<number, string>): Promise<void> {
		if (this.isBusy()) {
			return;
		}

		this.isBusy(true);
		this.error(null);
		try {
			await action();
		} catch (e) {
			this.error(errors[statusOf(e) ?? 0] ?? genericError);
		} finally {
			this.isBusy(false);
		}
	}

	paymentMethods(): PaymentMethodType[] {
		return paymentMethods(this.tier(), this.frequency(), this.netAmount(), this.billing.country() ?? '');
	}

	private async showPayment(): Promise<void> {
		this.error(null);
		this.method('card');
		this.step(4);
		await this.showFields();
	}

	private hideFields(): void {
		this.elements = null;
		this.shownMethod = null;
		this.isPaymentReady(false);
	}

	private async showFields(): Promise<void> {
		const method = this.method();
		if (this.step() !== 4 || method === 'bank-transfer' || method === this.shownMethod) {
			return;
		}

		this.hideFields();
		this.shownMethod = method;
		try {
			this.stripe ??= await loadStripeJs((await this.loadSetup()).stripePublishableKey);
			// the visitor may have gone back or chosen another method while Stripe.js was loading
			if (this.step() !== 4 || method !== this.shownMethod) {
				return;
			}

			this.elements = this.stripe.elements({
				mode: this.frequency() === 'once' ? 'payment' : 'subscription',
				amount: this.totalCents(),
				currency: 'eur',
				allowedPaymentMethodTypes: [method === 'sepa-debit' ? 'sepa_debit' : 'card'],
				appearance: paymentAppearance(),
				loader: 'never',
			});
			mountPayment(this.elements, () => this.isPaymentReady(true), () => this.error(genericError));
		} catch (e) {
			// eslint-disable-next-line no-console -- report the failure, the page shows a generic error
			console.error(e);
			this.shownMethod = null;
			this.error(genericError);
		}
	}

	async pay(): Promise<void> {
		if (this.isPaying()) {
			return;
		}

		this.isPaying(true);
		this.error(null);
		try {
			if (this.method() === 'bank-transfer') {
				await callSponsorApi('POST /sponsorships', this.signupData());
				this.paid();
				return;
			}

			if (this.stripe === null || this.elements === null) {
				return;
			}

			const {error: invalid} = await this.elements.submit();
			if (invalid !== undefined) {
				// Stripe shows it next to the field
				return;
			}

			const {error} = await this.stripe.confirmPayment({
				elements: this.elements,
				clientSecret: await this.signUp(),
				confirmParams: paymentParameters(this.billing.value()),
				redirect: 'if_required',
			});
			if (error !== undefined) {
				this.error(error.message ?? genericError);
				return;
			}

			this.paid();
		} catch (e) {
			this.signupFailed(e);
		} finally {
			this.isPaying(false);
		}
	}

	private paid(): void {
		this.isPaid(true);
		if (this.frequency() !== 'once') {
			callSponsorApi('GET /account').then(({listing}) => {
				this.listing(new SponsorListing(listing, this.tier().id, this.billing.name()));
			}).catch(() => {
				// the portal asks for it too
			});
		}
	}

	private signupData(): Signup {
		const frequency = this.frequency();
		return {
			billing: this.billing.value(),
			plan: frequency === 'once' ? null : {tier: this.tier().id, frequency, price: this.netAmount() * 100},
			oneTimeAmount: frequency === 'once' ? this.netAmount() * 100 : null,
			expectedTotal: this.totalCents(),
			method: this.method(),
		};
	}

	/** Starts a sponsorship paid through Stripe. */
	private async signUp(): Promise<string> {
		const data = this.signupData();
		const content = JSON.stringify(data);
		if (this.signup?.content !== content) {
			const {clientSecret} = await callSponsorApi('POST /sponsorships', data);
			// only a bank transfer has none
			this.signup = {content, clientSecret: clientSecret!};
		}

		return this.signup.clientSecret;
	}

	private signupFailed(e: unknown): void {
		const status = statusOf(e);
		if (status === 401) {
			this.confirmedEmail = null;
			this.back();
			this.error('You’ve been signed out. Continue to confirm your email again.');
			return;
		}

		if (status === 409) {
			this.back();
			this.billing.checkVatId();
			this.error('VIES answered differently this time, so the VAT has changed. Please check your VAT ID.');
			return;
		}

		if (status === 422) {
			this.back();
			this.error('Please check your billing details.');
			return;
		}

		// eslint-disable-next-line no-console -- report the failure, the page shows a generic error
		console.error(e);
		this.error(genericError);
	}

	private totalCents(): number {
		return Math.round(this.price().total * 100);
	}

	/** Loaded once; a failure is not kept. */
	private loadSetup(): Promise<SignupFormResponse> {
		this.setup ??= callSponsorApi('GET /signup-form').catch((e: unknown) => {
			this.setup = null;
			throw e;
		});

		return this.setup;
	}
}

function showHeading(): void {
	const heading = document.getElementById('sponsor-form-heading');
	heading?.scrollIntoView();
	heading?.focus({preventScroll: true});
}
