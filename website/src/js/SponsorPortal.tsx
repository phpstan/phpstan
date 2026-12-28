import ko from '@tko/build.reference';
import type {SponsorPortalViewModel} from './SponsorPortalViewModel';
import type {ChangePricesResponse, Frequency, Plan, SponsorshipResponse} from './sponsorApiTypes';
import {frequencyButtons, summaryRow, tierOptions} from './sponsorComponents';
import {formatPrice, tiers, transferPays} from './sponsorPrices';
import type {SponsorshipChange} from './SponsorshipChange';
import {button, dangerButton, input, label, link, panel, smallButton} from './sponsorStyles';
import {when} from './tsx';

// The template of SponsorPortalViewModel.
export function sponsorPortalTemplate(vm: SponsorPortalViewModel): JSX.Element {
	return (
		<section class="text-gray-900">
			<div class="mb-5 flex flex-wrap items-baseline justify-between gap-x-4">
				<h2 class="text-xl font-bold tracking-tight sm:text-2xl" ko-text={ko.pureComputed(() => vm.state() === 'signed-in' ? 'Your sponsorship' : 'Manage your sponsorship')}></h2>
				{when(() => vm.state() === 'signed-in', () => <button type="button" class={`text-sm text-gray-700 ${link}`} ko-click={() => void vm.signOut()}>Sign Out</button>)}
			</div>
			{when(() => vm.error() !== null, () => <div class="mb-4 rounded-md bg-red-50 p-4 text-sm font-medium text-red-800" role="alert" ko-text={vm.error}></div>)}
			{when(() => vm.state() === 'loading', () => <div class="mx-auto w-12 h-12 my-12"><div class="spinner"></div></div>)}
			{when(() => vm.state() === 'signed-out', () => signInForm(vm))}
			{when(() => vm.state() === 'link-sent', () => <div class="rounded-md bg-green-50 p-4 text-green-800" role="status">Check your email for a sign-in link.</div>)}
			{when(() => vm.message() !== null, () => <div class="mb-4 rounded-md bg-green-50 p-4 text-green-800" role="status" ko-text={vm.message}></div>)}
			{when(() => vm.state() === 'signed-in' && vm.change() === null && !vm.isCancelling(), () => sponsorshipPanel(vm, vm.sponsorship()))}
			{when(() => vm.change() !== null, () => changePanel(vm, vm.change()!))}
			{when(() => vm.isCancelling(), () => cancelPanel(vm, vm.sponsorship()!))}
		</section>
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
					: `Changes to ${tierName(next)}, ${cents(planPrice(next))} ${per(next.frequency)}, on ${day}`}
			</p>
			{isTransfer && sponsorship.status === 'overdue' ? <p class="mt-1 text-sm font-medium text-red-700">Payment overdue</p> : null}
			<div class="mt-4 flex flex-wrap gap-2">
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
	// a renewal that a card has not paid is not waited for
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

function changePanel(vm: SponsorPortalViewModel, change: SponsorshipChange): JSX.Element {
	return (
		<div>
			<h3 class="mb-4 text-lg font-semibold">Change sponsorship</h3>
			{when(() => !change.needsCard(), () => (
				<div>
					{change.isTransfer ? null : frequencyButtons(['monthly', 'annual'], change.frequency)}
					{tierOptions(change.tier, change.frequency, change.isTransfer ? tiers.filter(transferPays) : tiers)}
				</div>
			))}
			{when(() => !change.isCurrentPlan() && change.prices() === null && change.error() === null, () => <div class="mx-auto w-8 h-8 my-6"><div class="spinner"></div></div>)}
			{when(() => change.prices() !== null, () => changeSummary(change, change.prices()!))}
			{when(() => change.prices() === null, () => <div>{changeError(change)}</div>)}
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
				{changeError(change)}
				<button type="submit" class={button} ko-disable={change.isBusy}>{`Change on ${day}`}</button>
			</form>
		);
	}

	return (
		<form ko-submit={() => void (change.needsCard() ? change.payWithCard() : change.confirm())}>
			<div class={`mt-5 ${panel}`}>
				{/* Stripe.js injects the card fields */}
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
				{changeError(change)}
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

function changeError(change: SponsorshipChange): ko.PureComputed<JSX.Element | null> {
	return when(() => change.error() !== null, () => <div class="mt-4 rounded-md bg-red-50 p-4 text-sm font-medium text-red-800" role="alert" ko-text={change.error}></div>);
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

function planPrice(plan: Plan): number {
	return tiers.find((tier) => tier.id === plan.tier)!.monthlyPrice * (plan.frequency === 'annual' ? 12 : 1) * 100;
}

function formatDay(time: string): string {
	return new Date(time).toLocaleDateString('en-GB', {day: 'numeric', month: 'long', year: 'numeric'});
}
