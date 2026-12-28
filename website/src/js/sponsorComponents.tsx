import ko from '@tko/build.reference';
import type {PlanAmount} from './PlanAmount';
import {formatPrice, Frequency, highestPrice, lowestPrice, Tier, tiers} from './sponsorPrices';
import {input, label as labelClass} from './sponsorStyles';
import {when} from './tsx';

// Parts shared by the form on /sponsor and by /sponsor/manage.

const frequencyNames: Record<Frequency, string> = {monthly: 'Monthly', annual: 'Annual', once: 'One-time'};

export function frequencyButtons<T extends Frequency>(frequencies: T[], selected: ko.Observable<T>): JSX.Element {
	return choiceButtons('Frequency', frequencies, frequencyNames, selected);
}

export function choiceButtons<T extends string>(label: string, values: T[], names: Record<T, string>, selected: ko.Observable<T>): JSX.Element {
	return (
		<div class="inline-flex rounded-lg border border-gray-300 bg-white p-1 mb-4" role="group" aria-label={label}>
			{values.map((value) => (
				<button
					type="button"
					class="rounded-md px-3.5 py-1.5 text-sm font-medium"
					ko-css={{
						'bg-indigo-600 text-white': ko.pureComputed(() => selected() === value),
						'text-gray-600 hover:text-gray-900': ko.pureComputed(() => selected() !== value),
					}}
					ko-attr={{'aria-pressed': ko.pureComputed(() => String(selected() === value))}}
					ko-click={() => selected(value)}
				>
					{names[value]}
				</button>
			))}
		</div>
	);
}

export function tierOptions(selected: ko.Observable<Tier>, frequency: () => Frequency, amount: PlanAmount, offered: Tier[] = tiers): JSX.Element {
	const period = (): string => frequency() === 'annual' ? 'a year' : 'a month';
	return (
		<div class="grid gap-3">
			{offered.map((tier) => (
				<div>
					{option(
						() => selected() === tier,
						() => selected(tier),
						tier.name,
						ko.pureComputed(() => `${formatPrice(lowestPrice(tier, frequency()))} ${period()}`),
						tier.reward,
					)}
					{when(() => selected() === tier, () => (
						<div class="mt-3 px-4">
							<label for="sponsor-plan-amount" class={labelClass} ko-text={ko.pureComputed(() => `Amount in EUR ${period()}`)}></label>
							<input
								type="number"
								step="1"
								id="sponsor-plan-amount"
								class={input}
								ko-attr={{min: ko.pureComputed(() => lowestPrice(tier, frequency())), max: ko.pureComputed(() => highestPrice(tier, frequency()))}}
								ko-textInput={amount.input}
							/>
						</div>
					))}
				</div>
			))}
		</div>
	);
}

export function option(isSelected: () => boolean, select: () => void, name: string, price: string | ko.Subscribable<string>, note: string): JSX.Element {
	return (
		<button
			type="button"
			class="w-full rounded-lg border bg-white px-4 py-3 text-left"
			ko-css={{
				'border-indigo-600 ring-1 ring-indigo-600': ko.pureComputed(isSelected),
				'border-gray-300 hover:border-gray-400': ko.pureComputed(() => !isSelected()),
			}}
			ko-attr={{'aria-pressed': ko.pureComputed(() => String(isSelected()))}}
			ko-click={select}
		>
			<span class="flex items-baseline justify-between gap-4">
				<span class="font-semibold">{name}</span>
				<span class="font-bold whitespace-nowrap" ko-text={price}></span>
			</span>
			{note === '' ? null : <span class="mt-1 block text-sm text-gray-600">{note}</span>}
		</button>
	);
}

export function summaryRow(label: string, amount: string): JSX.Element {
	return (
		<div class="flex justify-between gap-4 py-1">
			<dt class="text-gray-600">{label}</dt>
			<dd class="whitespace-nowrap">{amount}</dd>
		</div>
	);
}
