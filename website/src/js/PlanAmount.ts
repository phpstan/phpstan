import ko from '@tko/build.reference';
import type {Frequency as RecurringFrequency} from './sponsorApiTypes';
import {formatPrice, Frequency, highestPrice, lowestPrice, maximumAmount, minimumAmount, oneTimeAmount, Tier, tiers} from './sponsorPrices';

interface Amount {
	euros: number;
	frequency: Frequency;
}

const paymentsAYear: Record<Frequency, number> = {monthly: 12, annual: 1, once: 1};

// The chosen tier and how much the sponsor pays for it: its price, or more, up to the next tier.
export class PlanAmount {
	readonly input: ko.Observable<string>;
	/** Euros without VAT. Not a number while the input is not a whole one. */
	readonly value: ko.PureComputed<number>;
	readonly isValid: ko.PureComputed<boolean>;
	/** The amounts that are possible, such as "€100 to €299". */
	readonly range: ko.PureComputed<string>;
	/** The tier that an amount outside the range belongs to. */
	readonly fittingTier: ko.PureComputed<Tier | undefined>;
	/** Whether the input is shown instead of the price. */
	readonly isEditable: ko.PureComputed<boolean>;

	private readonly isEditing = ko.observable(false);

	/** Filled in whenever its tier is chosen. */
	private initial: Amount & {tier: Tier};
	/** The last monthly or annual amount that was not converted from another one, so that a changed frequency can be changed back. */
	private recurring: Amount;
	private oneTime = String(oneTimeAmount);
	/** What the input holds, unless the sponsor typed it. */
	private filledIn: string | null;

	/**
	 * @param euros for the tier and frequency that are selected now
	 * @param offered the tiers to choose from
	 */
	constructor(
		readonly tier: ko.Observable<Tier>,
		readonly frequency: ko.Observable<Frequency> | ko.Observable<RecurringFrequency>,
		euros = lowestPrice(tier(), frequency()),
		readonly offered: Tier[] = tiers,
	) {
		this.initial = {tier: tier(), frequency: frequency(), euros};
		this.recurring = this.initial;
		this.filledIn = String(euros);
		this.input = ko.observable(this.filledIn);
		this.value = ko.pureComputed(() => parse(this.input()));
		this.isValid = ko.pureComputed(() => this.value() >= this.lowest() && this.value() <= this.highest());
		this.range = ko.pureComputed(() => {
			if (this.highest() < maximumAmount) {
				return `${formatPrice(this.lowest())} to ${formatPrice(this.highest())}`;
			}

			// hardly anybody gets to see the other limit
			return this.value() > maximumAmount ? `Up to ${formatPrice(maximumAmount)}` : `${formatPrice(this.lowest())}+`;
		});
		this.fittingTier = ko.pureComputed(() => this.isValid() || frequency() === 'once'
			? undefined
			: offered.find((other) => this.value() >= lowestPrice(other, frequency()) && this.value() <= highestPrice(other, frequency())));

		this.isEditable = ko.pureComputed(() => this.isEditing() || frequency() === 'once');

		this.input.subscribe((text) => {
			if (text === this.filledIn) {
				return;
			}

			this.filledIn = null;
			if (frequency() === 'once') {
				this.oneTime = text;
			} else {
				this.recurring = {euros: parse(text), frequency: frequency()};
			}
		});
		frequency.subscribe((next: Frequency) => this.fillIn(next === 'once' ? this.oneTime : String(this.convert(this.recurring))));
	}

	edit(): void {
		this.isEditing(true);
	}

	/** @param euros by default the price of the tier, or what the sponsor pays for it now */
	choose(tier: Tier, euros?: number): void {
		this.tier(tier);
		this.isEditing(false);
		this.recurring = euros === undefined && tier === this.initial.tier
			? this.initial
			: {euros: euros ?? lowestPrice(tier, this.frequency()), frequency: this.frequency()};
		this.fillIn(String(this.convert(this.recurring)));
	}

	/** Selects what the sponsor paid the last time. */
	startFrom(tier: Tier, euros: number): void {
		this.initial = {tier, frequency: this.frequency(), euros};
		this.choose(tier);
	}

	private lowest(): number {
		return this.frequency() === 'once' ? minimumAmount : lowestPrice(this.tier(), this.frequency());
	}

	private highest(): number {
		return this.frequency() === 'once' ? maximumAmount : highestPrice(this.tier(), this.frequency());
	}

	/** To the selected frequency, within the selected tier. */
	private convert({euros, frequency}: Amount): number {
		const converted = Math.floor(euros * paymentsAYear[frequency] / paymentsAYear[this.frequency()]);
		return Number.isNaN(converted) ? this.lowest() : Math.min(this.highest(), Math.max(this.lowest(), converted));
	}

	private fillIn(text: string): void {
		this.filledIn = text;
		this.input(text);
	}
}

function parse(text: string): number {
	const digits = text.replace(/[\s,]/g, '');
	return /^\d+$/.test(digits) ? Number(digits) : NaN;
}
