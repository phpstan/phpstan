import ko from '@tko/build.reference';
import type {Frequency as RecurringFrequency} from './sponsorApiTypes';
import {formatPrice, Frequency, highestPrice, lowestPrice, Tier} from './sponsorPrices';

// How much the sponsor pays for the chosen tier: its price, or more, up to the next tier.
export class PlanAmount {
	readonly input: ko.Observable<string>;
	/** Euros without VAT. Not a number while the input is not one. */
	readonly value: ko.PureComputed<number>;
	/** What to enter, null when the amount belongs to the tier. */
	readonly error: ko.PureComputed<string | null>;

	private initial: {tier: Tier; frequency: Frequency; amount: number};

	/** @param amount for the tier and frequency that are selected now */
	constructor(private readonly tier: ko.Observable<Tier>, private readonly frequency: ko.Observable<Frequency> | ko.Observable<RecurringFrequency>, amount = lowestPrice(tier(), frequency())) {
		this.initial = {tier: tier(), frequency: frequency(), amount};
		this.input = ko.observable(String(amount));
		this.value = ko.pureComputed(() => this.input().trim() === '' ? NaN : Number(this.input()));
		this.error = ko.pureComputed(() => {
			const lowest = lowestPrice(tier(), frequency());
			const highest = highestPrice(tier(), frequency());
			return Number.isInteger(this.value()) && this.value() >= lowest && this.value() <= highest
				? null
				: `Enter a whole amount from ${formatPrice(lowest)} to ${formatPrice(highest)}.`;
		});

		const reset = (): void => {
			const {initial} = this;
			this.input(String(tier() === initial.tier && frequency() === initial.frequency ? initial.amount : lowestPrice(tier(), frequency())));
		};
		tier.subscribe(reset);
		frequency.subscribe(reset);
	}

	/** @param amount for the tier and frequency that have just been selected, and whenever they are selected again */
	startFrom(amount: number): void {
		this.initial = {tier: this.tier(), frequency: this.frequency(), amount};
		this.input(String(amount));
	}
}
