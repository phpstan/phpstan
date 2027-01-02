// The prices and VAT rules of sponsor-api (Tier, Frequency and VatTreatment).
// The API refuses a signup whose total differs from its own.

import type {Frequency as RecurringFrequency, PaymentMethodType, Plan, Tier as TierId, ViesAnswer} from './sponsorApiTypes';

export type Frequency = RecurringFrequency | 'once';
export type ViesState = ViesAnswer | 'none' | 'checking';

export interface Tier {
	id: TierId;
	name: string;
	/** The lowest one. */
	monthlyPrice: number;
	reward: string;
}

export const tiers: Tier[] = [
	{id: 'individual-developer', name: 'Individual Developer', monthlyPrice: 5, reward: 'Your name in BACKERS.md'},
	{id: 'small-team', name: 'Small Team', monthlyPrice: 30, reward: 'Company name in BACKERS.md'},
	{id: 'bronze-company', name: 'Bronze Company Sponsor', monthlyPrice: 100, reward: 'Your logo in the README and on the homepage'},
	{id: 'silver-company', name: 'Silver Company Sponsor', monthlyPrice: 300, reward: 'Your logo placed higher than bronze'},
	{id: 'gold-company', name: 'Gold Company Sponsor', monthlyPrice: 500, reward: 'Your logo placed higher than silver'},
];

export const oneTimeAmount = 50;
export const minimumAmount = 5;
export const maximumAmount = 100_000;

/** In euros for one payment, without VAT. */
export function lowestPrice(tier: Tier, frequency: Frequency): number {
	return tier.monthlyPrice * (frequency === 'annual' ? 12 : 1);
}

/** As App\Sponsorship\Plan::isOffered(). */
export function highestPrice(tier: Tier, frequency: Frequency): number {
	const next = tiers[tiers.indexOf(tier) + 1];
	return next === undefined ? maximumAmount : lowestPrice(next, frequency) - 1;
}

const vatRate = 21;
const otherEuCountries = new Set('AT BE BG CY DE DK EE ES FI FR GR HR HU IE IT LT LU LV MT NL PL PT RO SE SI SK'.split(' '));

export function hasVatId(country: string): boolean {
	return country === 'CZ' || otherEuCountries.has(country);
}

export function needsVies(country: string, vatId: string): boolean {
	return otherEuCountries.has(country) && vatId.trim() !== '';
}

/** In SEPA besides the EU. */
const otherSepaCountries = new Set('AD AL CH GB IS LI MC MD ME MK NO RS SM VA'.split(' '));

/** As App\Sponsorship\Tier::includesLogo(). */
export function includesLogo(tier: TierId): boolean {
	return tiers.find(({id}) => id === tier)!.monthlyPrice >= 100;
}

/** As App\Sponsorship\BankTransfer. */
export function transferPays(tier: Tier): boolean {
	return tier.monthlyPrice >= 100;
}

/** As App\Sponsorship\SepaDebit. In euros for one payment, without VAT. */
export const maximumDebit = 8264;
const debitCountries = new Set(['AT', 'BE', 'DE', 'ES', 'FR', 'IT', 'NL']);

/** @param net euros for one payment */
export function paymentMethods(tier: Tier, frequency: Frequency, net: number, country: string): PaymentMethodType[] {
	const methods: PaymentMethodType[] = ['card'];
	if (frequency === 'annual' && net <= maximumDebit && debitCountries.has(country)) {
		methods.push('sepa-debit');
	}
	if (frequency === 'annual' && transferPays(tier) && (hasVatId(country) || otherSepaCountries.has(country))) {
		methods.push('bank-transfer');
	}
	return methods;
}

export interface Price {
	net: number;
	vat: number;
	total: number;
	vatLabel: string | null;
}

/** In euros. Net prices are whole euros, so there is nothing to round but the binary fractions. */
export function price(net: number, country: string, vies: ViesState): Price {
	if (!hasVatId(country)) {
		return {net, vat: 0, total: net, vatLabel: null};
	}

	if (country !== 'CZ' && vies === 'registered') {
		return {net, vat: 0, total: net, vatLabel: 'VAT 0 % (reverse charge)'};
	}

	const totalCents = net * (100 + vatRate);
	return {net, vat: (net * vatRate) / 100, total: totalCents / 100, vatLabel: `VAT ${vatRate} %`};
}

export function formatPrice(euros: number): string {
	return (euros < 0 ? '-€' : '€') + Math.abs(euros).toLocaleString('en-US', {minimumFractionDigits: Number.isInteger(euros) ? 0 : 2, maximumFractionDigits: 2});
}

export function cents(amount: number): string {
	return formatPrice(amount / 100);
}

export function per(frequency: RecurringFrequency): string {
	return frequency === 'annual' ? 'a year' : 'a month';
}

export function tierName(plan: Plan): string {
	return tiers.find(({id}) => id === plan.tier)!.name;
}
