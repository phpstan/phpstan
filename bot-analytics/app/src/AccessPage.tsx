import ko from '@tko/build.reference';
import {when} from '../../../website/src/js/tsx.ts';
import type {Access} from './Access.ts';

const buttonClass = 'mt-5 w-full cursor-pointer rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 disabled:cursor-default disabled:opacity-60';

/** Shown instead of the dashboard until its owner signs in. */
export function AccessPage(access: Access): JSX.Element {
	return (
		<div class="flex min-h-dvh items-center justify-center px-4 py-10">
			<main class="w-full max-w-sm">
				{ko.pureComputed(() => {
					switch (access.state()) {
						case 'setup':
							return SetupForm(access);
						case 'signed_out':
							return SignInForm(access);
						default:
							return access.error() === null ? null : <button type="button" class={buttonClass} ko-click={() => void access.check()}>Try again</button>;
					}
				})}
				{when(() => access.error() !== null, () => (
					<p role="alert" class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800" ko-text={access.error} />
				))}
			</main>
		</div>
	);
}

function SetupForm(access: Access): JSX.Element {
	return (
		<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-xs">
			<form ko-submit={() => void access.setUp()}>
				<h1 class="text-xl font-semibold tracking-tight">Create your passkey</h1>
				<p class="mt-2 text-sm text-gray-600">The dashboard has no owner yet. From now on, only this passkey will open it.</p>
				<label for="setup-code" class="mt-5 block text-sm font-medium">Setup code</label>
				<input
					id="setup-code"
					type="password"
					required="required"
					autocomplete="off"
					aria-describedby="setup-code-help"
					class="mt-1 w-full rounded-lg border-gray-300 bg-white text-sm text-gray-900 focus:border-indigo-500 focus:ring-indigo-500"
					ko-textInput={access.setupCode}
				/>
				<p id="setup-code-help" class="mt-1.5 text-xs text-gray-500">It is in AWS Secrets Manager as phpstan-org-bot-analytics-setup-code.</p>
				<button type="submit" class={buttonClass} ko-disable={access.isBusy}>Create passkey</button>
			</form>
		</div>
	);
}

function SignInForm(access: Access): JSX.Element {
	return (
		<div class="rounded-xl border border-gray-200 bg-white p-6 text-center shadow-xs">
			<h1 class="text-xl font-semibold tracking-tight">phpstan.org traffic</h1>
			<p class="mt-2 text-sm text-gray-600">This browser will stay signed in for 28 days.</p>
			<button type="button" class={buttonClass} ko-disable={access.isBusy} ko-click={() => void access.signIn()}>Sign in with passkey</button>
		</div>
	);
}
