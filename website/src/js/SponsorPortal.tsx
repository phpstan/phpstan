import ko from '@tko/build.reference';
import type {BillingFields} from './BillingFields';
import type {PaymentMethodChange} from './PaymentMethodChange';
import countries from './data/countries.json';
import type {SponsorPortalViewModel, Tab} from './SponsorPortalViewModel';
import {invoicePdfUrl} from './sponsorApi';
import type {AccountResponse, BillingDetails, PaymentMethodResponse, ChangePricesResponse, Frequency, InvoiceResponse, Plan, Price, SponsorshipResponse} from './sponsorApiTypes';
import {billingFields, frequencyButtons, summaryRow, tierOptions} from './sponsorComponents';
import {formatPrice, tiers, transferPays} from './sponsorPrices';
import type {SponsorshipChange} from './SponsorshipChange';
import {button, dangerButton, input, label, link, panel, smallButton} from './sponsorStyles';
import {when} from './tsx';

// The names of Stripe's brands.
const cardBrands: Record<string, string> = {
	amex: 'American Express',
	diners: 'Diners Club',
	discover: 'Discover',
	jcb: 'JCB',
	mastercard: 'Mastercard',
	unionpay: 'UnionPay',
	visa: 'Visa',
};

// The template of SponsorPortalViewModel.
export function sponsorPortalTemplate(vm: SponsorPortalViewModel): JSX.Element {
	return (
		<section class="text-gray-900">
			<div class="mb-5 flex flex-wrap items-baseline justify-between gap-x-4">
				<h2 class="text-xl font-bold tracking-tight sm:text-2xl" ko-text={ko.pureComputed(() => vm.state() === 'signed-in' ? 'Your sponsorship' : 'Manage your sponsorship')}></h2>
				{when(() => vm.state() === 'signed-in', () => <button type="button" class={`text-sm text-gray-700 ${link}`} ko-click={() => void vm.signOut()}>Sign Out</button>)}
			</div>
			{when(() => vm.state() === 'signed-in', () => tabs(vm))}
			{when(() => vm.error() !== null, () => <div class="mb-4 rounded-md bg-red-50 p-4 text-sm font-medium text-red-800" role="alert" ko-text={vm.error}></div>)}
			{when(() => vm.message() !== null, () => <div class="mb-4 rounded-md bg-green-50 p-4 text-green-800" role="status" ko-text={vm.message}></div>)}
			{when(() => vm.state() === 'loading', () => <div class="mx-auto w-12 h-12 my-12"><div class="spinner"></div></div>)}
			{when(() => vm.state() === 'signed-out', () => signInForm(vm))}
			{when(() => vm.state() === 'link-sent', () => <div class="rounded-md bg-green-50 p-4 text-green-800" role="status">Check your email for a sign-in link.</div>)}
			{when(() => vm.state() === 'signed-in' && vm.tab() === 'sponsorship' && vm.change() === null && !vm.isCancelling(), () => sponsorshipPanel(vm, vm.sponsorship()))}
			{when(() => vm.change() !== null, () => changePanel(vm, vm.change()!))}
			{when(() => vm.isCancelling() && vm.sponsorship() !== null, () => cancelPanel(vm, vm.sponsorship()!))}
			{when(() => vm.account() !== null && vm.tab() === 'billing' && !vm.isEditing(), () => billingPanels(vm, vm.account()!))}
			{when(() => vm.billing() !== null, () => billingForm(vm, vm.billing()!))}
			{when(() => vm.newEmail() !== null, () => emailForm(vm, vm.newEmail()!))}
			{when(() => vm.paymentMethod() !== null, () => paymentMethodForm(vm, vm.paymentMethod()!))}
			{when(() => vm.account() !== null && vm.tab() === 'invoices', () => invoiceTable(vm.account()!.invoices))}
		</section>
	);
}

function tabs(vm: SponsorPortalViewModel): JSX.Element {
	const labels: [Tab, string][] = [['sponsorship', 'Sponsorship'], ['billing', 'Billing']];
	if (vm.account()!.invoices.length > 0) {
		labels.push(['invoices', 'Invoices']);
	}

	return (
		<nav class="mb-5 flex gap-x-5 text-sm text-gray-600" aria-label="Sections">
			{labels.map(([tab, label]) => (
				<button
					type="button"
					ko-css={{'font-semibold text-gray-900 border-b-2 border-indigo-600': ko.pureComputed(() => vm.tab() === tab), 'hover:text-gray-900': ko.pureComputed(() => vm.tab() !== tab)}}
					ko-attr={{'aria-current': ko.pureComputed(() => vm.tab() === tab ? 'page' : null)}}
					ko-click={() => vm.show(tab)}
				>
					{label}
				</button>
			))}
		</nav>
	);
}

function signInForm(vm: SponsorPortalViewModel): JSX.Element {
	return (
		<form class={panel} ko-submit={() => void vm.sendLink()}>
			<label for="sponsor-sign-in-email" class={label}>Email</label>
			<input type="email" id="sponsor-sign-in-email" autocomplete="email" class={input} ko-attr={{required: 'required'}} ko-textInput={vm.email} />
			<button type="submit" class={button} ko-disable={vm.isBusy}>Email Me a Sign-in Link</button>
		</form>
	);
}

function sponsorshipPanel(vm: SponsorPortalViewModel, sponsorship: SponsorshipResponse | null): JSX.Element {
	if (sponsorship === null) {
		return (
			<div class={panel}>
				<p>You don’t have an active sponsorship.</p>
				<a class={`${button} block text-center`} href="/sponsor#sponsor-form">Sponsor PHPStan</a>
			</div>
		);
	}

	const plan = sponsorship.plan!;
	if (sponsorship.isDebitSent) {
		const requested = sponsorship.requestedPlan;
		return (
			<div class={panel}>
				<p class="text-lg font-semibold">{tierName(plan)}</p>
				<p class="mt-1 text-sm text-gray-600">{`${cents(sponsorship.netPrice)} ${per(plan.frequency)}`}</p>
				{requested === null ? null : <p class="mt-1 text-sm text-gray-600">{`Changes to ${tierName(requested)}, ${cents(requested.price)} ${per(requested.frequency)}, once your payment arrives`}</p>}
				<p class="mt-1 text-sm font-medium text-gray-900">Payment pending. It can take up to two weeks.</p>
			</div>
		);
	}

	const day = formatDay(sponsorship.paidUntil!);
	const next = sponsorship.scheduledPlan;
	const isTransfer = sponsorship.collection === 'bank-transfer';
	return (
		<div class={panel}>
			<p class="text-lg font-semibold">{tierName(plan)}</p>
			<p class="mt-1 text-sm text-gray-600">{`${cents(sponsorship.netPrice)} ${per(plan.frequency)}`}</p>
			<p class="mt-1 text-sm text-gray-600">
				{next === null
					? `${{overdue: isTransfer ? 'Renews on' : 'Payment due since', cancelled: 'Ends on'}[sponsorship.status as string] ?? 'Renews on'} ${day}`
					: `Changes to ${tierName(next)}, ${cents(next.price)} ${per(next.frequency)}, on ${day}`}
			</p>
			{isTransfer && sponsorship.status === 'overdue' ? <p class="mt-1 text-sm font-medium text-red-700">Payment overdue</p> : null}
			<div class="mt-4 flex flex-wrap gap-2">
				{!isTransfer && sponsorship.status === 'overdue' ? <button type="button" class={smallButton} ko-click={() => vm.editPaymentMethod()}>Pay</button> : null}
				{sponsorship.status === 'active' ? <button type="button" class={smallButton} ko-click={() => vm.startChange(sponsorship)}>Change</button> : null}
				{next === null ? null : <button type="button" class={smallButton} ko-disable={vm.isBusy} ko-click={() => void vm.dropScheduledChange()}>Undo Change</button>}
				{sponsorship.status === 'cancelled'
					? <button type="button" class={smallButton} ko-disable={vm.isBusy} ko-click={() => void vm.resume()}>Resume</button>
					: <button type="button" class={smallButton} ko-click={() => vm.startCancelling()}>Cancel</button>}
			</div>
		</div>
	);
}

function cancelPanel(vm: SponsorPortalViewModel, sponsorship: SponsorshipResponse): JSX.Element {
	// a renewal that Stripe has not collected is not waited for
	const endsToday = sponsorship.collection === 'stripe' && new Date(sponsorship.paidUntil!) <= new Date();
	return (
		<div class={panel}>
			<h3 class="text-lg font-semibold">Cancel sponsorship?</h3>
			<p class="mt-1 text-sm text-gray-600">{endsToday ? 'It ends today.' : `It ends on ${formatDay(sponsorship.paidUntil!)}.${sponsorship.collection === 'bank-transfer' ? ' If you haven’t paid for it yet, it ends today.' : ''}`}</p>
			<button type="button" class={dangerButton} ko-disable={vm.isBusy} ko-click={() => void vm.cancel()}>Cancel Sponsorship</button>
			<button type="button" class={`mt-3 text-sm text-gray-700 ${link}`} ko-disable={vm.isBusy} ko-click={() => vm.isCancelling(false)}>Close</button>
		</div>
	);
}

function billingPanels(vm: SponsorPortalViewModel, {billing, paymentMethod}: AccountResponse): JSX.Element {
	const sponsorship = vm.sponsorship();
	return (
		<div class="grid gap-4">
			{sponsorship?.collection === 'stripe' ? paymentMethodPanel(vm, paymentMethod) : null}
			{billingPanel(vm, billing)}
			<div class={panel}>
				<h3 class="text-lg font-semibold">Email</h3>
				<p class="mt-1 text-sm text-gray-600 break-words">{billing.email}</p>
				<button type="button" class={`mt-4 ${smallButton}`} aria-label="Change email" ko-click={() => vm.editEmail()}>Change</button>
			</div>
		</div>
	);
}

function methodName({type, lastFour, brand, expiryMonth, expiryYear}: PaymentMethodResponse): string {
	return type === 'sepa-debit'
		? `SEPA Direct Debit, IBAN ending ${lastFour}`
		: `${cardBrands[brand ?? ''] ?? 'Card'} ending ${lastFour}, expires ${String(expiryMonth).padStart(2, '0')}/${expiryYear}`;
}

function paymentMethodPanel(vm: SponsorPortalViewModel, method: PaymentMethodResponse | null): JSX.Element {
	return (
		<div class={panel}>
			<h3 class="text-lg font-semibold">Payment method</h3>
			{method === null ? null : <p class="mt-1 text-sm text-gray-600">{methodName(method)}</p>}
			<button type="button" class={`mt-4 ${smallButton}`} aria-label="Change payment method" ko-click={() => vm.editPaymentMethod()}>Change</button>
		</div>
	);
}

function emailForm(vm: SponsorPortalViewModel, email: ko.Observable<string>): JSX.Element {
	return (
		<form class={panel} ko-submit={() => void vm.sendEmailLink(email())}>
			<h3 class="mb-4 text-lg font-semibold">Change email</h3>
			<label for="sponsor-new-email" class={label}>New email</label>
			<input type="email" id="sponsor-new-email" autocomplete="email" class={input} ko-attr={{required: 'required'}} ko-textInput={email} />
			<button type="submit" class={button} ko-disable={vm.isBusy}>Send Confirmation Link</button>
			<button type="button" class={`mt-3 text-sm text-gray-700 ${link}`} ko-disable={vm.isBusy} ko-click={() => vm.newEmail(null)}>Close</button>
		</form>
	);
}

function paymentMethodForm(vm: SponsorPortalViewModel, change: PaymentMethodChange): JSX.Element {
	return (
		<form class={panel} ko-submit={() => void change.submit()}>
			<h3 class="mb-4 text-lg font-semibold" ko-text={ko.pureComputed(() => change.due() === null ? 'Change payment method' : 'Pay for your sponsorship')}></h3>
			{when(() => !change.isReady() && change.error() === null, () => <div class="mx-auto w-8 h-8 my-6"><div class="spinner"></div></div>)}
			{/* Stripe.js injects its fields */}
			<div id="sponsor-payment"></div>
			{errorMessage(change.error)}
			<button
				type="submit"
				class={button}
				ko-enable={ko.pureComputed(() => change.isReady() && !change.isBusy())}
				ko-text={ko.pureComputed(() => change.due() === null ? 'Save' : `Pay ${cents(change.due()!)}`)}
			>
			</button>
			<button type="button" class={`mt-3 text-sm text-gray-700 ${link}`} ko-disable={change.isBusy} ko-click={() => vm.paymentMethod(null)}>Close</button>
		</form>
	);
}

function billingPanel(vm: SponsorPortalViewModel, billing: BillingDetails): JSX.Element {
	const country = countries.find(({country_code: code}) => code === billing.country)?.country_name ?? billing.country;
	const lines = [billing.name, billing.street, `${billing.postalCode} ${billing.city}`, country, ...(billing.vatId === null ? [] : [`VAT ID ${billing.vatId}`])];
	return (
		<div class={panel}>
			<h3 class="text-lg font-semibold">Billing details</h3>
			{lines.map((line) => <p class="mt-1 text-sm text-gray-600 break-words">{line}</p>)}
			<button type="button" class={`mt-4 ${smallButton}`} aria-label="Change billing details" ko-click={() => vm.editBilling()}>Change</button>
		</div>
	);
}

function billingForm(vm: SponsorPortalViewModel, fields: BillingFields): JSX.Element {
	return (
		<form class={panel} ko-submit={() => vm.saveBilling(fields)}>
			<h3 class="mb-4 text-lg font-semibold">Billing details</h3>
			{billingFields(fields, false)}
			<button type="submit" class={button} ko-disable={vm.isBusy} ko-text={ko.pureComputed(() => fields.isWaitingForVies() ? 'Checking VAT ID…' : 'Save')}></button>
			<button type="button" class={`mt-3 text-sm text-gray-700 ${link}`} ko-disable={vm.isBusy} ko-click={() => vm.billing(null)}>Close</button>
		</form>
	);
}

function invoiceTable(invoices: InvoiceResponse[]): JSX.Element {
	return (
		<div class={panel}>
			<table class="w-full text-sm">
				<thead class="sr-only">
					<tr><th>Paid on</th><th>Number</th><th>Total</th><th>File</th></tr>
				</thead>
				<tbody class="divide-y divide-gray-200">
					{invoices.map(({id, number, paidOn, total, hasPdf, isCreditNote}) => (
						<tr>
							<td class="py-2 pr-3">{formatDay(paidOn)}</td>
							<td class="py-2 pr-3">{number}{isCreditNote ? <span class="block text-gray-600">Credit note</span> : null}</td>
							<td class="py-2 pr-3 text-right">{cents(total)}</td>
							<td class="py-2 text-right">{hasPdf ? <a class={link} href={invoicePdfUrl(id)} aria-label={`Download ${isCreditNote ? 'credit note' : 'invoice'} ${number}`}>PDF</a> : null}</td>
						</tr>
					))}
				</tbody>
			</table>
		</div>
	);
}

function changePanel(vm: SponsorPortalViewModel, change: SponsorshipChange): JSX.Element {
	return (
		<div>
			<h3 class="mb-4 text-lg font-semibold">Change sponsorship</h3>
			{when(() => !change.needsCard(), () => (
				<div>
					{change.isAnnualOnly ? null : frequencyButtons(['monthly', 'annual'], change.frequency)}
					{tierOptions(change.tier, change.frequency, change.amount, change.isTransfer ? tiers.filter(transferPays) : tiers)}
				</div>
			))}
			{when(() => !change.isCurrentPlan() && change.prices() === null && change.error() === null, () => <div class="mx-auto w-8 h-8 my-6"><div class="spinner"></div></div>)}
			{when(() => change.prices() !== null, () => changeSummary(change, change.prices()!))}
			{when(() => change.prices() === null, () => <div>{errorMessage(change.error)}</div>)}
			<button type="button" class={`mt-3 text-sm text-gray-700 ${link}`} ko-disable={change.isBusy} ko-click={() => vm.change(null)}>Close</button>
		</div>
	);
}

function changeSummary(change: SponsorshipChange, {now, renewal}: ChangePricesResponse): JSX.Element {
	const renewalPrice = `${cents(renewal.total)} ${per(change.frequency())}`;
	if (now === null) {
		const day = formatDay(change.sponsorship.paidUntil!);
		return (
			<form ko-submit={() => void change.confirm()}>
				<p class="mt-5 text-sm text-gray-600">{`${renewalPrice}${withVat(renewal.vat)} from ${day}`}</p>
				{errorMessage(change.error)}
				<button type="submit" class={button} ko-disable={change.isBusy}>{`Change on ${day}`}</button>
			</form>
		);
	}

	return (
		<form ko-submit={() => void (change.needsCard() ? change.payWithCard() : change.confirm())}>
			<div class={`mt-5 ${panel}`}>
				{/* Stripe.js injects its fields */}
				<div id="sponsor-payment" class="mb-5 empty:hidden"></div>
				<dl class="text-sm">
					{summaryRow(`${change.tier().name} until ${formatDay(now.paidUntil)}`, cents(now.price.net + now.unused))}
					{summaryRow(`Unused ${tierName(change.sponsorship.plan!)}`, `−${cents(now.unused)}`)}
					{now.price.vat === 0 ? null : summaryRow('VAT 21 %', cents(now.price.vat))}
					<div class="mt-2 flex justify-between gap-4 border-t border-gray-200 pt-3 text-base font-semibold">
						<dt>{change.isTransfer ? 'Total' : 'Total today'}</dt>
						<dd>{cents(now.price.total)}</dd>
					</div>
				</dl>
				{change.isTransfer ? <p class="mt-3 text-sm text-gray-600">We’ll email you a proforma invoice. It’s due in 14 days.</p> : null}
				<p class="mt-3 text-sm text-gray-600">{`Then ${renewalPrice}${withVat(renewal.vat)} from ${formatDay(now.paidUntil)}`}</p>
				{errorMessage(change.error)}
				<button
					type="submit"
					class={button}
					ko-enable={ko.pureComputed(() => !change.isBusy() && (!change.needsCard() || change.isPaymentReady()))}
					ko-text={ko.pureComputed(() => change.isTransfer ? 'Change Sponsorship' : change.isBusy() ? 'Paying…' : `Pay ${cents(now.price.total)}`)}
				>
				</button>
			</div>
		</form>
	);
}

function errorMessage(error: ko.Observable<string | null>): ko.PureComputed<JSX.Element | null> {
	return when(() => error() !== null, () => <div class="mt-4 rounded-md bg-red-50 p-4 text-sm font-medium text-red-800" role="alert" ko-text={error}></div>);
}

function cents(amount: number): string {
	return formatPrice(amount / 100);
}

function per(frequency: Frequency): string {
	return frequency === 'annual' ? 'a year' : 'a month';
}

function withVat(vat: number): string {
	return vat === 0 ? '' : ' with VAT';
}

function tierName(plan: Plan): string {
	return tiers.find((tier) => tier.id === plan.tier)!.name;
}

/** @param time with or without the time of the day; a day is the same everywhere */
export function formatDay(time: string): string {
	return new Date(time).toLocaleDateString('en-GB', {day: 'numeric', month: 'long', year: 'numeric', timeZone: time.includes('T') ? undefined : 'UTC'});
}

export function formatRenewal(sponsorship: SponsorshipResponse, {total, vat}: Price): string {
	return `${cents(total)} ${per((sponsorship.scheduledPlan ?? sponsorship.plan!).frequency)} ${vat === 0 ? 'without' : 'with'} VAT`;
}
