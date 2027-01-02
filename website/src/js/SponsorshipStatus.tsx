import ko from '@tko/build.reference';
import type {SponsorPortalViewModel} from './SponsorPortalViewModel';
import type {AccountResponse, Plan, SponsorshipResponse} from './sponsorApiTypes';
import {formatDay} from './sponsorComponents';
import {cents, per, tierName} from './sponsorPrices';
import {panel, smallButton, smallPrimaryButton} from './sponsorStyles';

// The first panel of /sponsor/manage: whether the sponsorship is active, and what to do when something is wrong.

/** As App\Sponsorship\EndUnpaidRenewalsCommand. */
const unpaidEndsAfterDays = 30;

const badgeColors = {
	active: 'bg-green-50 text-green-700 ring-green-600/20',
	waiting: 'bg-sky-50 text-sky-700 ring-sky-600/20',
	ending: 'bg-amber-50 text-amber-800 ring-amber-600/20',
	problem: 'bg-red-50 text-red-700 ring-red-600/20',
	inactive: 'bg-gray-100 text-gray-700 ring-gray-500/20',
};

export function sponsorshipPanel(vm: SponsorPortalViewModel, account: AccountResponse): JSX.Element {
	const sponsorship = vm.sponsorship();
	return sponsorship === null ? inactivePanel(account.sponsorships.at(-1)) : runningPanel(vm, sponsorship, account);
}

function runningPanel(vm: SponsorPortalViewModel, sponsorship: SponsorshipResponse, {paymentMethod, transferDueOn}: AccountResponse): JSX.Element {
	const {status, isDebitSent, requestedPlan, scheduledPlan} = sponsorship;
	const plan = sponsorship.plan!;
	const name = tierName(plan);
	const price = `${cents(sponsorship.netPrice)} ${per(plan.frequency)}`;
	const priceAndMethod = paymentMethod === null ? price : `${price}, ${paymentMethod.label}`;
	if (status === 'pending') {
		return statusPanel('waiting', 'Payment pending', name, [priceAndMethod, 'Your sponsorship starts when the payment arrives. It can take up to two weeks.'], []);
	}

	const day = formatDay(sponsorship.paidUntil!);
	const cancel = <button type="button" class={smallButton} ko-click={() => vm.startCancelling()}>Cancel</button>;
	if (status === 'cancelled') {
		return statusPanel('ending', 'Cancelled', name, [`${price}, ends on ${day}`, 'It won’t renew. You can resume it until then.'], [
			<button type="button" class={smallPrimaryButton} ko-disable={vm.isBusy} ko-click={() => void vm.resume()}>Resume</button>,
		]);
	}

	if (isDebitSent && requestedPlan === null) {
		return statusPanel('waiting', 'Payment pending', name, [
			priceAndMethod,
			scheduledPlan === null ? null : changesOncePaid(scheduledPlan),
			'Your sponsorship is still active. The payment can take up to two weeks.',
		], []);
	}

	const isTransfer = sponsorship.collection === 'bank-transfer';
	if (status === 'overdue' && !isTransfer) {
		return statusPanel('problem', 'Payment failed', name, [
			`${price}, due since ${day}`,
			scheduledPlan === null ? null : changesOncePaid(scheduledPlan),
			`Your sponsorship is still active. Pay by ${formatDay(addDays(sponsorship.paidUntil!, unpaidEndsAfterDays))} to keep it.`,
		], [
			<button type="button" class={smallPrimaryButton} ko-click={() => vm.editPaymentMethod()}>Pay Now</button>,
			cancel,
		]);
	}

	const renewal = `${price}, renews on ${day}`;
	const change = scheduledPlan === null ? null : `Changes to ${describe(scheduledPlan)}, on ${day}.`;
	const undo = scheduledPlan === null ? null : <button type="button" class={smallButton} ko-disable={vm.isBusy} ko-click={() => void vm.dropScheduledChange()}>Undo Change</button>;
	if (status === 'overdue') {
		return statusPanel('problem', 'Payment overdue', name, [renewal, change, 'Your sponsorship is still active. Please pay the proforma invoice we emailed you.'], [undo, cancel]);
	}

	if (isDebitSent) {
		return statusPanel('active', 'Active', name, [renewal, changesOncePaid(requestedPlan!)], []);
	}

	return statusPanel('active', 'Active', name, [renewal, change, isTransfer && transferDueOn !== null ? `Please pay the proforma invoice by ${formatDay(transferDueOn)}.` : null], [
		undo,
		<button type="button" class={smallButton} ko-click={() => vm.startChange(sponsorship)}>Change</button>,
		cancel,
	]);
}

/** @param last the latest sponsorship, of any kind */
function inactivePanel(last: SponsorshipResponse | undefined): JSX.Element {
	const hasEnded = last?.status === 'ended' && last.plan !== null;
	const note = hasEnded
		? `${tierName(last.plan!)}, until ${formatDay(last.endedOn!)}`
		: last?.status === 'active'
			? `Thank you for your one-time sponsorship of ${cents(last.netPrice)}!`
			: last?.status === 'abandoned' ? 'Your payment didn’t go through.' : null;
	return statusPanel('inactive', 'Not active', hasEnded ? 'Your sponsorship has ended' : 'You don’t have an active sponsorship', [note], [
		<a class={smallPrimaryButton} href="/sponsor#sponsor-form">{hasEnded ? 'Sponsor Again' : 'Sponsor PHPStan'}</a>,
	]);
}

function statusPanel(tone: keyof typeof badgeColors, badge: string, title: string, lines: (string | null)[], buttons: (JSX.Element | null)[]): JSX.Element {
	const shown = buttons.filter((element) => element !== null);
	return (
		// three buttons would leave too little room for the text
		<div class={`${panel} flex flex-col gap-4 ${shown.length > 2 ? '' : 'sm:flex-row sm:items-center sm:justify-between'}`}>
			<div class="min-w-0">
				<span class={`inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${badgeColors[tone]}`}>{badge}</span>
				<p class="mt-2 text-lg font-semibold">{title}</p>
				{lines.map((line) => line === null ? null : <p class="mt-1 text-sm text-gray-600">{line}</p>)}
			</div>
			{shown.length === 0 ? null : <div class="flex flex-wrap gap-2 sm:shrink-0">{shown}</div>}
		</div>
	);
}

function changesOncePaid(plan: Plan): string {
	return `Changes to ${describe(plan)}, once your payment arrives.`;
}

function describe(plan: Plan): string {
	return `${tierName(plan)}, ${cents(plan.price)} ${per(plan.frequency)}`;
}

function addDays(time: string, days: number): string {
	const date = new Date(time);
	date.setUTCDate(date.getUTCDate() + days);
	return date.toISOString();
}
