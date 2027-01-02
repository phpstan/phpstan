import {Appearance, ConfirmPaymentData, loadStripe, Stripe, StripeElements} from '@stripe/stripe-js';
import type {BillingDetails} from './sponsorApiTypes';

// Stripe's fields for a card or an IBAN, in the form on /sponsor and in /sponsor/manage.

export async function loadStripeJs(publishableKey: string): Promise<Stripe> {
	const stripe = await loadStripe(publishableKey);
	if (stripe === null) {
		throw new Error('Stripe.js did not load.');
	}

	return stripe;
}

export function paymentAppearance(): Appearance {
	const isDark = document.documentElement.classList.contains('dark');
	return {theme: isDark ? 'night' : 'stripe', variables: {colorPrimary: isDark ? '#a3b3ff' : '#4f39f6'}};
}

/** Into the element #sponsor-payment, instead of what is there. */
export function mountPayment(elements: StripeElements, ready: () => void, failed: () => void): void {
	const payment = elements.create('payment', {
		fields: {billingDetails: 'never'},
		terms: {card: 'never'},
		wallets: {applePay: 'never', googlePay: 'never', link: 'never'},
	});
	payment.on('ready', ready);
	payment.on('loaderror', failed);
	document.getElementById('sponsor-payment')?.replaceChildren();
	payment.mount('#sponsor-payment');
}

/** Stripe requires what mountPayment() does not ask for. */
export function paymentParameters(billing: BillingDetails): ConfirmPaymentData {
	return {
		return_url: window.location.origin + window.location.pathname,
		payment_method_data: {
			billing_details: {
				name: billing.name,
				email: billing.email,
				phone: '',
				address: {line1: billing.street, line2: '', city: billing.city, state: '', postal_code: billing.postalCode, country: billing.country},
			},
		},
	};
}
