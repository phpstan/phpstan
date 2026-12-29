import ko from '@tko/build.reference';
import type {BillingFields} from './BillingFields';
import type {PlanAmount} from './PlanAmount';
import type {SponsorListing} from './SponsorListing';
import {logoUrl} from './sponsorApi';
import {formatPrice, Frequency, hasVatId, includesLogo, lowestPrice, Tier} from './sponsorPrices';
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

/** The price of the selected tier can be changed. */
export function tierOptions(amount: PlanAmount): JSX.Element {
	return (
		<div class="grid gap-3">
			{amount.offered.map((tier) => (
				<div>
					{when(() => amount.tier() !== tier, () => (
						<button type="button" class="block w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-left hover:border-gray-400" ko-click={() => chooseTier(amount, tier)}>
							<span class="flex items-baseline justify-between gap-4">
								<span class="font-semibold">{tier.name}</span>
								<span class="font-bold whitespace-nowrap" ko-text={ko.pureComputed(() => `${formatPrice(lowestPrice(tier, amount.frequency()))} ${period(amount)}`)}></span>
							</span>
							<span class="mt-1 block text-sm text-gray-600">{tier.reward}</span>
						</button>
					))}
					{when(() => amount.tier() === tier, () => selectedOption(amount, tier.name, tier.reward))}
				</div>
			))}
		</div>
	);
}

export function selectedOption(amount: PlanAmount, name: string, note: string): JSX.Element {
	return (
		<div id="sponsor-selected-option" role="group" aria-label={name} class="rounded-lg border border-indigo-600 bg-white px-4 py-3 ring-1 ring-indigo-600 focus:outline-none" ko-attr={{tabindex: '-1', 'aria-current': 'true'}}>
			{when(() => !amount.isEditable(), () => (
				<div class="flex items-baseline justify-between gap-4">
					<span class="font-semibold">{name}</span>
					<button type="button" class="group flex items-baseline gap-1.5 rounded-sm font-bold whitespace-nowrap" title="Change amount" ko-click={() => editAmount(amount)}>
						<svg class="size-4 self-center text-gray-500 group-hover:text-indigo-700" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
							<path d="m2.695 14.762-1.262 3.155a.5.5 0 0 0 .65.65l3.155-1.262a4 4 0 0 0 1.343-.886L17.5 5.501a2.121 2.121 0 0 0-3-3L3.58 13.419a4 4 0 0 0-.885 1.343Z" />
						</svg>
						<span class="sr-only">Change amount:</span>
						<span ko-text={ko.pureComputed(() => `${formatPrice(amount.value())} ${period(amount)}`)}></span>
					</button>
				</div>
			))}
			{when(amount.isEditable, () => (
				<div class="flex flex-col justify-between gap-x-4 gap-y-2 sm:flex-row sm:items-center">
					<span class="font-semibold">{name}</span>
					{amountField(amount)}
				</div>
			))}
			<p class="mt-1 text-sm text-gray-600">{note}</p>
			{when(() => amount.fittingTier() !== undefined, () => {
				const tier = amount.fittingTier()!;
				return <button type="button" class={`mt-2 text-sm font-medium text-indigo-700 ${link}`} ko-click={() => chooseTier(amount, tier, amount.value())}>{`Switch to ${tier.name}`}</button>;
			})}
		</div>
	);
}

function amountField(amount: PlanAmount): JSX.Element {
	return (
		<div class="flex flex-wrap items-center gap-x-3 gap-y-1 sm:flex-row-reverse">
			<div class="flex items-center gap-2">
				<span class="relative block w-28">
					<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-gray-600" aria-hidden="true">€</span>
					<input
						type="text"
						id="sponsor-amount"
						autocomplete="off"
						aria-label="Amount in EUR"
						aria-describedby="sponsor-amount-range"
						class="block w-full rounded-md py-1.5 pl-7 font-bold shadow-sm"
						ko-css={{
							'border-gray-300 focus:border-indigo-500 focus:ring-indigo-500': amount.isValid,
							'border-red-600 focus:border-red-600 focus:ring-red-600': ko.pureComputed(() => !amount.isValid()),
						}}
						ko-attr={{inputmode: 'numeric', 'aria-invalid': ko.pureComputed(() => String(!amount.isValid()))}}
						ko-textInput={amount.input}
					/>
				</span>
				{when(() => amount.frequency() !== 'once', () => <span class="text-sm whitespace-nowrap text-gray-700" ko-text={ko.pureComputed(() => period(amount))}></span>)}
			</div>
			<span
				id="sponsor-amount-range"
				class="text-sm whitespace-nowrap"
				ko-css={{'text-gray-600': amount.isValid, 'font-medium text-red-700': ko.pureComputed(() => !amount.isValid())}}
				ko-text={amount.range}
			>
			</span>
		</div>
	);
}

/** The field takes over the focus of the clicked button. */
function editAmount(amount: PlanAmount): void {
	amount.edit();
	// now and not in a timeout, in which iOS would not open the keyboard
	ko.tasks.runEarly();
	const field = document.getElementById('sponsor-amount');
	if (field instanceof HTMLInputElement) {
		field.focus();
		field.select();
	}
}

/** The clicked button is replaced by the selected option, which takes over its focus. */
function chooseTier(amount: PlanAmount, tier: Tier, euros?: number): void {
	amount.choose(tier, euros);
	setTimeout(() => document.getElementById('sponsor-selected-option')?.focus({preventScroll: true}));
}

function period(amount: PlanAmount): string {
	return amount.frequency() === 'annual' ? 'a year' : 'a month';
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
