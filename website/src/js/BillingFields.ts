import ko from '@tko/build.reference';
import countries from './data/countries.json';
import {callSponsorApi} from './sponsorApi';
import type {BillingDetails} from './sponsorApiTypes';
import {hasVatId, needsVies, ViesState} from './sponsorPrices';

// The billing details being edited on /sponsor and /sponsor/manage. Asks VIES about the VAT ID while it is typed.
export class BillingFields {
	readonly countries = [...countries].sort((a, b) => a.country_name.localeCompare(b.country_name));

	readonly name = ko.observable('');
	readonly email = ko.observable('');
	readonly street = ko.observable('');
	readonly city = ko.observable('');
	readonly postalCode = ko.observable('');
	readonly country = ko.observable<string | undefined>(undefined);
	readonly vatId = ko.observable('');
	readonly vies = ko.observable<ViesState>('none');
	readonly isWaitingForVies = ko.observable(false);

	private viesCheck = 0;
	private next: (() => void) | null = null;

	constructor() {
		const vatIdAndCountry = ko.pureComputed(() => `${this.country() ?? ''} ${this.vatId()}`);
		vatIdAndCountry.subscribe(() => {
			this.viesCheck++;
			this.vies(needsVies(this.country() ?? '', this.vatId()) ? 'checking' : 'none');
		});
		ko.pureComputed(() => vatIdAndCountry()).extend({
			notify: 'always',
			rateLimit: {timeout: 400, method: 'notifyWhenChangesStop'},
		}).subscribe(() => this.checkVatId());
	}

	fillIn(billing: BillingDetails): void {
		this.name(billing.name);
		this.email(billing.email);
		this.street(billing.street);
		this.city(billing.city);
		this.postalCode(billing.postalCode);
		this.country(billing.country);
		this.vatId(billing.vatId ?? '');
	}

	value(): BillingDetails {
		return {
			name: this.name(),
			email: this.email(),
			street: this.street(),
			city: this.city(),
			postalCode: this.postalCode(),
			country: this.country() ?? '',
			vatId: hasVatId(this.country() ?? '') && this.vatId().trim() !== '' ? this.vatId().trim() : null,
		};
	}

	checkVatId(): void {
		const country = this.country() ?? '';
		if (!needsVies(country, this.vatId())) {
			return;
		}

		this.vies('checking');
		// an answer about a VAT ID that has been changed since is ignored
		const check = ++this.viesCheck;
		const answered = (answer: ViesState): void => {
			if (check === this.viesCheck) {
				this.viesAnswered(answer);
			}
		};
		callSponsorApi(`GET /vat-ids/${country}/${encodeURIComponent(this.vatId().trim())}`)
			.then((data) => answered(data.answer), () => answered('unavailable'));
	}

	/** Waits for VIES. When its answer is something to tell the visitor, they have to ask again. */
	submit(next: () => void): void {
		if (this.vies() === 'checking') {
			this.next = next;
			this.isWaitingForVies(true);
			return;
		}

		next();
	}

	private viesAnswered(answer: ViesState): void {
		this.vies(answer);
		if (this.isWaitingForVies()) {
			this.isWaitingForVies(false);
			if (answer === 'registered') {
				this.next?.();
			}
		}
	}
}
