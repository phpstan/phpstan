import ko from '@tko/build.reference';
import $ from 'jquery';
import {loadStripe, Stripe, StripeElements} from '@stripe/stripe-js';
import countries from './data/countries.json';
import {sponsorFormTemplate} from './SponsorForm';
import {Frequency, maximumAmount, minimumAmount, needsVies, oneTimeAmount, Price, price, Tier, tiers, ViesState} from './sponsorPrices';

declare const __SPONSOR_API_URL__: string;

export type Step = 1 | 2 | 3;

interface FormSetup {
	country: string | null;
	stripePublishableKey: string;
}

const genericError = 'Something went wrong and you haven’t been charged. Please try again, or write to sponsor@phpstan.org.';

// The form on /sponsor: tier, billing details, payment.
export class SponsorFormViewModel extends ko.Component {
	static override readonly customElementName = 'sponsor-form';

	readonly countries = [...countries].sort((a, b) => a.country_name.localeCompare(b.country_name));

	readonly step = ko.observable<Step>(1);
	readonly frequency = ko.observable<Frequency>('annual');
	readonly tier = ko.observable<Tier>(tiers[2]);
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

	readonly isPaymentReady = ko.observable(false);
	readonly isPaying = ko.observable(false);
	readonly error = ko.observable<string | null>(null);
	readonly isPaid = ko.observable(false);

	readonly netAmount: ko.PureComputed<number>;
	readonly price: ko.PureComputed<Price>;

	private setup: Promise<FormSetup> | null = null;
	private viesXhr: JQuery.jqXHR | null = null;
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

			return this.tier().monthlyPrice * (this.frequency() === 'annual' ? 12 : 1);
		});
		this.price = ko.pureComputed(() => price(this.netAmount(), this.country() ?? '', this.vies()));

		this.loadSetup().then((setup) => {
			if (this.country() === undefined && this.countries.some((country) => country.country_code === setup.country)) {
				this.country(setup.country!);
			}
		}).catch(() => {
			// the visitor chooses the country, and the payment step tries again
		});

		const vatIdAndCountry = this.computed(() => `${this.country() ?? ''} ${this.vatId()}`);
		this.subscribe(vatIdAndCountry, () => {
			this.viesXhr?.abort();
			this.vies(needsVies(this.country() ?? '', this.vatId()) ? 'checking' : 'none');
		});
		this.subscribe(this.computed(() => vatIdAndCountry()).extend({
			notify: 'always',
			rateLimit: {timeout: 400, method: 'notifyWhenChangesStop'},
		}), () => this.checkVatId());

		// the button that had the focus is gone, and the next step starts above it
		this.subscribe(this.step, () => setTimeout(() => document.getElementById('sponsor-form-heading')?.focus()));
		this.subscribe(this.isPaid, () => setTimeout(() => document.getElementById('sponsor-form-heading')?.focus()));

		// a 3D Secure page that could not open inside this one sends the visitor back here
		if (new URLSearchParams(window.location.search).get('redirect_status') === 'succeeded') {
			this.isPaid(true);
		}
	}

	get template(): JSX.Element {
		return sponsorFormTemplate(this);
	}

	selectFrequency(frequency: Frequency): void {
		this.frequency(frequency);
	}

	selectTier(tier: Tier): void {
		this.tier(tier);
	}

	checkVatId(): void {
		const country = this.country() ?? '';
		if (!needsVies(country, this.vatId())) {
			return;
		}

		this.vies('checking');
		this.viesXhr?.abort();
		this.viesXhr = $.get(`${__SPONSOR_API_URL__}/vat-ids/${country}/${encodeURIComponent(this.vatId().trim())}`)
			.done((data: {answer: ViesState}) => this.viesAnswered(data.answer))
			.fail((_xhr, textStatus) => {
				if (textStatus !== 'abort') {
					this.viesAnswered('unavailable');
				}
			});
	}

	/** Continues by itself only when there is nothing to tell the visitor. */
	private viesAnswered(answer: ViesState): void {
		this.vies(answer);
		if (this.isWaitingForVies()) {
			this.isWaitingForVies(false);
			if (answer === 'registered') {
				void this.showPayment();
			}
		}
	}

	back(): void {
		this.error(null);
		this.elements = null;
		this.isPaymentReady(false);
		this.step(this.step() === 3 ? 2 : 1);
	}

	confirmTier(): void {
		this.error(null);
		const amount = this.netAmount();
		if (!Number.isInteger(amount) || amount < minimumAmount || amount > maximumAmount) {
			this.error(`Enter a whole amount from €${minimumAmount} to €${maximumAmount.toLocaleString('en-US')}.`);
			return;
		}

		this.step(2);
	}

	confirmBilling(): void {
		if (this.vies() === 'checking') {
			this.isWaitingForVies(true);
			return;
		}

		void this.showPayment();
	}

	private async showPayment(): Promise<void> {
		this.error(null);
		this.step(3);
		try {
			this.stripe ??= await loadStripe((await this.loadSetup()).stripePublishableKey);
			if (this.stripe === null) {
				throw new Error('Stripe.js did not load.');
			}
			// the visitor may have gone back while Stripe.js was loading
			if (this.step() !== 3) {
				return;
			}

			const isDark = document.documentElement.classList.contains('dark');
			this.elements = this.stripe.elements({
				mode: this.frequency() === 'once' ? 'payment' : 'subscription',
				amount: this.totalCents(),
				currency: 'eur',
				allowedPaymentMethodTypes: ['card'],
				appearance: {theme: isDark ? 'night' : 'stripe', variables: {colorPrimary: isDark ? '#a3b3ff' : '#4f39f6'}},
			});
			const payment = this.elements.create('payment', {
				fields: {billingDetails: 'never'},
				terms: {card: 'never'},
				wallets: {applePay: 'never', googlePay: 'never', link: 'never'},
			});
			payment.on('ready', () => this.isPaymentReady(true));
			payment.on('loaderror', () => this.error(genericError));
			payment.mount('#sponsor-payment');
		} catch (e) {
			// eslint-disable-next-line no-console -- report the failure, the page shows a generic error
			console.error(e);
			this.error(genericError);
		}
	}

	async pay(): Promise<void> {
		if (this.stripe === null || this.elements === null || this.isPaying()) {
			return;
		}

		this.isPaying(true);
		this.error(null);
		try {
			const {error: invalid} = await this.elements.submit();
			if (invalid !== undefined) {
				// Stripe shows it next to the field
				return;
			}

			const {error} = await this.stripe.confirmPayment({
				elements: this.elements,
				clientSecret: await this.signUp(),
				confirmParams: {
					return_url: window.location.origin + window.location.pathname,
					payment_method_data: {
						billing_details: {
							name: this.name(),
							email: this.email(),
							phone: '',
							address: {line1: this.street(), line2: '', city: this.city(), state: '', postal_code: this.postalCode(), country: this.country()},
						},
					},
				},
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

	private async signUp(): Promise<string> {
		const isOneTime = this.frequency() === 'once';
		const content = JSON.stringify({
			billing: {
				name: this.name(),
				email: this.email(),
				street: this.street(),
				city: this.city(),
				postalCode: this.postalCode(),
				country: this.country(),
				vatId: this.price().vatLabel !== null && this.vatId().trim() !== '' ? this.vatId().trim() : null,
			},
			plan: isOneTime ? null : {tier: this.tier().id, frequency: this.frequency()},
			oneTimeAmount: isOneTime ? this.netAmount() * 100 : null,
			expectedTotal: this.totalCents(),
		});
		if (this.signup?.content !== content) {
			const {clientSecret} = await $.ajax({
				url: `${__SPONSOR_API_URL__}/sponsorships`,
				method: 'POST',
				contentType: 'application/json',
				data: content,
			}) as {clientSecret: string};
			this.signup = {content, clientSecret};
		}

		return this.signup.clientSecret;
	}

	private signupFailed(e: unknown): void {
		const status = (e as Partial<JQuery.jqXHR>).status;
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
	private loadSetup(): Promise<FormSetup> {
		this.setup ??= Promise.resolve($.get(`${__SPONSOR_API_URL__}/signup-form`) as PromiseLike<FormSetup>).catch((e: unknown) => {
			this.setup = null;
			throw e;
		});

		return this.setup;
	}
}
