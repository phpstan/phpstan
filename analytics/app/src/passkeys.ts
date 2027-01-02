import {bufferToBase64URLString, startAuthentication, startRegistration} from '@simplewebauthn/browser';
import type {RegistrationChallengeResponse, SignInChallengeResponse} from './apiTypes.ts';

// The library reads the credential part by part. It does not need its toJSON(), which may be
// missing when the extension of a password manager answers instead of the browser.

/** How password managers and the browser call it. */
const NAME = 'phpstan.org traffic';

/** Asks the browser to create a passkey. Returns it as JSON for the API. */
export async function createPasskey({challenge, domain, user, algorithms}: RegistrationChallengeResponse): Promise<string> {
	return JSON.stringify(await startRegistration({
		optionsJSON: {
			challenge: encode(challenge),
			rp: {id: domain, name: NAME},
			user: {id: encode(user), name: NAME, displayName: NAME},
			pubKeyCredParams: algorithms.map((alg) => ({type: 'public-key', alg})),
			// the passkey is offered without us saying which one it is
			authenticatorSelection: {residentKey: 'required', requireResidentKey: true, userVerification: 'required'},
		},
	}));
}

/** Asks the browser to sign in with the passkey. Returns the signature as JSON for the API. */
export async function usePasskey({challenge, domain}: SignInChallengeResponse): Promise<string> {
	return JSON.stringify(await startAuthentication({
		optionsJSON: {challenge: encode(challenge), rpId: domain, userVerification: 'required'},
	}));
}

function encode(text: string): string {
	return bufferToBase64URLString(new TextEncoder().encode(text).buffer);
}
