import ko from '@tko/build.reference';
import type {Stripe, StripeElements} from '@stripe/stripe-js';
import countries from './data/countries.json';
import {PlanAmount} from './PlanAmount';
import {sponsorFormTemplate} from './SponsorForm';
import {callSponsorApi, statusOf, tooManyEmails} from './sponsorApi';
import type {BillingDetails, Signup, SignupFormResponse} from './sponsorApiTypes';
import {loadStripeJs, mountPayment, paymentAppearance, paymentParameters} from './sponsorPayment';
import {allowsTransfer, formatPrice, Frequency, hasVatId, maximumAmount, minimumAmount, needsVies, oneTimeAmount, Price, price, Tier, tiers, ViesState} from './sponsorPrices';

export type Step = 1 | 2 | 3 | 4;

const genericError = 'Something went wrong and you haven’t been charged. Please try again, or write to sponsor@phpstan.org.';

// The form on /sponsor: tier, billing details, email, payment.
export class SponsorFormViewModel extends ko.Component {
	static override readonly customElementName = 'sponsor-form';

	readonly countries = [...countries].sort((a, b) => a.country_name.localeCompare(b.country_name));

	readonly step = ko.observable<Step>(1);
	readonly frequency = ko.observable<Frequency>('annual');
	readonly tier = ko.observable<Tier>(tiers[2]);
	readonly amount = new PlanAmount(this.tier, this.frequency);
	readonly isCustomAmount = ko.observable(false);
	readonly customAmount = ko.observable('100');

	readonly name = ko.observable('');
	readonly email = ko.observable('');
	readonly street = ko.observable('');
	readonly city = ko.observable('');
	readonly postalCode = ko.observable('');
	readonly country = ko.observable<string | undefined>(undefined);
	readonly vatId = ko.observable('');
	readonly vies = ko.observable<ViesState>('none');
	readonly isWaitingForVies = ko.observable(false);

	readonly code = ko.observable('');
	/** A code is being sent or checked. */
	readonly isBusy = ko.observable(false);
	/** Whether to say that a second monthly or annual sponsorship is not possible. */
	readonly alreadySponsors = ko.observable(false);

	readonly method = ko.observable<'card' | 'transfer'>('card');
	readonly isPaymentReady = ko.observable(false);
	readonly isPaying = ko.observable(false);
	readonly error = ko.observable<string | null>(null);
	readonly isPaid = ko.observable(false);

	readonly netAmount: ko.PureComputed<number>;
	readonly price: ko.PureComputed<Price>;

	private setup: Promise<SignupFormResponse> | null = null;
	private isSponsoring = false;
	/** The address of the account the visitor is signed in to. */
	private confirmedEmail: string | null = null;
	private confirmation: {id: string; email: string} | null = null;
	private viesCheck = 0;
	private stripe: Stripe | null = null;
	private elements: StripeElements | null = null;
	/** The unpaid signup, so that a declined card does not create another one. */
	private signup: {content: string; clientSecret: string} | null = null;

	constructor() {
		super();

		this.netAmount = ko.pureComputed(() => {
			if (this.frequency() === 'once') {
				return this.isCustomAmount() ? Number(this.customAmount()) : oneTimeAmount;
			}

			return this.amount.value();
		});
		this.price = ko.pureComputed(() => price(this.netAmount(), this.country() ?? '', this.vies()));

		this.loadSetup().then((setup) => {
			if (setup.account !== null) {
				this.fillIn(setup.account.billing);
				this.isSponsoring = setup.account.isSponsoring;
				return;
			}

			if (this.country() === undefined && this.countries.some((country) => country.country_code === setup.country)) {
				this.country(setup.country!);
			}
		}).catch(() => {
			// the visitor chooses the country, and the payment step tries again
		});

		const vatIdAndCountry = this.computed(() => `${this.country() ?? ''} ${this.vatId()}`);
		this.subscribe(vatIdAndCountry, () => {
			this.viesCheck++;
			this.vies(needsVies(this.country() ?? '', this.vatId()) ? 'checking' : 'none');
		});
		this.subscribe(this.computed(() => vatIdAndCountry()).extend({
			notify: 'always',
			rateLimit: {timeout: 400, method: 'notifyWhenChangesStop'},
		}), () => this.checkVatId());

		// the button that had the focus is gone, and the next step starts above it
		this.subscribe(this.step, (step) => setTimeout(() => document.getElementById(step === 3 ? 'sponsor-code' : 'sponsor-form-heading')?.focus()));
		this.subscribe(ko.pureComputed(() => `${this.frequency()} ${this.tier().id}`), () => this.alreadySponsors(false));
		this.subscribe(ko.pureComputed(() => `${this.amount.input()} ${this.customAmount()}`), () => this.error(null));
		this.subscribe(this.isPaid, () => setTimeout(() => document.getElementById('sponsor-form-heading')?.focus()));

		// a 3D Secure page that could not open inside this one sends the visitor back here
		if (new URLSearchParams(window.location.search).get('redirect_status') === 'succeeded') {
			this.isPaid(true);
		}
	}

	get template(): JSX.Element {
		return sponsorFormTemplate(this);
	}

	checkVatId(): void {
		const country = this.country() ?? '';
		if (!needsVies(country, this.vatId())) {
			return;
		}

		this.vies('checking');
		// an answer about a VAT ID that has been changed since is ignored
		const check = ++this.viesCheck;
		const answered = (answer: ViesState): void => {
			if (check === this.viesCheck) {
				this.viesAnswered(answer);
			}
		};
		callSponsorApi(`GET /vat-ids/${country}/${encodeURIComponent(this.vatId().trim())}`)
			.then((data) => answered(data.answer), () => answered('unavailable'));
	}

	/** Continues by itself only when there is nothing to tell the visitor. */
	private viesAnswered(answer: ViesState): void {
		this.vies(answer);
		if (this.isWaitingForVies()) {
			this.isWaitingForVies(false);
			if (answer === 'registered') {
				void this.leaveBilling();
			}
		}
	}

	back(): void {
		this.error(null);
		this.elements = null;
		this.isPaymentReady(false);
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
		if (this.vies() === 'checking') {
			this.isWaitingForVies(true);
			return;
		}

		void this.leaveBilling();
	}

	/** An address is confirmed once, unless it changes. */
	private async leaveBilling(): Promise<void> {
		if (this.email() === this.confirmedEmail) {
			await this.showPayment();
		} else if (this.email() === this.confirmation?.email) {
			this.error(null);
			this.step(3);
		} else {
			await this.sendCode();
		}
	}

	async sendCode(): Promise<void> {
		await this.run(async () => {
			const email = this.email();
			const {id} = await callSponsorApi('POST /email-confirmations', {email});
			this.confirmation = {id, email};
			this.code('');
			this.step(3);
		}, {422: 'Please check your email address.', 429: tooManyEmails});
	}

	async confirmEmail(): Promise<void> {
		await this.run(async () => {
			await callSponsorApi(`POST /email-confirmations/${this.confirmation!.id}`, {code: this.code().trim(), billing: this.billing()});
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

	private fillIn(billing: BillingDetails): void {
		this.confirmedEmail = billing.email;
		this.name(billing.name);
		this.email(billing.email);
		this.street(billing.street);
		this.city(billing.city);
		this.postalCode(billing.postalCode);
		this.country(billing.country);
		this.vatId(billing.vatId ?? '');
	}

	private billing(): BillingDetails {
		return {
			name: this.name(),
			email: this.email(),
			street: this.street(),
			city: this.city(),
			postalCode: this.postalCode(),
			country: this.country() ?? '',
			vatId: hasVatId(this.country() ?? '') && this.vatId().trim() !== '' ? this.vatId().trim() : null,
		};
	}

	allowsTransfer(): boolean {
		return allowsTransfer(this.tier(), this.frequency(), this.country() ?? '');
	}

	private async showPayment(): Promise<void> {
		this.error(null);
		this.method('card');
		this.step(4);
		try {
			this.stripe ??= await loadStripeJs((await this.loadSetup()).stripePublishableKey);
			// the visitor may have gone back while Stripe.js was loading
			if (this.step() !== 4) {
				return;
			}

			this.elements = this.stripe.elements({
				mode: this.frequency() === 'once' ? 'payment' : 'subscription',
				amount: this.totalCents(),
				currency: 'eur',
				allowedPaymentMethodTypes: ['card'],
				appearance: paymentAppearance(),
			});
			mountPayment(this.elements, () => this.isPaymentReady(true), () => this.error(genericError));
		} catch (e) {
			// eslint-disable-next-line no-console -- report the failure, the page shows a generic error
			console.error(e);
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
			if (this.method() === 'transfer') {
				await callSponsorApi('POST /sponsorships', this.signupData());
				this.isPaid(true);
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
				confirmParams: paymentParameters(this.billing()),
				redirect: 'if_required',
			});
			if (error !== undefined) {
				this.error(error.message ?? genericError);
				return;
			}

			this.isPaid(true);
		} catch (e) {
			this.signupFailed(e);
		} finally {
			this.isPaying(false);
		}
	}

	private signupData(): Signup {
		const frequency = this.frequency();
		return {
			billing: this.billing(),
			plan: frequency === 'once' ? null : {tier: this.tier().id, frequency, price: this.netAmount() * 100},
			oneTimeAmount: frequency === 'once' ? this.netAmount() * 100 : null,
			expectedTotal: this.totalCents(),
			byTransfer: this.method() === 'transfer',
		};
	}

	/** Starts a sponsorship paid by card. */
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
			this.checkVatId();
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
