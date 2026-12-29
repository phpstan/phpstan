import $ from 'jquery';
import type {SponsorApi} from './sponsorApiTypes';

declare const __SPONSOR_API_URL__: string;

type Data<E extends keyof SponsorApi> = SponsorApi[E]['request'] extends undefined ? [] : [data: SponsorApi[E]['request']];

/**
 * Sends the session cookie too. Rejects with the jqXHR, see statusOf().
 *
 * @param endpoint such as 'GET /account'
 */
export function callSponsorApi<E extends keyof SponsorApi>(endpoint: E, ...[data]: Data<E>): Promise<SponsorApi[E]['response']> {
	const [method, path] = endpoint.split(' ');
	return Promise.resolve($.ajax({
		url: __SPONSOR_API_URL__ + path,
		method,
		contentType: 'application/json',
		data: data === undefined ? undefined : JSON.stringify(data),
		xhrFields: {withCredentials: true},
	}) as PromiseLike<SponsorApi[E]['response']>);
}

/** Where the browser saves the invoice from. */
export function invoicePdfUrl(id: string): string {
	return `${__SPONSOR_API_URL__}/invoices/${encodeURIComponent(id)}/pdf`;
}

/** @param sentAt so that the browser loads the file again after another one replaced it */
export function logoUrl(sentAt: string): string {
	return `${__SPONSOR_API_URL__}/account/logo?${encodeURIComponent(sentAt)}`;
}

/** The HTTP status of a failed call. Undefined when the error is something else. */
export function statusOf(e: unknown): number | undefined {
	return (e as Partial<JQuery.jqXHR>).status;
}

export const tooManyEmails = 'We’ve sent too many emails to this address. Please try again in 15 minutes.';
