import ko from '@tko/build.reference';
import type {SponsorFormViewModel} from './SponsorFormViewModel';
import {billingFields, choiceButtons, frequencyButtons, option, summaryRow, tierOptions} from './sponsorComponents';
import {formatPrice, oneTimeAmount} from './sponsorPrices';
import {button, input, label as labelClass, link, panel} from './sponsorStyles';
import {when} from './tsx';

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
					{when(() => vm.method() === 'sepa-debit', () => <p class="mt-1 text-sm">Your payment can take up to two weeks to arrive. We’ll then email the invoice to <span ko-text={vm.billing.email}></span>.</p>)}
					{when(() => vm.method() === 'bank-transfer', () => <p class="mt-1 text-sm">Your sponsorship is active. We’ve sent the proforma invoice to <span ko-text={vm.billing.email}></span>.</p>)}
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
			{frequencyButtons(['monthly', 'annual', 'once'], vm.frequency)}
			{when(() => vm.frequency() !== 'once', () => tierOptions(vm.tier, vm.frequency, vm.amount))}
			{when(() => vm.frequency() === 'once', () => oneTimeOptions(vm))}
			{errorMessage(vm)}
			{when(() => vm.alreadySponsors(), () => <div class="mt-4 rounded-md bg-red-50 p-4 text-sm font-medium text-red-800" role="alert">You already have a sponsorship. <a class={link} href="/sponsor/manage">Manage it</a></div>)}
			<button type="submit" class={button}>Continue</button>
			<p class="mt-6 text-sm text-gray-600">Already paying for GitHub? Sponsor through <a class={link} href="https://github.com/sponsors/phpstan">GitHub Sponsors</a> instead.</p>
		</form>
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

function billingStep(vm: SponsorFormViewModel): JSX.Element {
	return (
		<form ko-submit={() => vm.confirmBilling()}>
			<div class={panel}>
				{billingFields(vm.billing, true)}
				{errorMessage(vm)}
				<button type="submit" class={button} ko-disable={vm.isBusy} ko-text={ko.pureComputed(() => vm.billing.isWaitingForVies() ? 'Checking VAT ID…' : 'Continue')}></button>
			</div>
			{backButton(vm)}
		</form>
	);
}

function emailStep(vm: SponsorFormViewModel): JSX.Element {
	return (
		<form ko-submit={() => void vm.confirmEmail()}>
			<div class={panel}>
				<p id="sponsor-code-sent" class="mb-4 break-words">We’ve sent an email to <strong ko-text={vm.billing.email}></strong>. Enter the code from it.</p>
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
	const methods = vm.paymentMethods();

	return (
		<form ko-submit={() => void vm.pay()}>
			<div class={panel}>
				{methods.length > 1 ? choiceButtons('Payment method', methods, {card: 'Card', 'sepa-debit': 'SEPA Direct Debit', 'bank-transfer': 'Bank transfer'}, vm.method) : null}
				{when(() => vm.method() !== 'bank-transfer' && !vm.isPaymentReady() && vm.error() === null, () => <div class="mx-auto w-8 h-8 my-6"><div class="spinner"></div></div>)}
				{/* Stripe.js injects its fields */}
				<div id="sponsor-payment" ko-visible={ko.pureComputed(() => vm.method() !== 'bank-transfer')}></div>
				{when(() => vm.method() === 'bank-transfer', () => <p class="text-sm text-gray-700">We’ll email a proforma invoice to <span ko-text={vm.billing.email}></span>. It’s due in 14 days.</p>)}
				<dl class="mt-5 border-t border-gray-200 pt-4 text-sm">
					{summaryRow(frequency === 'once' ? 'One-time Sponsorship' : vm.tier().name, formatPrice(net))}
					{vatLabel === null ? null : summaryRow(vatLabel, formatPrice(vat))}
					<div class="mt-2 flex justify-between gap-4 border-t border-gray-200 pt-3 text-base font-semibold">
						<dt>Total</dt>
						<dd>{formatPrice(total) + period}</dd>
					</div>
				</dl>
				{errorMessage(vm)}
				<button type="submit" class={button} ko-enable={ko.pureComputed(() => (vm.method() === 'bank-transfer' || vm.isPaymentReady()) && !vm.isPaying())} ko-text={ko.pureComputed(() => payLabel(vm, `Pay ${formatPrice(total)}${period}`))}></button>
			</div>
			{backButton(vm)}
		</form>
	);
}

function payLabel(vm: SponsorFormViewModel, payNow: string): string {
	if (vm.method() === 'bank-transfer') {
		return vm.isPaying() ? 'Starting…' : 'Start Sponsorship';
	}

	return vm.isPaying() ? 'Paying…' : payNow;
}

function errorMessage(vm: SponsorFormViewModel): ko.PureComputed<JSX.Element | null> {
	return when(() => vm.error() !== null, () => <div class="mt-4 rounded-md bg-red-50 p-4 text-sm font-medium text-red-800" role="alert" ko-text={vm.error}></div>);
}

function backButton(vm: SponsorFormViewModel): JSX.Element {
	return <button type="button" class={`mt-3 text-sm text-gray-700 ${link}`} ko-disable={ko.pureComputed(() => vm.isPaying() || vm.isBusy())} ko-click={() => vm.back()}>Back</button>;
}
