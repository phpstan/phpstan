import ko from '@tko/build.reference';
import type {Sponsorship, SponsorPortalViewModel} from './SponsorPortalViewModel';
import {formatPrice, tiers} from './sponsorPrices';
import {button, input, label, link, panel} from './sponsorStyles';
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
			{when(() => vm.state() === 'signed-in', () => sponsorshipPanel(vm.sponsorship()))}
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

function sponsorshipPanel(sponsorship: Sponsorship | null): JSX.Element {
	if (sponsorship === null) {
		return (
			<div class={panel}>
				<p>You don’t have an active sponsorship.</p>
				<a class={`${button} block text-center`} href="/sponsor#sponsor-form">Sponsor PHPStan</a>
			</div>
		);
	}

	const day = sponsorship.paidUntil === null ? '' : new Date(sponsorship.paidUntil).toLocaleDateString('en-GB', {day: 'numeric', month: 'long', year: 'numeric'});
	return (
		<div class={panel}>
			<p class="text-lg font-semibold">{tiers.find((tier) => tier.id === sponsorship.tier)?.name}</p>
			<p class="mt-1 text-sm text-gray-600">{`${formatPrice(sponsorship.netPrice / 100)} ${sponsorship.frequency === 'annual' ? 'a year' : 'a month'}`}</p>
			<p class="mt-1 text-sm text-gray-600">{`${{overdue: 'Payment due since', cancelled: 'Ends on'}[sponsorship.status as string] ?? 'Renews on'} ${day}`}</p>
		</div>
	);
}
