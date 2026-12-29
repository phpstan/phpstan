import ko from '@tko/build.reference';
import type {BillingFields} from './BillingFields';
import type {PlanAmount} from './PlanAmount';
import type {SponsorListing} from './SponsorListing';
import {logoUrl} from './sponsorApi';
import {formatPrice, Frequency, hasVatId, highestPrice, includesLogo, lowestPrice, Tier, tiers} from './sponsorPrices';
import {input, label as labelClass, link, panel, smallButton} from './sponsorStyles';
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

export function billingFields(fields: BillingFields, withEmail: boolean): JSX.Element {
	return (
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
			{textField('sponsor-name', 'Name or company', fields.name, 'name', 'sm:col-span-2')}
			{withEmail ? textField('sponsor-email', 'Email', fields.email, 'email', 'sm:col-span-2', 'email') : null}
			{textField('sponsor-street', 'Street and number', fields.street, 'street-address', 'sm:col-span-2')}
			{textField('sponsor-city', 'City', fields.city, 'address-level2')}
			{textField('sponsor-postal-code', 'Postal code', fields.postalCode, 'postal-code')}
			<div>
				<label for="sponsor-country" class={labelClass}>Country</label>
				<select id="sponsor-country" autocomplete="country" class={input} ko-attr={{required: 'required'}} ko-value={fields.country}>
					<option value="">Choose a country</option>
					{fields.countries.map((country) => <option value={country.country_code}>{country.country_name}</option>)}
				</select>
			</div>
			{when(() => hasVatId(fields.country() ?? ''), () => (
				<div>
					<label for="sponsor-vat-id" class={labelClass}>VAT ID (optional)</label>
					<input type="text" id="sponsor-vat-id" class={input} ko-textInput={fields.vatId} aria-describedby="sponsor-vies" />
					<p id="sponsor-vies" class="mt-1 text-sm" role="status">{viesState(fields)}</p>
				</div>
			))}
		</div>
	);
}

function viesState(fields: BillingFields): ko.PureComputed<JSX.Element | null> {
	return ko.pureComputed(() => {
		switch (fields.vies()) {
			case 'checking':
				return <span class="text-gray-600">Checking…</span>;
			case 'registered':
				return <span class="text-green-700">Valid. Reverse charge, 0 % VAT.</span>;
			case 'not-registered':
				return <span class="text-red-700">Not registered in VIES. 21 % VAT.</span>;
			case 'unavailable':
				return (
					<span class="text-red-700">
						{'VIES isn’t responding. 21 % VAT. '}
						<button type="button" class={link} ko-click={() => fields.checkVatId()}>Try Again</button>
					</span>
				);
			default:
				return null;
		}
	});
}

export function listingPanels(listing: SponsorListing): JSX.Element {
	return (
		<div class="grid gap-4">
			<form class={panel} ko-submit={() => void listing.save()}>
				<h3 class="text-lg font-semibold">Your name in <a class={link} href="https://github.com/phpstan/phpstan/blob/HEAD/BACKERS.md">BACKERS.md</a></h3>
				<div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
					<div>
						<label for="sponsor-listing-name" class={labelClass}>Name</label>
						<input type="text" id="sponsor-listing-name" class={input} ko-attr={{required: 'required', maxlength: 100}} ko-textInput={listing.name} />
					</div>
					<div>
						<label for="sponsor-listing-url" class={labelClass}>Link (optional)</label>
						<input type="text" id="sponsor-listing-url" autocomplete="url" class={input} ko-attr={{inputmode: 'url', maxlength: 500}} ko-textInput={listing.url} />
					</div>
				</div>
				{alert(listing.error)}
				{when(() => listing.message() !== null, () => <p class="mt-4 text-sm text-green-700" role="status" ko-text={listing.message}></p>)}
				<div class="mt-4 flex gap-2">
					<button type="submit" class={smallButton} ko-disable={listing.isBusy} ko-text={ko.pureComputed(() => listing.isListed() ? 'Save' : 'Add My Name')}></button>
					{when(listing.isListed, () => <button type="button" class={smallButton} ko-disable={listing.isBusy} ko-click={() => void listing.remove()}>Remove</button>)}
				</div>
			</form>
			{includesLogo(listing.tier) ? logoPanel(listing) : null}
		</div>
	);
}

function logoPanel(listing: SponsorListing): JSX.Element {
	return (
		<form class={panel} ko-submit={(form) => void listing.sendLogo(form)}>
			<h3 class="text-lg font-semibold">Your logo</h3>
			{when(() => listing.logoSentAt() !== null, () => (
				<div>
					<p class="mt-1 text-sm text-green-700" role="status">{`Received on ${formatDay(listing.logoSentAt()!)}. We’ll add it to the README and the homepage.`}</p>
					{/* white in both themes, as on the homepage */}
					<div class="mt-4 flex justify-center rounded-md border border-gray-300 bg-[#fff] p-4">
						<img class="h-24 max-w-full object-contain" src={logoUrl(listing.logoSentAt()!)} alt="Your logo" />
					</div>
				</div>
			))}
			<label for="sponsor-logo" class={`mt-4 ${labelClass}`}>SVG or PNG, up to 2 MB</label>
			<input type="file" id="sponsor-logo" class="block w-full text-sm text-gray-700 file:mr-3 file:rounded-md file:border file:border-solid file:border-gray-300 file:bg-white file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-50" ko-attr={{required: 'required', accept: '.svg,.png,image/svg+xml,image/png'}} />
			{alert(listing.logoError)}
			<button type="submit" class={`mt-4 ${smallButton}`} ko-disable={listing.isBusy} ko-text={ko.pureComputed(() => listing.logoSentAt() === null ? 'Send Logo' : 'Replace Logo')}></button>
		</form>
	);
}

export function alert(error: ko.Observable<string | null>): ko.PureComputed<JSX.Element | null> {
	return when(() => error() !== null, () => <div class="mt-4 rounded-md bg-red-50 p-4 text-sm font-medium text-red-800" role="alert" ko-text={error}></div>);
}

/** @param time with or without the time of the day; a day is the same everywhere */
export function formatDay(time: string): string {
	return new Date(time).toLocaleDateString('en-GB', {day: 'numeric', month: 'long', year: 'numeric', timeZone: time.includes('T') ? undefined : 'UTC'});
}

function textField(id: string, label: string, value: ko.Observable<string>, autocomplete: string, className = '', type = 'text'): JSX.Element {
	return (
		<div class={className}>
			<label for={id} class={labelClass}>{label}</label>
			<input type={type} id={id} autocomplete={autocomplete} class={input} ko-attr={{required: 'required'}} ko-textInput={value} />
		</div>
	);
}
