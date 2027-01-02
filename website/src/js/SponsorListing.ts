import ko from '@tko/build.reference';
import {callSponsorApi, statusOf} from './sponsorApi';
import type {ListingResponse, Tier} from './sponsorApiTypes';

const genericError = 'Something went wrong. Please try again, or write to sponsor@phpstan.org.';
const maximumLogoSize = 2_000_000;

// How the sponsor is listed in BACKERS.md, and their logo. After the payment on /sponsor, and in /sponsor/manage.
export class SponsorListing {
	readonly name: ko.Observable<string>;
	readonly url: ko.Observable<string>;
	readonly isListed: ko.Observable<boolean>;
	/** When we got the logo. */
	readonly logoSentAt: ko.Observable<string | null>;
	readonly isBusy = ko.observable(false);
	readonly message = ko.observable<string | null>(null);
	readonly error = ko.observable<string | null>(null);
	readonly logoError = ko.observable<string | null>(null);

	/** @param name to suggest to who is not listed yet */
	constructor({details, logoSentAt}: ListingResponse, readonly tier: Tier, private readonly suggestedName: string) {
		this.name = ko.observable(details?.name ?? suggestedName);
		this.url = ko.observable(details?.url ?? '');
		this.isListed = ko.observable(details !== null);
		this.logoSentAt = ko.observable(logoSentAt);
	}

	async save(): Promise<void> {
		await this.run(this.error, async () => {
			const url = this.url().trim();
			if (url !== '' && !/^https?:\/\//i.test(url)) {
				this.url(`https://${url}`);
			}

			await callSponsorApi('PUT /account/listing', {name: this.name().trim(), url: url === '' ? null : this.url().trim()});
			this.isListed(true);
			this.message('Saved. BACKERS.md is updated once a day.');
		}, 'Please check the name and the link.');
	}

	async remove(): Promise<void> {
		await this.run(this.error, async () => {
			await callSponsorApi('DELETE /account/listing');
			this.isListed(false);
			this.name(this.suggestedName);
			this.url('');
			this.message('Removed. BACKERS.md is updated once a day.');
		}, genericError);
	}

	/** @param form with the file */
	async sendLogo(form: HTMLFormElement): Promise<void> {
		const file = form.querySelector('input')!.files![0] as File | undefined;
		if (file === undefined) {
			return;
		}

		await this.run(this.logoError, async () => {
			if (file.size > maximumLogoSize) {
				this.logoError('The file is larger than 2 MB.');
				return;
			}

			await callSponsorApi('POST /account/logo', {content: await toBase64(file)});
			this.logoSentAt(new Date().toISOString());
			form.reset();
		}, 'The logo has to be an SVG or a PNG file.');
	}

	private async run(error: ko.Observable<string | null>, action: () => Promise<void>, invalid: string): Promise<void> {
		if (this.isBusy()) {
			return;
		}

		this.isBusy(true);
		this.message(null);
		this.error(null);
		this.logoError(null);
		try {
			await action();
		} catch (e) {
			error({
				401: 'You’ve been signed out. Please sign in again.',
				422: invalid,
				429: 'Too many attempts. Please try again in an hour.',
			}[statusOf(e) ?? 0] ?? genericError);
		} finally {
			this.isBusy(false);
		}
	}
}

async function toBase64(file: File): Promise<string> {
	const url = await new Promise<string>((resolve, reject) => {
		const reader = new FileReader();
		reader.onload = () => resolve(reader.result as string);
		reader.onerror = () => reject(reader.error!);
		reader.readAsDataURL(file);
	});

	return url.substring(url.indexOf(',') + 1);
}
