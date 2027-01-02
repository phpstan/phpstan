import ko from '@tko/build.reference';
import {ApiError, callApi} from './api.ts';
import {createPasskey, usePasskey} from './passkeys.ts';

/** What the visitor can do: wait, create the passkey, sign in with it, or look at the dashboard. */
export type AccessState = 'checking' | 'setup' | 'signed_out' | 'signed_in';

export class Access {
	readonly state = ko.observable<AccessState>('checking');
	readonly setupCode = ko.observable('');
	readonly isBusy = ko.observable(false);
	readonly error = ko.observable<string | null>(null);

	constructor() {
		void this.check();
	}

	async check(): Promise<void> {
		await this.run(async () => {
			const {isSetUp, isSignedIn} = await callApi('GET /api/session');
			this.state(isSignedIn ? 'signed_in' : isSetUp ? 'signed_out' : 'setup');
		});
	}

	async setUp(): Promise<void> {
		await this.run(async () => {
			const challenge = await callApi('POST /api/passkey/challenge', {body: {setupCode: this.setupCode().trim()}});
			const credential = await createPasskey(challenge);
			await callApi('POST /api/passkey', {body: {challenge: challenge.challenge, credential}});
			this.state('signed_in');
		}, 'The setup code is wrong.');
	}

	async signIn(): Promise<void> {
		await this.run(async () => {
			const challenge = await callApi('POST /api/session/challenge');
			const credential = await usePasskey(challenge);
			await callApi('POST /api/session', {body: {challenge: challenge.challenge, credential}});
			this.state('signed_in');
		}, 'This passkey does not open the dashboard.');
	}

	async signOut(): Promise<void> {
		await callApi('DELETE /api/session');
		this.restart();
	}

	/** Forgets everything that was loaded and finds out again who is here. */
	restart(): void {
		window.location.reload();
	}

	private async run(action: () => Promise<void>, refused?: string): Promise<void> {
		this.isBusy(true);
		this.error(null);
		try {
			await action();
		} catch (e) {
			this.error(messageOf(e, refused));
		} finally {
			this.isBusy(false);
		}
	}
}

function messageOf(e: unknown, refused?: string): string {
	if (e instanceof ApiError && e.status === 403 && refused !== undefined) {
		return refused;
	}
	if (e instanceof ApiError && e.status === 409) {
		return 'The passkey has already been created. Reload the page to sign in with it.';
	}
	if (e instanceof Error && e.name === 'NotAllowedError') {
		return 'The passkey was not used. It was cancelled or took too long.';
	}

	return e instanceof Error ? e.message : String(e);
}
