import ko from '@tko/build.reference';
import type {SponsorFormViewModel} from './SponsorFormViewModel';
import {formatPrice, Frequency, hasVatId, oneTimeAmount, Tier, tiers} from './sponsorPrices';
import {button, input, label as labelClass, link, panel} from './sponsorStyles';
import {when} from './tsx';

const frequencies: [Frequency, string][] = [['monthly', 'Monthly'], ['annual', 'Annual'], ['once', 'One-time']];

// The template of SponsorFormViewModel.
export function sponsorFormTemplate(vm: SponsorFormViewModel): JSX.Element {
	return (
		<section class="mt-20 text-gray-900" aria-labelledby="sponsor-form-heading">
			<div class="flex flex-wrap items-baseline justify-between gap-x-4">
				<h3 id="sponsor-form-heading" class="scroll-mt-24 text-xl font-bold tracking-tight sm:text-2xl focus:outline-none" ko-attr={{tabindex: '-1'}}>Sponsor PHPStan</h3>
				<a class={`text-sm text-gray-700 ${link}`} href="/sponsor/manage">Manage your sponsorship</a>
			</div>
			{when(vm.isPaid, () => (
				<div class="mt-6 rounded-md bg-green-50 p-4 text-green-800" role="status">
					<h4 class="text-lg font-medium">Thank you for sponsoring PHPStan!</h4>
				</div>
			))}
			{when(() => !vm.isPaid(), () => (
				<div>
					<ol class="flex flex-wrap gap-x-5 gap-y-1 my-5 text-sm text-gray-600">
						{['Tier', 'Billing details', 'Email', 'Payment'].map((label, index) => (
							<li ko-css={{'font-semibold text-gray-900 border-b-2 border-indigo-600': ko.pureComputed(() => vm.step() === index + 1)}} ko-attr={{'aria-current': ko.pureComputed(() => vm.step() === index + 1 ? 'step' : null)}}>{`${index + 1}. ${label}`}</li>
						))}
					</ol>
					{when(() => vm.step() === 1, () => tierStep(vm))}
					{when(() => vm.step() === 2, () => billingStep(vm))}
					{when(() => vm.step() === 3, () => emailStep(vm))}
					{when(() => vm.step() === 4, () => paymentStep(vm))}
				</div>
			))}
		</section>
	);
}

function tierStep(vm: SponsorFormViewModel): JSX.Element {
	return (
		<form ko-submit={() => vm.confirmTier()}>
			<div class="inline-flex rounded-lg border border-gray-300 bg-white p-1 mb-4" role="group" aria-label="Frequency">
				{frequencies.map(([frequency, label]) => (
					<button
						type="button"
						class="rounded-md px-3.5 py-1.5 text-sm font-medium"
						ko-css={{
							'bg-indigo-600 text-white': ko.pureComputed(() => vm.frequency() === frequency),
							'text-gray-600 hover:text-gray-900': ko.pureComputed(() => vm.frequency() !== frequency),
						}}
						ko-attr={{'aria-pressed': ko.pureComputed(() => String(vm.frequency() === frequency))}}
						ko-click={() => vm.selectFrequency(frequency)}
					>
						{label}
					</button>
				))}
			</div>
			{when(() => vm.frequency() !== 'once', () => (
				<div class="grid gap-3">{tiers.map((tier) => tierOption(vm, tier))}</div>
			))}
			{when(() => vm.frequency() === 'once', () => oneTimeOptions(vm))}
			{errorMessage(vm)}
			{when(() => vm.alreadySponsors(), () => <div class="mt-4 rounded-md bg-red-50 p-4 text-sm font-medium text-red-800" role="alert">You already have a sponsorship. <a class={link} href="/sponsor/manage">Manage it</a></div>)}
			<button type="submit" class={button}>Continue</button>
			<p class="mt-6 text-sm text-gray-600">Already paying for GitHub? Sponsor through <a class={link} href="https://github.com/sponsors/phpstan">GitHub Sponsors</a> instead.</p>
		</form>
	);
}

function tierOption(vm: SponsorFormViewModel, tier: Tier): JSX.Element {
	return option(
		() => vm.tier() === tier,
		() => vm.selectTier(tier),
		tier.name,
		ko.pureComputed(() => vm.frequency() === 'annual' ? `${formatPrice(tier.monthlyPrice * 12)} a year` : `${formatPrice(tier.monthlyPrice)} a month`),
		tier.reward,
	);
}

function oneTimeOptions(vm: SponsorFormViewModel): JSX.Element {
	return (
		<div class="grid gap-3">
			{option(() => !vm.isCustomAmount(), () => vm.isCustomAmount(false), 'One-time Sponsorship', formatPrice(oneTimeAmount), 'PHPStan helped you find a really tricky bug')}
			{option(vm.isCustomAmount, () => vm.isCustomAmount(true), 'Your Own Amount', '', '')}
			{when(vm.isCustomAmount, () => (
				<div>
					<label for="sponsor-amount" class={labelClass}>Amount in EUR</label>
					<input type="number" min="5" step="1" id="sponsor-amount" class={input} ko-textInput={vm.customAmount} />
				</div>
			))}
		</div>
	);
}

function option(isSelected: () => boolean, select: () => void, name: string, price: string | ko.Subscribable<string>, note: string): JSX.Element {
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

function billingStep(vm: SponsorFormViewModel): JSX.Element {
	return (
		<form ko-submit={() => vm.confirmBilling()}>
			<div class={panel}>
				<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
					{textField('sponsor-name', 'Name or company', vm.name, 'name', 'sm:col-span-2')}
					{textField('sponsor-email', 'Email', vm.email, 'email', 'sm:col-span-2', 'email')}
					{textField('sponsor-street', 'Street and number', vm.street, 'street-address', 'sm:col-span-2')}
					{textField('sponsor-city', 'City', vm.city, 'address-level2')}
					{textField('sponsor-postal-code', 'Postal code', vm.postalCode, 'postal-code')}
					<div>
						<label for="sponsor-country" class={labelClass}>Country</label>
						<select id="sponsor-country" autocomplete="country" class={input} ko-attr={{required: 'required'}} ko-value={vm.country}>
							<option value="">Choose a country</option>
							{vm.countries.map((country) => <option value={country.country_code}>{country.country_name}</option>)}
						</select>
					</div>
					{when(() => hasVatId(vm.country() ?? ''), () => (
						<div>
							<label for="sponsor-vat-id" class={labelClass}>VAT ID (optional)</label>
							<input type="text" id="sponsor-vat-id" class={input} ko-textInput={vm.vatId} aria-describedby="sponsor-vies" />
							<p id="sponsor-vies" class="mt-1 text-sm" role="status">{viesState(vm)}</p>
						</div>
					))}
				</div>
				{errorMessage(vm)}
				<button type="submit" class={button} ko-disable={vm.isBusy} ko-text={ko.pureComputed(() => vm.isWaitingForVies() ? 'Checking VAT ID…' : 'Continue')}></button>
			</div>
			{backButton(vm)}
		</form>
	);
}

function viesState(vm: SponsorFormViewModel): ko.PureComputed<JSX.Element | null> {
	return ko.pureComputed(() => {
		switch (vm.vies()) {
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
						<button type="button" class={link} ko-click={() => vm.checkVatId()}>Try Again</button>
					</span>
				);
			default:
				return null;
		}
	});
}

function emailStep(vm: SponsorFormViewModel): JSX.Element {
	return (
		<form ko-submit={() => void vm.confirmEmail()}>
			<div class={panel}>
				<p id="sponsor-code-sent" class="mb-4 break-words">We’ve sent an email to <strong ko-text={vm.email}></strong>. Enter the code from it.</p>
				<label for="sponsor-code" class={labelClass}>Code</label>
				<input type="text" id="sponsor-code" autocomplete="one-time-code" aria-describedby="sponsor-code-sent" class={input} ko-attr={{required: 'required', inputmode: 'numeric', maxlength: 6}} ko-textInput={vm.code} />
				{errorMessage(vm)}
				<button type="submit" class={button} ko-disable={vm.isBusy}>Continue</button>
			</div>
			<div class="flex gap-5">
				{backButton(vm)}
				<button type="button" class={`mt-3 text-sm text-gray-700 ${link}`} ko-disable={vm.isBusy} ko-click={() => void vm.sendCode()}>Send a New Code</button>
			</div>
		</form>
	);
}

function paymentStep(vm: SponsorFormViewModel): JSX.Element {
	const {net, vat, total, vatLabel} = vm.price();
	const frequency = vm.frequency();
	const period = {monthly: ' a month', annual: ' a year', once: ''}[frequency];

	return (
		<form ko-submit={() => void vm.pay()}>
			<div class={panel}>
				{when(() => !vm.isPaymentReady() && vm.error() === null, () => <div class="mx-auto w-8 h-8 my-6"><div class="spinner"></div></div>)}
				{/* Stripe.js injects the card fields */}
				<div id="sponsor-payment"></div>
				<dl class="mt-5 border-t border-gray-200 pt-4 text-sm">
					{summaryRow(frequency === 'once' ? 'One-time Sponsorship' : vm.tier().name, formatPrice(net))}
					{vatLabel === null ? null : summaryRow(vatLabel, formatPrice(vat))}
					<div class="mt-2 flex justify-between gap-4 border-t border-gray-200 pt-3 text-base font-semibold">
						<dt>Total</dt>
						<dd>{formatPrice(total) + period}</dd>
					</div>
				</dl>
				{errorMessage(vm)}
				<button type="submit" class={button} ko-enable={ko.pureComputed(() => vm.isPaymentReady() && !vm.isPaying())} ko-text={ko.pureComputed(() => vm.isPaying() ? 'Paying…' : `Pay ${formatPrice(total)}${period}`)}></button>
			</div>
			{backButton(vm)}
		</form>
	);
}

function summaryRow(label: string, amount: string): JSX.Element {
	return (
		<div class="flex justify-between gap-4 py-1">
			<dt class="text-gray-600">{label}</dt>
			<dd class="whitespace-nowrap">{amount}</dd>
		</div>
	);
}

function textField(id: string, label: string, value: ko.Observable<string>, autocomplete: string, className = '', type = 'text'): JSX.Element {
	return (
		<div class={className}>
			<label for={id} class={labelClass}>{label}</label>
			<input type={type} id={id} autocomplete={autocomplete} class={input} ko-attr={{required: 'required'}} ko-textInput={value} />
		</div>
	);
}

function errorMessage(vm: SponsorFormViewModel): ko.PureComputed<JSX.Element | null> {
	return when(() => vm.error() !== null, () => <div class="mt-4 rounded-md bg-red-50 p-4 text-sm font-medium text-red-800" role="alert" ko-text={vm.error}></div>);
}

function backButton(vm: SponsorFormViewModel): JSX.Element {
	return <button type="button" class={`mt-3 text-sm text-gray-700 ${link}`} ko-disable={ko.pureComputed(() => vm.isPaying() || vm.isBusy())} ko-click={() => vm.back()}>Back</button>;
}
