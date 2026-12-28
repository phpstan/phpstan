import $ from 'jquery';

declare const __SPONSOR_API_URL__: string;

export interface BillingDetails {
	name: string;
	email: string;
	street: string;
	city: string;
	postalCode: string;
	country: string;
	vatId: string | null;
}

/** Sends the session cookie too. Rejects with the jqXHR, see statusOf(). */
export function callSponsorApi<T>(method: 'GET' | 'POST' | 'DELETE', path: string, data?: unknown): Promise<T> {
	return Promise.resolve($.ajax({
		url: __SPONSOR_API_URL__ + path,
		method,
		contentType: 'application/json',
		data: data === undefined ? undefined : JSON.stringify(data),
		xhrFields: {withCredentials: true},
	}) as PromiseLike<T>);
}

/** The HTTP status of a failed call. Undefined when the error is something else. */
export function statusOf(e: unknown): number | undefined {
	return (e as Partial<JQuery.jqXHR>).status;
}

export const tooManyEmails = 'We’ve sent too many emails to this address. Please try again in 15 minutes.';
